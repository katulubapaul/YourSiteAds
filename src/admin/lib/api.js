/**
 * REST helpers around @wordpress/api-fetch (nonce handled by WordPress core).
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const NS = '/yoursiteads/v1';

export function path( route, query = {} ) {
	const clean = {};
	Object.keys( query ).forEach( ( k ) => {
		if (
			query[ k ] !== undefined &&
			query[ k ] !== null &&
			query[ k ] !== ''
		) {
			clean[ k ] = query[ k ];
		}
	} );
	return addQueryArgs( NS + route, clean );
}

export function get( route, query ) {
	return apiFetch( { path: path( route, query ) } );
}

/**
 * GET returning { items, total, totalPages } using pagination headers.
 * @param route
 * @param query
 */
export async function list( route, query ) {
	const response = await apiFetch( {
		path: path( route, query ),
		parse: false,
	} );
	const items = await response.json();
	return {
		items,
		total: parseInt(
			response.headers.get( 'X-WP-Total' ) || items.length,
			10
		),
		totalPages: parseInt(
			response.headers.get( 'X-WP-TotalPages' ) || 1,
			10
		),
	};
}

export function post( route, data = {} ) {
	return apiFetch( { path: path( route ), method: 'POST', data } );
}

export function put( route, data = {} ) {
	return apiFetch( { path: path( route ), method: 'PUT', data } );
}

export function del( route ) {
	return apiFetch( { path: path( route ), method: 'DELETE' } );
}

/**
 * Core WP endpoints (categories, tags, search).
 * @param route
 * @param query
 */
export function wp( route, query ) {
	return apiFetch( { path: addQueryArgs( '/wp/v2' + route, query || {} ) } );
}

/**
 * Human error message from an apiFetch rejection.
 * @param error
 */
export function errorMessage( error ) {
	if ( ! error ) {
		return '';
	}
	if ( typeof error === 'string' ) {
		return error;
	}
	return error.message || error.code || 'Request failed.';
}

/**
 * Field errors map from a validation error.
 * @param error
 */
export function fieldErrors( error ) {
	return ( error && error.data && error.data.fields ) || {};
}
