import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TextControl,
	SelectControl,
	ToggleControl,
	CheckboxControl,
	Notice,
	RangeControl,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import * as api from '../lib/api';
import { num, pct, STATUS_LABELS } from '../lib/format';
import { useRoute } from '../lib/router';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	EmptyState,
	Table,
	Badge,
	useAsync,
	useToast,
	useConfirm,
	Field,
	CopyField,
} from '../components/ui';
import { PostPicker } from '../components/pickers';

const canManage = () => window.ywaAdmin?.canManage;

export default function Placements() {
	const [ route ] = useRoute();
	if ( route.view === 'new' || route.view === 'edit' ) {
		return (
			<PlacementEditor
				id={ route.view === 'edit' ? parseInt( route.id, 10 ) : 0 }
			/>
		);
	}
	return <PlacementList />;
}

function PlacementList() {
	const [ , go ] = useRoute();
	const notify = useToast();
	const [ confirm, dialog ] = useConfirm();
	const list = useAsync(
		() => api.get( '/placements', { per_page: 200 } ),
		[]
	);
	const meta = useAsync( () => api.get( '/meta' ), [] );
	const locName = ( id ) =>
		meta.data?.locations.find( ( l ) => l.id === id )?.name || id;
	const stratName = ( id ) =>
		meta.data?.strategies.find( ( s ) => s.id === id )?.label || id;

	const remove = async ( p ) => {
		if (
			! ( await confirm( {
				title: __( 'Delete placement?', 'yourwordpressad' ),
				message: __(
					'Ads are not deleted. Shortcodes and blocks that use this placement will stop showing ads.',
					'yourwordpressad'
				),
				confirmLabel: __( 'Delete', 'yourwordpressad' ),
				destructive: true,
			} ) )
		) {
			return;
		}
		api.del( `/placements/${ p.id }` )
			.then( () => {
				notify( __( 'Placement deleted.', 'yourwordpressad' ) );
				list.reload();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
	};

	const toggleStatus = ( p ) =>
		api
			.put( `/placements/${ p.id }`, {
				status: p.status === 'active' ? 'inactive' : 'active',
			} )
			.then( () => list.reload() )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );

	return (
		<>
			<PageHeader
				title={ __( 'Placements', 'yourwordpressad' ) }
				subtitle={ __(
					'Where advertisements appear on your site, and how ads are chosen for each spot.',
					'yourwordpressad'
				) }
				actions={
					canManage() && (
						<Button
							variant="primary"
							onClick={ () => go( { view: 'new' } ) }
						>
							{ __( 'New placement', 'yourwordpressad' ) }
						</Button>
					)
				}
			/>
			<ErrorNotice error={ list.error } onRetry={ list.reload } />
			{ list.loading && ! list.data && <Loading /> }
			{ list.data && list.data.length === 0 && (
				<Card>
					<EmptyState
						icon="📍"
						title={ __( 'No placements yet', 'yourwordpressad' ) }
						action={
							canManage() && (
								<Button
									variant="primary"
									onClick={ () => go( { view: 'new' } ) }
								>
									{ __( 'New placement', 'yourwordpressad' ) }
								</Button>
							)
						}
					>
						{ __(
							'A placement is a spot on your site (for example "after the post content") with a pool of ads that rotate in it.',
							'yourwordpressad'
						) }
					</EmptyState>
				</Card>
			) }
			<div className="ywa-placement-grid">
				{ ( list.data || [] ).map( ( p ) => (
					<Card
						key={ p.id }
						title={ p.name }
						actions={
							<Badge status={ p.status }>
								{ STATUS_LABELS[ p.status ] }
							</Badge>
						}
						className="ywa-placement"
					>
						<dl className="ywa-dl">
							<dt>{ __( 'Location', 'yourwordpressad' ) }</dt>
							<dd>
								{ locName( p.location ) }
								{ p.location === 'between_content'
									? ` (${ sprintf(
											/* translators: %d: paragraph */ __(
												'after paragraph %d',
												'yourwordpressad'
											),
											p.paragraph
									  ) })`
									: '' }
							</dd>
							<dt>{ __( 'Strategy', 'yourwordpressad' ) }</dt>
							<dd>{ stratName( p.strategy ) }</dd>
							<dt>{ __( 'Ads', 'yourwordpressad' ) }</dt>
							<dd>
								{ sprintf(
									/* translators: 1: active, 2: total */ __(
										'%1$d active of %2$d',
										'yourwordpressad'
									),
									p.ads.filter(
										( a ) => a.status === 'active'
									).length,
									p.ads.length
								) }
								{ p.ads_per_slot > 1
									? ` · ${ sprintf(
											/* translators: %d: count */ __(
												'%d shown at once',
												'yourwordpressad'
											),
											p.ads_per_slot
									  ) }`
									: '' }
							</dd>
							<dt>{ __( 'Devices', 'yourwordpressad' ) }</dt>
							<dd>
								{ p.devices.length
									? p.devices.join( ', ' )
									: __( 'All', 'yourwordpressad' ) }
							</dd>
						</dl>
						<CopyField value={ p.shortcode } />
						{ canManage() && (
							<div className="ywa-buttons">
								<Button
									variant="primary"
									size="small"
									onClick={ () =>
										go( { view: 'edit', id: p.id } )
									}
								>
									{ __( 'Edit', 'yourwordpressad' ) }
								</Button>
								<Button
									variant="secondary"
									size="small"
									onClick={ () =>
										go( {
											view: 'edit',
											id: p.id,
											tab: 'simulate',
										} )
									}
								>
									{ __( 'Simulate', 'yourwordpressad' ) }
								</Button>
								<Button
									variant="tertiary"
									size="small"
									onClick={ () => toggleStatus( p ) }
								>
									{ p.status === 'active'
										? __( 'Deactivate', 'yourwordpressad' )
										: __( 'Activate', 'yourwordpressad' ) }
								</Button>
								<Button
									variant="tertiary"
									size="small"
									isDestructive
									onClick={ () => remove( p ) }
								>
									{ __( 'Delete', 'yourwordpressad' ) }
								</Button>
							</div>
						) }
					</Card>
				) ) }
			</div>
			{ dialog }
		</>
	);
}

const EMPTY = {
	name: '',
	slug: '',
	location: 'after_content',
	status: 'active',
	strategy: 'weighted',
	ads_per_slot: 1,
	paragraph: 3,
	max_width: 0,
	max_height: 0,
	devices: [],
	alignment: 'center',
	settings: {
		post_types: [],
		sidebar_id: '',
		sidebar_pos: 'before',
		css_class: '',
		singular: true,
	},
	ads: [],
};

function PlacementEditor( { id } ) {
	const [ route, go ] = useRoute();
	const notify = useToast();
	const [ p, setP ] = useState( id ? null : EMPTY );
	const [ errors, setErrors ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ addAd, setAddAd ] = useState( '' );
	const meta = useAsync( () => api.get( '/meta' ), [] );
	const ads = useAsync(
		() =>
			api.get( '/ads', { per_page: 500, status: 'draft,active,paused' } ),
		[]
	);

	useEffect( () => {
		if ( ! id && meta.data?.default_strategy ) {
			setP( ( x ) =>
				x.strategy === EMPTY.strategy
					? { ...x, strategy: meta.data.default_strategy }
					: x
			);
		}
	}, [ id, meta.data ] );

	useEffect( () => {
		if ( id ) {
			api.get( `/placements/${ id }` )
				.then( ( d ) =>
					setP( {
						...EMPTY,
						...d,
						settings: { ...EMPTY.settings, ...d.settings },
					} )
				)
				.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ id ] );

	if ( ! p ) {
		return <Loading />;
	}
	const set = ( patch ) => setP( ( x ) => ( { ...x, ...patch } ) );
	const setS = ( patch ) =>
		setP( ( x ) => ( { ...x, settings: { ...x.settings, ...patch } } ) );
	const toggle = ( list, v ) =>
		list.includes( v ) ? list.filter( ( x ) => x !== v ) : [ ...list, v ];
	const strategy = meta.data?.strategies.find( ( s ) => s.id === p.strategy );
	const inPool = new Set( p.ads.map( ( a ) => a.ad_id ) );
	const available = ( ads.data || [] ).filter(
		( a ) => ! inPool.has( a.id )
	);

	const save = () => {
		setSaving( true );
		setErrors( {} );
		const payload = {
			name: p.name,
			slug: p.slug,
			location: p.location,
			status: p.status,
			strategy: p.strategy,
			ads_per_slot: p.ads_per_slot,
			paragraph: p.paragraph,
			max_width: p.max_width,
			max_height: p.max_height,
			devices: p.devices,
			alignment: p.alignment,
			settings: p.settings,
			pool: p.ads.map( ( a ) => ( {
				ad_id: a.ad_id,
				weight_override: a.weight_override,
			} ) ),
		};
		( id
			? api.put( `/placements/${ id }`, payload )
			: api.post( '/placements', payload )
		)
			.then( ( saved ) => {
				notify( __( 'Placement saved.', 'yourwordpressad' ) );
				if ( ! id ) {
					go( { view: 'edit', id: saved.id }, { replace: true } );
				} else {
					setP( {
						...EMPTY,
						...saved,
						settings: { ...EMPTY.settings, ...saved.settings },
					} );
				}
			} )
			.catch( ( e ) => {
				setErrors( api.fieldErrors( e ) );
				notify( api.errorMessage( e ), 'error' );
			} )
			.finally( () => setSaving( false ) );
	};

	const isContent = [
		'before_content',
		'after_content',
		'between_content',
	].includes( p.location );

	return (
		<>
			<PageHeader
				back={ {
					label: __( 'All placements', 'yourwordpressad' ),
					onClick: () => go( {} ),
				} }
				title={ id ? p.name : __( 'New placement', 'yourwordpressad' ) }
				actions={
					<Button
						variant="primary"
						isBusy={ saving }
						disabled={ saving || ! canManage() }
						onClick={ save }
					>
						{ __( 'Save placement', 'yourwordpressad' ) }
					</Button>
				}
			/>
			{ Object.keys( errors ).length > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ Object.values( errors ).join( ' ' ) }
				</Notice>
			) }
			<div className="ywa-editor">
				<div className="ywa-editor__main">
					<Card title={ __( 'Location', 'yourwordpressad' ) }>
						<div className="ywa-cols">
							<Field error={ errors.name }>
								<TextControl
									label={ __( 'Name', 'yourwordpressad' ) }
									value={ p.name }
									onChange={ ( name ) => set( { name } ) }
									__nextHasNoMarginBottom
								/>
							</Field>
							<TextControl
								label={ __( 'Slug', 'yourwordpressad' ) }
								help={ __(
									'Used in shortcodes. Generated from the name if empty.',
									'yourwordpressad'
								) }
								value={ p.slug }
								onChange={ ( slug ) => set( { slug } ) }
								__nextHasNoMarginBottom
							/>
						</div>
						<SelectControl
							label={ __(
								'Where should ads appear?',
								'yourwordpressad'
							) }
							value={ p.location }
							options={ ( meta.data?.locations || [] ).map(
								( l ) => ( { value: l.id, label: l.name } )
							) }
							onChange={ ( location ) => set( { location } ) }
							__nextHasNoMarginBottom
						/>
						{ p.location === 'between_content' && (
							<TextControl
								type="number"
								min={ 1 }
								label={ __(
									'Insert after paragraph',
									'yourwordpressad'
								) }
								help={ __(
									'Posts with fewer paragraphs will not show this placement.',
									'yourwordpressad'
								) }
								value={ p.paragraph }
								onChange={ ( v ) =>
									set( { paragraph: parseInt( v || 1, 10 ) } )
								}
								__nextHasNoMarginBottom
							/>
						) }
						{ isContent && (
							<>
								<Field
									label={ __(
										'Post types',
										'yourwordpressad'
									) }
									help={ __(
										'None selected = posts and pages (see Settings).',
										'yourwordpressad'
									) }
								>
									<div className="ywa-checks ywa-checks--inline">
										{ ( meta.data?.post_types || [] ).map(
											( pt ) => (
												<CheckboxControl
													key={ pt.id }
													label={ pt.name }
													checked={ p.settings.post_types.includes(
														pt.id
													) }
													onChange={ () =>
														setS( {
															post_types: toggle(
																p.settings
																	.post_types,
																pt.id
															),
														} )
													}
													__nextHasNoMarginBottom
												/>
											)
										) }
									</div>
								</Field>
								<ToggleControl
									label={ __(
										'Only on single posts/pages (not in archive lists)',
										'yourwordpressad'
									) }
									checked={ !! p.settings.singular }
									onChange={ ( singular ) =>
										setS( { singular } )
									}
									__nextHasNoMarginBottom
								/>
							</>
						) }
						{ p.location === 'sidebar' && (
							<div className="ywa-cols">
								<SelectControl
									label={ __( 'Sidebar', 'yourwordpressad' ) }
									value={ p.settings.sidebar_id }
									options={ [
										{
											value: '',
											label: __(
												'First sidebar on the page',
												'yourwordpressad'
											),
										},
										...( meta.data?.sidebars || [] ).map(
											( s ) => ( {
												value: s.id,
												label: s.name,
											} )
										),
									] }
									onChange={ ( sidebar_id ) =>
										setS( { sidebar_id } )
									}
									help={
										! ( meta.data?.sidebars || [] ).length
											? __(
													'Your theme has no classic sidebars. Use the YourWordpressAd block instead.',
													'yourwordpressad'
											  )
											: undefined
									}
									__nextHasNoMarginBottom
								/>
								<SelectControl
									label={ __(
										'Position',
										'yourwordpressad'
									) }
									value={ p.settings.sidebar_pos }
									options={ [
										{
											value: 'before',
											label: __(
												'Top of sidebar',
												'yourwordpressad'
											),
										},
										{
											value: 'after',
											label: __(
												'Bottom of sidebar',
												'yourwordpressad'
											),
										},
									] }
									onChange={ ( sidebar_pos ) =>
										setS( { sidebar_pos } )
									}
									__nextHasNoMarginBottom
								/>
							</div>
						) }
						{ p.location === 'header' && (
							<p className="ywa-muted">
								{ __(
									'Shown right after the opening <body> tag. Requires a theme that calls wp_body_open() (all modern themes do).',
									'yourwordpressad'
								) }
							</p>
						) }
						{ id > 0 && (
							<div className="ywa-embed">
								<CopyField
									label={ __(
										'Shortcode',
										'yourwordpressad'
									) }
									value={ p.shortcode }
								/>
								<CopyField
									label={ __(
										'PHP template tag',
										'yourwordpressad'
									) }
									value={ p.php }
								/>
								<p className="ywa-muted">
									{ __(
										'You can also insert the "YourWordpressAd" block in the editor or the "YourWordpressAd Placement" widget.',
										'yourwordpressad'
									) }
								</p>
							</div>
						) }
					</Card>

					<Card
						title={ __(
							'Ads in this placement',
							'yourwordpressad'
						) }
					>
						<Table
							rowKey="ad_id"
							rows={ p.ads }
							empty={
								<p className="ywa-muted">
									{ __(
										'No ads assigned yet. Add ads below.',
										'yourwordpressad'
									) }
								</p>
							}
							columns={ [
								{
									key: 'title',
									label: __(
										'Advertisement',
										'yourwordpressad'
									),
								},
								{
									key: 'status',
									label: __( 'Status', 'yourwordpressad' ),
									render: ( a ) => (
										<Badge status={ a.status } />
									),
								},
								{
									key: 'priority',
									label: __( 'Priority', 'yourwordpressad' ),
									align: 'right',
								},
								{
									key: 'weight',
									label: __(
										'Weight here',
										'yourwordpressad'
									),
									render: ( a ) => (
										<TextControl
											type="number"
											min={ 1 }
											max={ 100 }
											label={ __(
												'Weight override',
												'yourwordpressad'
											) }
											hideLabelFromVision
											placeholder={ String( a.weight ) }
											value={ a.weight_override ?? '' }
											onChange={ ( v ) =>
												set( {
													ads: p.ads.map( ( x ) =>
														x.ad_id === a.ad_id
															? {
																	...x,
																	weight_override:
																		v === ''
																			? null
																			: Math.max(
																					1,
																					Math.min(
																						100,
																						parseInt(
																							v,
																							10
																						) ||
																							1
																					)
																			  ),
															  }
															: x
													),
												} )
											}
											__nextHasNoMarginBottom
										/>
									),
								},
								{
									key: 'remove',
									label: '',
									render: ( a ) => (
										<Button
											variant="link"
											isDestructive
											onClick={ () =>
												set( {
													ads: p.ads.filter(
														( x ) =>
															x.ad_id !== a.ad_id
													),
												} )
											}
										>
											{ __(
												'Remove',
												'yourwordpressad'
											) }
										</Button>
									),
								},
							] }
						/>
						<div className="ywa-inline">
							<SelectControl
								label={ __(
									'Add advertisement',
									'yourwordpressad'
								) }
								value={ addAd }
								options={ [
									{
										value: '',
										label: __(
											'— Choose an ad —',
											'yourwordpressad'
										),
									},
									...available.map( ( a ) => ( {
										value: String( a.id ),
										label: `${ a.title } (${
											STATUS_LABELS[ a.status ]
										})`,
									} ) ),
								] }
								onChange={ setAddAd }
								__nextHasNoMarginBottom
							/>
							<Button
								variant="secondary"
								disabled={ ! addAd }
								onClick={ () => {
									const ad = ads.data.find(
										( a ) => a.id === parseInt( addAd, 10 )
									);
									set( {
										ads: [
											...p.ads,
											{
												ad_id: ad.id,
												title: ad.title,
												status: ad.status,
												weight: ad.weight,
												priority: ad.priority,
												weight_override: null,
											},
										],
									} );
									setAddAd( '' );
								} }
							>
								{ __( 'Add', 'yourwordpressad' ) }
							</Button>
						</div>
						<p className="ywa-muted">
							{ __(
								'"Weight here" overrides the ad\'s own weight in this placement only. Leave empty to use the ad\'s weight.',
								'yourwordpressad'
							) }
						</p>
					</Card>

					<Card title={ __( 'Delivery', 'yourwordpressad' ) }>
						<Field label={ __( 'Strategy', 'yourwordpressad' ) }>
							<div className="ywa-strategies">
								{ ( meta.data?.strategies || [] ).map(
									( s ) => (
										// eslint-disable-next-line jsx-a11y/label-has-associated-control -- the radio input is nested inside the label.
										<label
											key={ s.id }
											className={
												p.strategy === s.id
													? 'is-active'
													: ''
											}
										>
											<input
												type="radio"
												name="ywa-strategy"
												value={ s.id }
												checked={ p.strategy === s.id }
												onChange={ () =>
													set( { strategy: s.id } )
												}
											/>
											<strong>{ s.label }</strong>
											<span>{ s.description }</span>
										</label>
									)
								) }
							</div>
						</Field>
						{ strategy && strategy.id === 'performance' && (
							<p className="ywa-muted">
								{ __(
									'Exploration share and minimum data are configured in Settings → Optimization.',
									'yourwordpressad'
								) }
							</p>
						) }
						<div className="ywa-cols">
							<RangeControl
								label={ __(
									'Ads shown at once',
									'yourwordpressad'
								) }
								min={ 1 }
								max={ 10 }
								value={ p.ads_per_slot }
								onChange={ ( ads_per_slot ) =>
									set( { ads_per_slot } )
								}
								__nextHasNoMarginBottom
							/>
							<SelectControl
								label={ __( 'Alignment', 'yourwordpressad' ) }
								value={ p.alignment }
								options={ [
									{
										value: 'center',
										label: __(
											'Center',
											'yourwordpressad'
										),
									},
									{
										value: 'left',
										label: __( 'Left', 'yourwordpressad' ),
									},
									{
										value: 'right',
										label: __( 'Right', 'yourwordpressad' ),
									},
									{
										value: 'none',
										label: __( 'None', 'yourwordpressad' ),
									},
								] }
								onChange={ ( alignment ) =>
									set( { alignment } )
								}
								__nextHasNoMarginBottom
							/>
						</div>
						<div className="ywa-cols">
							<TextControl
								type="number"
								min={ 0 }
								label={ __(
									'Maximum ad width (px)',
									'yourwordpressad'
								) }
								help={ __(
									'0 = any. Wider fixed-size ads are skipped here.',
									'yourwordpressad'
								) }
								value={ p.max_width }
								onChange={ ( v ) =>
									set( { max_width: parseInt( v || 0, 10 ) } )
								}
								__nextHasNoMarginBottom
							/>
							<TextControl
								type="number"
								min={ 0 }
								label={ __(
									'Maximum ad height (px)',
									'yourwordpressad'
								) }
								help={ __( '0 = any.', 'yourwordpressad' ) }
								value={ p.max_height }
								onChange={ ( v ) =>
									set( {
										max_height: parseInt( v || 0, 10 ),
									} )
								}
								__nextHasNoMarginBottom
							/>
						</div>
						<Field
							label={ __( 'Show on devices', 'yourwordpressad' ) }
							help={ __(
								'None selected = all devices.',
								'yourwordpressad'
							) }
						>
							<div className="ywa-checks ywa-checks--inline">
								{ [ 'desktop', 'tablet', 'mobile' ].map(
									( d ) => (
										<CheckboxControl
											key={ d }
											label={
												{
													desktop: __(
														'Desktop',
														'yourwordpressad'
													),
													tablet: __(
														'Tablet',
														'yourwordpressad'
													),
													mobile: __(
														'Mobile',
														'yourwordpressad'
													),
												}[ d ]
											}
											checked={ p.devices.includes( d ) }
											onChange={ () =>
												set( {
													devices: toggle(
														p.devices,
														d
													),
												} )
											}
											__nextHasNoMarginBottom
										/>
									)
								) }
							</div>
						</Field>
						<div className="ywa-cols">
							<TextControl
								label={ __(
									'Extra CSS class',
									'yourwordpressad'
								) }
								value={ p.settings.css_class }
								onChange={ ( css_class ) =>
									setS( { css_class } )
								}
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __(
									'Placement active',
									'yourwordpressad'
								) }
								checked={ p.status === 'active' }
								onChange={ ( on ) =>
									set( {
										status: on ? 'active' : 'inactive',
									} )
								}
								__nextHasNoMarginBottom
							/>
						</div>
					</Card>
				</div>
				<aside className="ywa-editor__side">
					{ id > 0 ? (
						<Simulator
							id={ id }
							highlight={ route.tab === 'simulate' }
						/>
					) : (
						<Card
							title={ __(
								'Delivery simulator',
								'yourwordpressad'
							) }
						>
							<p className="ywa-muted">
								{ __(
									'Save the placement to simulate which ads would be shown.',
									'yourwordpressad'
								) }
							</p>
						</Card>
					) }
				</aside>
			</div>
		</>
	);
}

function Simulator( { id, highlight } ) {
	const [ ctx, setCtx ] = useState( {
		device: 'desktop',
		logged_in: false,
		is_home: false,
		post_ids: [],
		country: '',
		datetime: '',
	} );
	const [ result, setResult ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const set = ( patch ) => setCtx( ( c ) => ( { ...c, ...patch } ) );

	const run = () => {
		setBusy( true );
		setError( null );
		api.post( `/placements/${ id }/simulate`, {
			...ctx,
			post_id: ctx.post_ids[ 0 ] || 0,
		} )
			.then( setResult )
			.catch( setError )
			.finally( () => setBusy( false ) );
	};
	useEffect( run, [ id ] ); // eslint-disable-line react-hooks/exhaustive-deps

	return (
		<Card
			title={ __( 'Delivery simulator', 'yourwordpressad' ) }
			className={ highlight ? 'is-highlighted' : '' }
		>
			<p className="ywa-muted">
				{ __(
					'See exactly which saved ads are eligible for a visitor and how likely each one is to be shown.',
					'yourwordpressad'
				) }
			</p>
			<div className="ywa-cols">
				<SelectControl
					label={ __( 'Device', 'yourwordpressad' ) }
					value={ ctx.device }
					options={ [
						{
							value: 'desktop',
							label: __( 'Desktop', 'yourwordpressad' ),
						},
						{
							value: 'tablet',
							label: __( 'Tablet', 'yourwordpressad' ),
						},
						{
							value: 'mobile',
							label: __( 'Mobile', 'yourwordpressad' ),
						},
					] }
					onChange={ ( device ) => set( { device } ) }
					__nextHasNoMarginBottom
				/>
				<TextControl
					label={ __( 'Country code', 'yourwordpressad' ) }
					placeholder="US"
					maxLength={ 2 }
					value={ ctx.country }
					onChange={ ( country ) =>
						set( { country: country.toUpperCase() } )
					}
					__nextHasNoMarginBottom
				/>
			</div>
			<ToggleControl
				label={ __( 'Logged-in visitor', 'yourwordpressad' ) }
				checked={ ctx.logged_in }
				onChange={ ( logged_in ) => set( { logged_in } ) }
				__nextHasNoMarginBottom
			/>
			<ToggleControl
				label={ __( 'Home page', 'yourwordpressad' ) }
				checked={ ctx.is_home }
				onChange={ ( is_home ) => set( { is_home } ) }
				__nextHasNoMarginBottom
			/>
			<PostPicker
				label={ __( 'Viewing post/page', 'yourwordpressad' ) }
				value={ ctx.post_ids }
				onChange={ ( post_ids ) =>
					set( { post_ids: post_ids.slice( -1 ) } )
				}
			/>
			<TextControl
				type="datetime-local"
				label={ __( 'Date and time (site time)', 'yourwordpressad' ) }
				help={ __( 'Empty = now', 'yourwordpressad' ) }
				value={ ctx.datetime }
				onChange={ ( datetime ) => set( { datetime } ) }
				__nextHasNoMarginBottom
			/>
			<Button variant="primary" isBusy={ busy } onClick={ run }>
				{ __( 'Run simulation', 'yourwordpressad' ) }
			</Button>
			{ error && <ErrorNotice error={ api.errorMessage( error ) } /> }
			{ result && (
				<div className="ywa-sim">
					<p>
						<strong>{ result.strategy_label }</strong> ·{ ' ' }
						{ sprintf(
							/* translators: %d: count */ __(
								'%d ad(s) per view',
								'yourwordpressad'
							),
							result.ads_per_slot
						) }
					</p>
					{ result.placement_reason && (
						<Notice status="warning" isDismissible={ false }>
							{ result.reasons[ result.placement_reason ] }
						</Notice>
					) }
					{ ! result.candidates.length &&
						! result.placement_reason && (
							<p className="ywa-muted">
								{ __(
									'No ads in this placement.',
									'yourwordpressad'
								) }
							</p>
						) }
					<ul className="ywa-sim__list">
						{ result.candidates.map( ( c ) => (
							<li
								key={ c.ad_id }
								className={
									c.eligible ? 'is-eligible' : 'is-rejected'
								}
							>
								<span className="ywa-sim__title">
									{ c.title || `#${ c.ad_id }` }
								</span>
								{ c.eligible ? (
									<>
										<span className="ywa-sim__bar">
											<span
												style={ {
													width: c.probability + '%',
												} }
											/>
										</span>
										<span className="ywa-sim__meta">
											{ pct( c.probability, 1 ) } ·{ ' ' }
											{ sprintf(
												/* translators: 1: weight, 2: priority */ __(
													'weight %1$s, priority %2$d',
													'yourwordpressad'
												),
												c.weight,
												c.priority
											) }
											{ c.pacing !== 1
												? ` · ${ sprintf(
														/* translators: %s: factor */ __(
															'pacing ×%s',
															'yourwordpressad'
														),
														c.pacing
												  ) }`
												: '' }{ ' ' }
											·{ ' ' }
											{ sprintf(
												/* translators: %s: CTR */ __(
													'expected CTR %s',
													'yourwordpressad'
												),
												pct( c.ctr_smoothed )
											) }{ ' ' }
											·{ ' ' }
											{ sprintf(
												/* translators: %s: number */ __(
													'%s today',
													'yourwordpressad'
												),
												num( c.served_today )
											) }
										</span>
									</>
								) : (
									<span className="ywa-sim__reason">
										{ c.reason_text }
									</span>
								) }
							</li>
						) ) }
					</ul>
				</div>
			) }
		</Card>
	);
}
