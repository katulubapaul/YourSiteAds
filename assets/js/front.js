/*!
 * YourSiteAds front-end delivery and tracking.
 * No dependencies. Loaded only on pages that contain ad slots.
 */
( function () {
	'use strict';

	const cfg = window.yourSiteAdsConfig || {};
	const FC_COOKIE = 'yoursiteads_fc';
	const queue = [];
	let flushTimer = null;
	const seenTokens = {};

	function width() {
		return window.innerWidth || document.documentElement.clientWidth || 0;
	}

	function today() {
		const d = new Date();
		return (
			'' +
			d.getFullYear() +
			( '0' + ( d.getMonth() + 1 ) ).slice( -2 ) +
			( '0' + d.getDate() ).slice( -2 )
		);
	}

	// Frequency-cap cookie: "YYYYMMDD~id:count,id:count" (no identifiers).
	function readCaps() {
		const m = document.cookie.match( /(?:^|;\s*)yoursiteads_fc=([^;]*)/ );
		const out = {};
		if ( ! m ) {
			return out;
		}
		const parts = decodeURIComponent( m[ 1 ] ).split( '~' );
		if ( parts[ 0 ] !== today() || ! parts[ 1 ] ) {
			return out;
		}
		parts[ 1 ].split( ',' ).forEach( function ( pair ) {
			const p = pair.split( ':' );
			if ( p.length === 2 ) {
				out[ p[ 0 ] ] = parseInt( p[ 1 ], 10 ) || 0;
			}
		} );
		return out;
	}

	function bumpCap( adId ) {
		if ( ! cfg.fc ) {
			return;
		}
		const caps = readCaps();
		caps[ adId ] = ( caps[ adId ] || 0 ) + 1;
		const pairs = Object.keys( caps )
			.slice( -150 )
			.map( function ( k ) {
				return k + ':' + caps[ k ];
			} );
		const expires = new Date();
		expires.setHours( 23, 59, 59, 0 );
		document.cookie =
			FC_COOKIE +
			'=' +
			encodeURIComponent( today() + '~' + pairs.join( ',' ) ) +
			'; expires=' +
			expires.toUTCString() +
			'; path=/; SameSite=Lax' +
			( location.protocol === 'https:' ? '; Secure' : '' );
	}

	// Use admin-ajax.php when configured, or after a REST request failed
	// (some security plugins block the REST API for visitors).
	let useAjax = !! cfg.ajax;
	function endpoint( name ) {
		return useAjax ? cfg[ 'ajax' + name ] : cfg[ name.toLowerCase() ];
	}

	function send( events ) {
		const url = endpoint( 'Track' );
		if ( ! events.length || ! url ) {
			return;
		}
		const body = JSON.stringify( {
			events,
			width: width(),
			webdriver: !! navigator.webdriver,
		} );
		let sent = false;
		if ( navigator.sendBeacon ) {
			try {
				sent = navigator.sendBeacon(
					url,
					new Blob( [ body ], { type: 'application/json' } )
				);
			} catch ( e ) {
				sent = false;
			}
		}
		if ( ! sent && window.fetch ) {
			fetch( url, {
				method: 'POST',
				body,
				headers: { 'Content-Type': 'application/json' },
				keepalive: true,
				credentials: 'same-origin',
			} ).catch( function () {} );
		}
	}

	function flush() {
		if ( flushTimer ) {
			clearTimeout( flushTimer );
			flushTimer = null;
		}
		const batch = queue.splice( 0, queue.length );
		send( batch );
	}

	function enqueue( event ) {
		queue.push( event );
		if ( queue.length >= 20 ) {
			flush();
		} else if ( ! flushTimer ) {
			flushTimer = setTimeout( flush, 1000 );
		}
	}

	function impression( el ) {
		const token = el.getAttribute( 'data-ysa-token' );
		if ( ! token || seenTokens[ token ] ) {
			return;
		}
		seenTokens[ token ] = true;
		enqueue( { type: 'impression', token } );
		bumpCap( el.getAttribute( 'data-ysa-ad' ) );
	}

	function observe( root ) {
		const ads = root.querySelectorAll( '.ysa-ad[data-ysa-token]' );
		if ( ! ads.length ) {
			return;
		}
		if ( cfg.viewable && 'IntersectionObserver' in window ) {
			const io = new IntersectionObserver(
				function ( entries ) {
					entries.forEach( function ( entry ) {
						if (
							entry.isIntersecting &&
							entry.intersectionRatio >= 0.5
						) {
							impression( entry.target );
							io.unobserve( entry.target );
						}
					} );
				},
				{ threshold: [ 0.5 ] }
			);
			Array.prototype.forEach.call( ads, function ( ad ) {
				io.observe( ad );
			} );
		} else {
			Array.prototype.forEach.call( ads, impression );
		}
		bindClicks( ads );
	}

	// Make sure the impression reaches the server before the click redirect.
	// HTML creatives with their own links are tracked with a click beacon.
	function bindClicks( ads ) {
		Array.prototype.forEach.call( ads, function ( ad ) {
			const html = ad.classList.contains( 'ysa-ad--html' );
			const early = function () {
				impression( ad );
				flush();
			};
			ad.addEventListener( 'pointerdown', early, { passive: true } );
			ad.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					early();
				}
			} );
			if ( html ) {
				ad.addEventListener( 'click', function ( e ) {
					const link =
						e.target && e.target.closest
							? e.target.closest( 'a[href]' )
							: null;
					if (
						link &&
						link.href.indexOf( '/yoursiteads/v1/click/' ) === -1 &&
						link.href.indexOf( 'yoursiteads%2Fv1%2Fclick' ) ===
							-1 &&
						link.href.indexOf( 'action=yoursiteads_click' ) === -1
					) {
						impression( ad );
						queue.push( {
							type: 'click',
							token: ad.getAttribute( 'data-ysa-token' ),
						} );
						flush();
					}
				} );
			}
		} );
	}

	// innerHTML does not execute scripts; re-create them for HTML creatives.
	function runScripts( root ) {
		Array.prototype.forEach.call(
			root.querySelectorAll( '.ysa-ad--html script' ),
			function ( old ) {
				const s = document.createElement( 'script' );
				Array.prototype.forEach.call( old.attributes, function ( a ) {
					s.setAttribute( a.name, a.value );
				} );
				s.text = old.text;
				old.parentNode.replaceChild( s, old );
			}
		);
	}

	function shownAds() {
		return Array.prototype.map.call(
			document.querySelectorAll( '.ysa-ad[data-ysa-ad]' ),
			function ( el ) {
				return parseInt( el.getAttribute( 'data-ysa-ad' ), 10 );
			}
		);
	}

	function fill() {
		const slots = document.querySelectorAll(
			'.ysa-slot:not([data-ysa-mode="server"]):not(.ysa-slot--loaded)'
		);
		if ( ! slots.length || ! endpoint( 'Serve' ) || ! window.fetch ) {
			return;
		}
		const payload = [];
		const map = {};
		Array.prototype.forEach.call( slots, function ( slot, i ) {
			const key = 's' + i;
			let ctx = {};
			try {
				ctx = JSON.parse( slot.getAttribute( 'data-ysa-ctx' ) || '{}' );
			} catch ( e ) {}
			slot.classList.add( 'ysa-slot--loaded' );
			map[ key ] = slot;
			payload.push( {
				key,
				placement: parseInt(
					slot.getAttribute( 'data-ysa-placement' ) || '0',
					10
				),
				ad: parseInt( slot.getAttribute( 'data-ysa-ad' ) || '0', 10 ),
				ctx,
			} );
		} );
		const body = JSON.stringify( {
			slots: payload,
			width: width(),
			shown: shownAds(),
		} );
		const request = function () {
			return fetch( endpoint( 'Serve' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body,
			} ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP ' + r.status );
				}
				return r.json();
			} );
		};
		request()
			.catch( function () {
				if ( useAjax || ! cfg.ajaxServe ) {
					return { slots: {} };
				}
				useAjax = true;
				return request().catch( function () {
					return { slots: {} };
				} );
			} )
			.then( function ( data ) {
				Object.keys( map ).forEach( function ( key ) {
					const slot = map[ key ];
					const res = data.slots && data.slots[ key ];
					if ( res && res.html ) {
						slot.innerHTML = res.html;
						slot.classList.add( 'ysa-slot--filled' );
						runScripts( slot );
						observe( slot );
					} else {
						slot.classList.add( 'ysa-slot--empty' );
					}
				} );
			} )
			.catch( function () {} );
	}

	function init() {
		Array.prototype.forEach.call(
			document.querySelectorAll( '.ysa-slot[data-ysa-mode="server"]' ),
			observe
		);
		fill();
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'hidden' ) {
			flush();
		}
	} );
	window.addEventListener( 'pagehide', flush );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	window.YourSiteAds = { refresh: fill };
} )();
