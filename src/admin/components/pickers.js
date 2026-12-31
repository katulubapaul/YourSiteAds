/**
 * Pickers: media library, terms, posts.
 */
import { __ } from '@wordpress/i18n';
import { Button, FormTokenField } from '@wordpress/components';
import { useEffect, useState, useRef } from '@wordpress/element';
import * as api from '../lib/api';

export function MediaButton( { value, onSelect, label } ) {
	const open = () => {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: label || __( 'Select image', 'yourwordpressad' ),
			library: { type: 'image' },
			button: { text: __( 'Use this image', 'yourwordpressad' ) },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const a = frame.state().get( 'selection' ).first().toJSON();
			onSelect( {
				id: a.id,
				url: a.url,
				width: a.width,
				height: a.height,
				alt: a.alt,
			} );
		} );
		frame.open();
	};
	return (
		<div className="ywa-media">
			{ value ? (
				<img src={ value } alt="" className="ywa-media__thumb" />
			) : (
				<div className="ywa-media__empty">
					{ __( 'No image', 'yourwordpressad' ) }
				</div>
			) }
			<div className="ywa-media__actions">
				<Button variant="secondary" onClick={ open }>
					{ value
						? __( 'Replace image', 'yourwordpressad' )
						: __( 'Upload or choose image', 'yourwordpressad' ) }
				</Button>
				{ value && (
					<Button
						variant="link"
						isDestructive
						onClick={ () => onSelect( { id: 0, url: '' } ) }
					>
						{ __( 'Remove', 'yourwordpressad' ) }
					</Button>
				) }
			</div>
		</div>
	);
}

/**
 * Generic ID token picker backed by a search function.
 *
 * @param {Object}   props
 * @param {number[]} props.value       Selected IDs.
 * @param {Function} props.onChange
 * @param {Function} props.search      (term) => Promise<[{id,name}]>
 * @param {Function} props.resolve     (ids) => Promise<[{id,name}]>
 * @param {string}   props.label
 * @param            props.placeholder
 */
export function IdTokenPicker( {
	value = [],
	onChange,
	search,
	resolve,
	label,
	placeholder,
} ) {
	const [ names, setNames ] = useState( {} );
	const [ suggestions, setSuggestions ] = useState( [] );
	const timer = useRef();

	useEffect( () => {
		const missing = value.filter( ( id ) => ! names[ id ] );
		if ( missing.length ) {
			resolve( missing )
				.then( ( items ) =>
					setNames( ( n ) => ( {
						...n,
						...Object.fromEntries(
							items.map( ( i ) => [ i.id, i.name ] )
						),
					} ) )
				)
				.catch( () => {} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ value.join( ',' ) ] );

	const label_ = ( id ) =>
		`${ names[ id ] || __( 'Item', 'yourwordpressad' ) } (#${ id })`;
	const tokens = value.map( label_ );

	const onInput = ( term ) => {
		clearTimeout( timer.current );
		if ( ! term || term.length < 2 ) {
			return;
		}
		timer.current = setTimeout( () => {
			search( term )
				.then( ( items ) => {
					setNames( ( n ) => ( {
						...n,
						...Object.fromEntries(
							items.map( ( i ) => [ i.id, i.name ] )
						),
					} ) );
					setSuggestions(
						items.map( ( i ) => `${ i.name } (#${ i.id })` )
					);
				} )
				.catch( () => {} );
		}, 250 );
	};

	return (
		<FormTokenField
			label={ label }
			value={ tokens }
			suggestions={ suggestions }
			onInputChange={ onInput }
			placeholder={ placeholder }
			onChange={ ( next ) => {
				const ids = next
					.map( ( t ) => {
						const m = String(
							typeof t === 'string' ? t : t.value
						).match( /#(\d+)\)$/ );
						return m ? parseInt( m[ 1 ], 10 ) : null;
					} )
					.filter( Boolean );
				onChange( [ ...new Set( ids ) ] );
			} }
			help=""
			__nextHasNoMarginBottom
		/>
	);
}

export function TermPicker( { taxonomy, value, onChange, label } ) {
	const base = taxonomy === 'tags' ? '/tags' : '/categories';
	return (
		<IdTokenPicker
			label={ label }
			value={ value }
			onChange={ onChange }
			placeholder={ __( 'Type to search…', 'yourwordpressad' ) }
			search={ ( term ) =>
				api.wp( base, {
					search: term,
					per_page: 20,
					_fields: 'id,name',
				} )
			}
			resolve={ ( ids ) =>
				api.wp( base, {
					include: ids.join( ',' ),
					per_page: 100,
					_fields: 'id,name',
				} )
			}
		/>
	);
}

export function PostPicker( { value, onChange, label } ) {
	return (
		<IdTokenPicker
			label={ label }
			value={ value }
			onChange={ onChange }
			placeholder={ __( 'Type a title to search…', 'yourwordpressad' ) }
			search={ ( term ) =>
				api
					.wp( '/search', {
						search: term,
						per_page: 20,
						type: 'post',
					} )
					.then( ( r ) =>
						r.map( ( i ) => ( { id: i.id, name: i.title } ) )
					)
			}
			resolve={ ( ids ) =>
				api
					.wp( '/search', {
						include: ids.join( ',' ),
						per_page: 100,
						type: 'post',
					} )
					.then( ( r ) =>
						r.map( ( i ) => ( { id: i.id, name: i.title } ) )
					)
			}
		/>
	);
}
