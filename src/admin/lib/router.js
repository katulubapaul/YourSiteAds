/**
 * Minimal query-string router: ?page=yoursiteads-ads&view=edit&id=5
 */
import { useEffect, useState, useCallback } from '@wordpress/element';

function read() {
	const params = new URLSearchParams( window.location.search );
	const out = {};
	params.forEach( ( v, k ) => {
		out[ k ] = v;
	} );
	return out;
}

const listeners = new Set();

export function navigate( params, { replace = false, page } = {} ) {
	const current = new URLSearchParams( window.location.search );
	const next = new URLSearchParams();
	next.set( 'page', page || current.get( 'page' ) );
	Object.keys( params ).forEach( ( k ) => {
		if (
			params[ k ] !== undefined &&
			params[ k ] !== null &&
			params[ k ] !== '' &&
			k !== 'page'
		) {
			next.set( k, params[ k ] );
		}
	} );
	const url = window.location.pathname + '?' + next.toString();
	if ( page && page !== current.get( 'page' ) ) {
		window.location.href = url;
		return;
	}
	window.history[ replace ? 'replaceState' : 'pushState' ]( {}, '', url );
	listeners.forEach( ( l ) => l() );
	window.scrollTo( 0, 0 );
}

export function useRoute() {
	const [ route, setRoute ] = useState( read );
	useEffect( () => {
		const update = () => setRoute( read() );
		listeners.add( update );
		window.addEventListener( 'popstate', update );
		return () => {
			listeners.delete( update );
			window.removeEventListener( 'popstate', update );
		};
	}, [] );
	const go = useCallback( ( params, opts ) => navigate( params, opts ), [] );
	return [ route, go ];
}

export function pageUrl( pageKey, params = {} ) {
	const slug =
		pageKey === 'overview' ? 'yoursiteads' : 'yoursiteads-' + pageKey;
	const q = new URLSearchParams( { page: slug, ...params } );
	return (
		( window.yourSiteAdsAdmin?.adminUrl || 'admin.php' ) +
		'?' +
		q.toString()
	);
}
