/**
 * Formatting and date helpers.
 */
import { __ } from '@wordpress/i18n';

const locale = () => window.ywaAdmin?.locale || undefined;

export function num( n ) {
	return new Intl.NumberFormat( locale() ).format( Number( n ) || 0 );
}

export function short( n ) {
	n = Number( n ) || 0;
	if ( n >= 1e6 ) {
		return ( n / 1e6 ).toFixed( 1 ).replace( /\.0$/, '' ) + 'M';
	}
	if ( n >= 1e3 ) {
		return ( n / 1e3 ).toFixed( 1 ).replace( /\.0$/, '' ) + 'k';
	}
	return String( Math.round( n ) );
}

export function pct( n, digits = 2 ) {
	return ( Number( n ) || 0 ).toFixed( digits ) + '%';
}

/**
 * CTR = clicks / impressions × 100
 * @param clicks
 * @param impressions
 */
export function ctr( clicks, impressions ) {
	return impressions > 0 ? ( clicks / impressions ) * 100 : 0;
}

export function date( ymd ) {
	if ( ! ymd ) {
		return '—';
	}
	const d = new Date(
		ymd.length <= 10 ? ymd + 'T00:00:00' : ymd.replace( ' ', 'T' )
	);
	if ( isNaN( d ) ) {
		return ymd;
	}
	return d.toLocaleDateString( locale(), {
		year: 'numeric',
		month: 'short',
		day: 'numeric',
	} );
}

export function dateTime( value ) {
	if ( ! value ) {
		return '—';
	}
	const d = new Date( value.replace( ' ', 'T' ) );
	return isNaN( d )
		? value
		: d.toLocaleString( locale(), {
				year: 'numeric',
				month: 'short',
				day: 'numeric',
				hour: '2-digit',
				minute: '2-digit',
		  } );
}

export function periodLabel( period ) {
	if ( /^\d{4}-\d{2}$/.test( period ) ) {
		const d = new Date( period + '-01T00:00:00' );
		return d.toLocaleDateString( locale(), {
			year: 'numeric',
			month: 'short',
		} );
	}
	const d = new Date( period + 'T00:00:00' );
	return isNaN( d )
		? period
		: d.toLocaleDateString( locale(), { month: 'short', day: 'numeric' } );
}

/* ---- dates (site-local, Y-m-d strings) ---- */

export function today() {
	return window.ywaAdmin?.today || new Date().toISOString().slice( 0, 10 );
}

export function addDays( ymd, days ) {
	const d = new Date( ymd + 'T12:00:00Z' );
	d.setUTCDate( d.getUTCDate() + days );
	return d.toISOString().slice( 0, 10 );
}

export function presetRange( key ) {
	const t = today();
	switch ( key ) {
		case 'today':
			return { from: t, to: t };
		case '7':
			return { from: addDays( t, -6 ), to: t };
		case '90':
			return { from: addDays( t, -89 ), to: t };
		case '365':
			return { from: addDays( t, -364 ), to: t };
		case 'month': {
			return { from: t.slice( 0, 8 ) + '01', to: t };
		}
		case 'last_month': {
			const first = new Date( t.slice( 0, 8 ) + '01T12:00:00Z' );
			first.setUTCDate( 0 );
			const end = first.toISOString().slice( 0, 10 );
			return { from: end.slice( 0, 8 ) + '01', to: end };
		}
		default:
			return { from: addDays( t, -29 ), to: t };
	}
}

export const PRESETS = [
	{ value: 'today', label: __( 'Today', 'yourwordpressad' ) },
	{ value: '7', label: __( 'Last 7 days', 'yourwordpressad' ) },
	{ value: '30', label: __( 'Last 30 days', 'yourwordpressad' ) },
	{ value: '90', label: __( 'Last 90 days', 'yourwordpressad' ) },
	{ value: 'month', label: __( 'This month', 'yourwordpressad' ) },
	{ value: 'last_month', label: __( 'Last month', 'yourwordpressad' ) },
	{ value: '365', label: __( 'Last 12 months', 'yourwordpressad' ) },
	{ value: 'custom', label: __( 'Custom range', 'yourwordpressad' ) },
];

/**
 * "2025-01-31 10:00:00" -> "2025-01-31T10:00" for datetime-local inputs.
 * @param dt
 */
export function toInput( dt ) {
	return dt ? dt.replace( ' ', 'T' ).slice( 0, 16 ) : '';
}

export function fromInput( v ) {
	return v ? v.replace( 'T', ' ' ) + ( v.length === 16 ? ':00' : '' ) : null;
}

export const STATUS_LABELS = {
	draft: __( 'Draft', 'yourwordpressad' ),
	active: __( 'Active', 'yourwordpressad' ),
	paused: __( 'Paused', 'yourwordpressad' ),
	archived: __( 'Archived', 'yourwordpressad' ),
	inactive: __( 'Inactive', 'yourwordpressad' ),
};

export const DEVICE_LABELS = {
	desktop: __( 'Desktop', 'yourwordpressad' ),
	tablet: __( 'Tablet', 'yourwordpressad' ),
	mobile: __( 'Mobile', 'yourwordpressad' ),
	unknown: __( 'Unknown', 'yourwordpressad' ),
};
