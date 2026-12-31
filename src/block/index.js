/**
 * Gutenberg block: yourwordpressad/placement (rendered on the server).
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	Placeholder,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import metadata from './block.json';

function useOptions( path ) {
	const [ items, setItems ] = useState( null );
	useEffect( () => {
		let alive = true;
		apiFetch( { path } )
			.then( ( data ) => alive && setItems( data ) )
			.catch( () => alive && setItems( [] ) );
		return () => {
			alive = false;
		};
	}, [ path ] );
	return items;
}

function Edit( { attributes, setAttributes } ) {
	const { placementId, adId } = attributes;
	const placements = useOptions( '/ywa/v1/placements?per_page=200' );
	const ads = useOptions( '/ywa/v1/ads?per_page=200&status=active' );
	const blockProps = useBlockProps();

	const mode = adId ? 'ad' : 'placement';
	const placementOptions = [
		{ value: 0, label: __( '— Select a placement —', 'yourwordpressad' ) },
	].concat(
		( placements || [] ).map( ( p ) => ( { value: p.id, label: p.name } ) )
	);
	const adOptions = [
		{
			value: 0,
			label: __( '— Select an advertisement —', 'yourwordpressad' ),
		},
	].concat(
		( ads || [] ).map( ( a ) => ( { value: a.id, label: a.title } ) )
	);
	const selectedPlacement = ( placements || [] ).find(
		( p ) => p.id === placementId
	);
	const selectedAd = ( ads || [] ).find( ( a ) => a.id === adId );

	const controls = (
		<>
			<SelectControl
				label={ __( 'Show', 'yourwordpressad' ) }
				value={ mode }
				options={ [
					{
						value: 'placement',
						label: __(
							'A placement (rotating ads)',
							'yourwordpressad'
						),
					},
					{
						value: 'ad',
						label: __(
							'A single advertisement',
							'yourwordpressad'
						),
					},
				] }
				onChange={ ( v ) =>
					setAttributes(
						v === 'ad'
							? { placementId: 0, adId: ads?.[ 0 ]?.id || 0 }
							: { adId: 0 }
					)
				}
				__nextHasNoMarginBottom
			/>
			{ mode === 'placement' ? (
				<SelectControl
					label={ __( 'Placement', 'yourwordpressad' ) }
					value={ placementId }
					options={ placementOptions }
					onChange={ ( v ) =>
						setAttributes( { placementId: parseInt( v, 10 ) || 0 } )
					}
					__nextHasNoMarginBottom
				/>
			) : (
				<SelectControl
					label={ __( 'Advertisement', 'yourwordpressad' ) }
					value={ adId }
					options={ adOptions }
					onChange={ ( v ) =>
						setAttributes( { adId: parseInt( v, 10 ) || 0 } )
					}
					__nextHasNoMarginBottom
				/>
			) }
		</>
	);

	let label = __( 'Choose what to display.', 'yourwordpressad' );
	if ( selectedPlacement ) {
		label = sprintf(
			/* translators: %s: placement name */
			__( 'Placement: %s', 'yourwordpressad' ),
			selectedPlacement.name
		);
	} else if ( selectedAd ) {
		label = sprintf(
			/* translators: %s: ad title */
			__( 'Advertisement: %s', 'yourwordpressad' ),
			selectedAd.title
		);
	}

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Advertisement settings', 'yourwordpressad' ) }
				>
					{ controls }
				</PanelBody>
			</InspectorControls>
			<Placeholder
				icon="megaphone"
				label="YourWordpressAd"
				instructions={ label }
			>
				{ placements === null || ads === null ? (
					<Spinner />
				) : (
					! placementId && ! adId && controls
				) }
				{ placementId || adId ? (
					<p style={ { margin: 0, opacity: 0.7 } }>
						{ __(
							'Ads are selected live for each visitor on the published page.',
							'yourwordpressad'
						) }
					</p>
				) : null }
			</Placeholder>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
