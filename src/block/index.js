/**
 * Gutenberg block: yoursiteads/placement (rendered on the server).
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

const icon = (
	<svg
		viewBox="0 0 64 64"
		xmlns="http://www.w3.org/2000/svg"
		aria-hidden="true"
	>
		<rect width="64" height="64" rx="14" fill="#2563eb" />
		<rect x="9" y="14" width="46" height="37" rx="5" fill="#fff" />
		<rect x="9" y="14" width="46" height="8" rx="5" fill="#dbeafe" />
		<rect x="16" y="37" width="6" height="9" rx="1.5" fill="#1d4ed8" />
		<rect x="25" y="32" width="6" height="14" rx="1.5" fill="#1d4ed8" />
		<rect x="34" y="27" width="6" height="19" rx="1.5" fill="#1d4ed8" />
		<circle cx="47" cy="31" r="5" fill="#f59e0b" />
	</svg>
);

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
	const placements = useOptions( '/yoursiteads/v1/placements?per_page=200' );
	const ads = useOptions( '/yoursiteads/v1/ads?per_page=200&status=active' );
	const blockProps = useBlockProps();

	const mode = adId ? 'ad' : 'placement';
	const placementOptions = [
		{ value: 0, label: __( '— Select a placement —', 'yoursiteads' ) },
	].concat(
		( placements || [] ).map( ( p ) => ( { value: p.id, label: p.name } ) )
	);
	const adOptions = [
		{
			value: 0,
			label: __( '— Select an advertisement —', 'yoursiteads' ),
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
				label={ __( 'Show', 'yoursiteads' ) }
				value={ mode }
				options={ [
					{
						value: 'placement',
						label: __(
							'A placement (rotating ads)',
							'yoursiteads'
						),
					},
					{
						value: 'ad',
						label: __( 'A single advertisement', 'yoursiteads' ),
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
					label={ __( 'Placement', 'yoursiteads' ) }
					value={ placementId }
					options={ placementOptions }
					onChange={ ( v ) =>
						setAttributes( { placementId: parseInt( v, 10 ) || 0 } )
					}
					__nextHasNoMarginBottom
				/>
			) : (
				<SelectControl
					label={ __( 'Advertisement', 'yoursiteads' ) }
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

	let label = __( 'Choose what to display.', 'yoursiteads' );
	if ( selectedPlacement ) {
		label = sprintf(
			/* translators: %s: placement name */
			__( 'Placement: %s', 'yoursiteads' ),
			selectedPlacement.name
		);
	} else if ( selectedAd ) {
		label = sprintf(
			/* translators: %s: ad title */
			__( 'Advertisement: %s', 'yoursiteads' ),
			selectedAd.title
		);
	}

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Advertisement settings', 'yoursiteads' ) }
				>
					{ controls }
				</PanelBody>
			</InspectorControls>
			<Placeholder
				icon={ icon }
				label="YourSiteAds"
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
							'yoursiteads'
						) }
					</p>
				) : null }
			</Placeholder>
		</div>
	);
}

registerBlockType( metadata.name, {
	icon,
	edit: Edit,
	save: () => null,
} );
