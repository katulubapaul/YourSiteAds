import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TextControl,
	TextareaControl,
	SelectControl,
	ToggleControl,
	CheckboxControl,
	Notice,
	RangeControl,
} from '@wordpress/components';
import { useState, useEffect, useRef } from '@wordpress/element';
import * as api from '../lib/api';
import {
	num,
	pct,
	date,
	toInput,
	fromInput,
	STATUS_LABELS,
} from '../lib/format';
import { useRoute, pageUrl } from '../lib/router';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	EmptyState,
	Table,
	Badge,
	Pagination,
	useAsync,
	useToast,
	useConfirm,
	Field,
	CopyField,
} from '../components/ui';
import { MediaButton, TermPicker, PostPicker } from '../components/pickers';
import Performance from '../components/performance';

const canManage = () => window.ywaAdmin?.canManage;

export default function Ads() {
	const [ route ] = useRoute();
	if ( route.view === 'new' || route.view === 'edit' ) {
		return (
			<AdEditor
				id={ route.view === 'edit' ? parseInt( route.id, 10 ) : 0 }
			/>
		);
	}
	if ( route.view === 'view' && route.id ) {
		return <AdDetail id={ parseInt( route.id, 10 ) } />;
	}
	return <AdList />;
}

/* ------------------------------------------------------------------ */
/* List                                                                */
/* ------------------------------------------------------------------ */

function useAdActions( reload ) {
	const notify = useToast();
	const [ confirm, dialog ] = useConfirm();
	const [ , go ] = useRoute();

	const setStatus = ( ad, status ) =>
		api
			.post( `/ads/${ ad.id }/status`, { status } )
			.then( () => {
				notify(
					sprintf(
						/* translators: 1: title, 2: status */ __(
							'"%1$s" is now %2$s.',
							'yourwordpressad'
						),
						ad.title,
						STATUS_LABELS[ status ].toLowerCase()
					)
				);
				reload();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );

	const duplicate = ( ad ) =>
		api
			.post( `/ads/${ ad.id }/duplicate` )
			.then( ( copy ) => {
				notify(
					__(
						'Advertisement duplicated as a draft.',
						'yourwordpressad'
					)
				);
				go( { view: 'edit', id: copy.id } );
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );

	const remove = async ( ad, after ) => {
		const ok = await confirm( {
			title: __( 'Delete advertisement permanently?', 'yourwordpressad' ),
			message: sprintf(
				/* translators: %s: title */ __(
					'"%s" and all of its statistics will be deleted. Archive it instead if you want to keep its reports.',
					'yourwordpressad'
				),
				ad.title
			),
			confirmLabel: __( 'Delete permanently', 'yourwordpressad' ),
			destructive: true,
		} );
		if ( ! ok ) {
			return;
		}
		api.del( `/ads/${ ad.id }` )
			.then( () => {
				notify( __( 'Advertisement deleted.', 'yourwordpressad' ) );
				( after || reload )();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
	};
	return { setStatus, duplicate, remove, dialog, confirm, notify };
}

function AdList() {
	const [ route, go ] = useRoute();
	const [ search, setSearch ] = useState( route.s || '' );
	const [ selected, setSelected ] = useState( [] );
	const status = route.status || '';
	const page = parseInt( route.paged || '1', 10 );
	const sort = {
		orderby: route.orderby || 'id',
		order: route.order || 'desc',
	};
	const counts = useAsync(
		() => api.get( '/dashboard' ).then( ( d ) => d.counts.ads ),
		[]
	);
	const campaigns = useAsync(
		() => api.get( '/campaigns', { per_page: 200 } ),
		[]
	);
	const list = useAsync(
		() =>
			api.list( '/ads', {
				status: status || 'draft,active,paused',
				...( status === 'all' ? { status: '' } : {} ),
				search: route.s,
				page,
				per_page: 20,
				orderby: sort.orderby,
				order: sort.order,
				campaign_id: route.campaign_id,
				type: route.type,
			} ),
		[
			status,
			route.s,
			page,
			sort.orderby,
			sort.order,
			route.campaign_id,
			route.type,
		]
	);
	const actions = useAdActions( () => {
		list.reload();
		counts.reload();
	} );

	const set = ( params ) => go( { ...route, paged: '', ...params } );
	const tabs = [
		{
			key: '',
			label: __( 'Current', 'yourwordpressad' ),
			count:
				( counts.data?.active || 0 ) +
				( counts.data?.paused || 0 ) +
				( counts.data?.draft || 0 ),
		},
		{
			key: 'active',
			label: STATUS_LABELS.active,
			count: counts.data?.active,
		},
		{
			key: 'paused',
			label: STATUS_LABELS.paused,
			count: counts.data?.paused,
		},
		{ key: 'draft', label: STATUS_LABELS.draft, count: counts.data?.draft },
		{
			key: 'archived',
			label: STATUS_LABELS.archived,
			count: counts.data?.archived,
		},
	];

	const bulk = ( action ) => {
		const run = () =>
			api
				.post( '/ads/bulk', { ids: selected, action } )
				.then( ( r ) => {
					const failed = r.results.filter( ( x ) => ! x.success );
					actions.notify(
						failed.length
							? sprintf(
									/* translators: 1: updated count, 2: failed count, 3: error messages */ __(
										'%1$d updated, %2$d failed: %3$s',
										'yourwordpressad'
									),
									r.results.length - failed.length,
									failed.length,
									failed.map( ( f ) => f.message ).join( ' ' )
							  )
							: __( 'Bulk action completed.', 'yourwordpressad' ),
						failed.length ? 'error' : 'success'
					);
					setSelected( [] );
					list.reload();
					counts.reload();
				} )
				.catch( ( e ) =>
					actions.notify( api.errorMessage( e ), 'error' )
				);
		if ( action === 'delete' ) {
			actions
				.confirm( {
					title: __(
						'Delete selected advertisements?',
						'yourwordpressad'
					),
					message: __(
						'They will be permanently deleted together with their statistics.',
						'yourwordpressad'
					),
					confirmLabel: __( 'Delete permanently', 'yourwordpressad' ),
					destructive: true,
				} )
				.then( ( ok ) => ok && run() );
		} else {
			run();
		}
	};

	const campaignName = ( id ) =>
		campaigns.data?.find( ( c ) => c.id === id )?.name;

	return (
		<>
			<PageHeader
				title={ __( 'Advertisements', 'yourwordpressad' ) }
				subtitle={ __(
					'Create, schedule and manage every advertisement on your site.',
					'yourwordpressad'
				) }
				actions={
					canManage() && (
						<Button
							variant="primary"
							onClick={ () => go( { view: 'new' } ) }
						>
							{ __( 'Create advertisement', 'yourwordpressad' ) }
						</Button>
					)
				}
			/>
			<div className="ywa-subnav">
				{ tabs.map( ( t ) => (
					<button
						key={ t.key }
						type="button"
						className={ status === t.key ? 'is-active' : '' }
						onClick={ () => set( { status: t.key } ) }
					>
						{ t.label }{ ' ' }
						{ t.count !== undefined && (
							<span className="ywa-count">{ t.count }</span>
						) }
					</button>
				) ) }
			</div>
			<Card flush>
				<div className="ywa-toolbar ywa-pad">
					<form
						className="ywa-search"
						onSubmit={ ( e ) => {
							e.preventDefault();
							set( { s: search } );
						} }
					>
						<TextControl
							type="search"
							label={ __(
								'Search advertisements',
								'yourwordpressad'
							) }
							hideLabelFromVision
							placeholder={ __( 'Search…', 'yourwordpressad' ) }
							value={ search }
							onChange={ setSearch }
							__nextHasNoMarginBottom
						/>
					</form>
					<SelectControl
						label={ __( 'Type', 'yourwordpressad' ) }
						hideLabelFromVision
						value={ route.type || '' }
						options={ [
							{
								value: '',
								label: __( 'All types', 'yourwordpressad' ),
							},
							{
								value: 'image',
								label: __( 'Image', 'yourwordpressad' ),
							},
							{
								value: 'text',
								label: __( 'Text', 'yourwordpressad' ),
							},
							{ value: 'html', label: 'HTML' },
							{
								value: 'responsive',
								label: __( 'Responsive', 'yourwordpressad' ),
							},
						] }
						onChange={ ( type ) => set( { type } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Campaign', 'yourwordpressad' ) }
						hideLabelFromVision
						value={ route.campaign_id || '' }
						options={ [
							{
								value: '',
								label: __( 'All campaigns', 'yourwordpressad' ),
							},
							...( campaigns.data || [] ).map( ( c ) => ( {
								value: String( c.id ),
								label: c.name,
							} ) ),
						] }
						onChange={ ( campaign_id ) => set( { campaign_id } ) }
						__nextHasNoMarginBottom
					/>
					<span className="ywa-spacer" />
					{ canManage() && selected.length > 0 && (
						<div className="ywa-buttons">
							<span className="ywa-muted">
								{ sprintf(
									/* translators: %d: count */ __(
										'%d selected',
										'yourwordpressad'
									),
									selected.length
								) }
							</span>
							<Button
								variant="secondary"
								size="small"
								onClick={ () => bulk( 'activate' ) }
							>
								{ __( 'Activate', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="secondary"
								size="small"
								onClick={ () => bulk( 'pause' ) }
							>
								{ __( 'Pause', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="secondary"
								size="small"
								onClick={ () => bulk( 'archive' ) }
							>
								{ __( 'Archive', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="secondary"
								size="small"
								isDestructive
								onClick={ () => bulk( 'delete' ) }
							>
								{ __( 'Delete', 'yourwordpressad' ) }
							</Button>
						</div>
					) }
				</div>
				<ErrorNotice error={ list.error } onRetry={ list.reload } />
				{ list.loading && ! list.data ? (
					<Loading />
				) : (
					<div className={ list.loading ? 'is-refreshing' : '' }>
						<Table
							rows={ list.data?.items || [] }
							selectable={ canManage() }
							selected={ selected }
							onSelect={ setSelected }
							sort={ sort }
							onSort={ ( s ) => go( { ...route, ...s } ) }
							empty={
								<EmptyState
									title={
										route.s ||
										status ||
										route.type ||
										route.campaign_id
											? __(
													'No advertisements match these filters',
													'yourwordpressad'
											  )
											: __(
													'No advertisements yet',
													'yourwordpressad'
											  )
									}
									action={
										canManage() && (
											<Button
												variant="primary"
												onClick={ () =>
													go( { view: 'new' } )
												}
											>
												{ __(
													'Create advertisement',
													'yourwordpressad'
												) }
											</Button>
										)
									}
								>
									{ __(
										'Image banners, text ads, HTML snippets and responsive creatives are supported.',
										'yourwordpressad'
									) }
								</EmptyState>
							}
							columns={ [
								{
									key: 'title',
									label: __(
										'Advertisement',
										'yourwordpressad'
									),
									sort: 'title',
									render: ( ad ) => (
										<div className="ywa-cell-title">
											<a
												href={ pageUrl( 'ads', {
													view: 'view',
													id: ad.id,
												} ) }
												onClick={ ( e ) => {
													e.preventDefault();
													go( {
														view: 'view',
														id: ad.id,
													} );
												} }
											>
												<strong>{ ad.title }</strong>
											</a>
											<span className="ywa-muted">
												{ ad.type }{ ' ' }
												{ ad.width && ad.height
													? `· ${ ad.width }×${ ad.height }`
													: '' }{ ' ' }
												{ campaignName( ad.campaign_id )
													? `· ${ campaignName(
															ad.campaign_id
													  ) }`
													: '' }
											</span>
											{ canManage() && (
												<span className="ywa-row-actions">
													<button
														type="button"
														onClick={ () =>
															go( {
																view: 'edit',
																id: ad.id,
															} )
														}
													>
														{ __(
															'Edit',
															'yourwordpressad'
														) }
													</button>
													<button
														type="button"
														onClick={ () =>
															go( {
																view: 'view',
																id: ad.id,
															} )
														}
													>
														{ __(
															'Performance',
															'yourwordpressad'
														) }
													</button>
													{ ad.status === 'active' ? (
														<button
															type="button"
															onClick={ () =>
																actions.setStatus(
																	ad,
																	'paused'
																)
															}
														>
															{ __(
																'Pause',
																'yourwordpressad'
															) }
														</button>
													) : (
														ad.status !==
															'archived' && (
															<button
																type="button"
																onClick={ () =>
																	actions.setStatus(
																		ad,
																		'active'
																	)
																}
															>
																{ __(
																	'Activate',
																	'yourwordpressad'
																) }
															</button>
														)
													) }
													<button
														type="button"
														onClick={ () =>
															actions.duplicate(
																ad
															)
														}
													>
														{ __(
															'Duplicate',
															'yourwordpressad'
														) }
													</button>
													{ ad.status !==
													'archived' ? (
														<button
															type="button"
															onClick={ () =>
																actions.setStatus(
																	ad,
																	'archived'
																)
															}
														>
															{ __(
																'Archive',
																'yourwordpressad'
															) }
														</button>
													) : (
														<button
															type="button"
															onClick={ () =>
																actions.setStatus(
																	ad,
																	'paused'
																)
															}
														>
															{ __(
																'Restore',
																'yourwordpressad'
															) }
														</button>
													) }
													<button
														type="button"
														className="is-destructive"
														onClick={ () =>
															actions.remove( ad )
														}
													>
														{ __(
															'Delete',
															'yourwordpressad'
														) }
													</button>
												</span>
											) }
										</div>
									),
								},
								{
									key: 'status',
									label: __( 'Status', 'yourwordpressad' ),
									sort: 'status',
									render: ( ad ) => (
										<Badge status={ ad.status } />
									),
								},
								{
									key: 'schedule',
									label: __( 'Schedule', 'yourwordpressad' ),
									sort: 'end_at',
									render: ( ad ) =>
										ad.start_at || ad.end_at ? (
											`${
												ad.start_at
													? date( ad.start_at )
													: '…'
											} – ${
												ad.end_at
													? date( ad.end_at )
													: '…'
											}`
										) : (
											<span className="ywa-muted">
												{ __(
													'Always',
													'yourwordpressad'
												) }
											</span>
										),
								},
								{
									key: 'priority',
									label: __(
										'Priority / weight',
										'yourwordpressad'
									),
									sort: 'priority',
									render: ( ad ) =>
										`${ ad.priority } / ${ ad.weight }`,
								},
								{
									key: 'total_impressions',
									label: __(
										'Impressions',
										'yourwordpressad'
									),
									sort: 'total_impressions',
									align: 'right',
									render: ( ad ) =>
										num( ad.total_impressions ),
								},
								{
									key: 'total_clicks',
									label: __( 'Clicks', 'yourwordpressad' ),
									sort: 'total_clicks',
									align: 'right',
									render: ( ad ) => num( ad.total_clicks ),
								},
								{
									key: 'ctr',
									label: __( 'CTR', 'yourwordpressad' ),
									align: 'right',
									render: ( ad ) => pct( ad.ctr ),
								},
							] }
						/>
						<Pagination
							page={ page }
							totalPages={ list.data?.totalPages || 1 }
							total={ list.data?.total || 0 }
							onChange={ ( p ) => go( { ...route, paged: p } ) }
						/>
					</div>
				) }
			</Card>
			{ actions.dialog }
		</>
	);
}

/* ------------------------------------------------------------------ */
/* Editor                                                              */
/* ------------------------------------------------------------------ */

const EMPTY_AD = {
	title: '',
	type: 'image',
	status: 'draft',
	campaign_id: 0,
	advertiser_id: 0,
	description: '',
	destination_url: '',
	open_new_tab: true,
	headline: '',
	body: '',
	cta_text: '',
	display_url: '',
	html: '',
	image_id: 0,
	image_url: '',
	image_tablet_url: '',
	image_mobile_url: '',
	alt_text: '',
	width: 0,
	height: 0,
	priority: 5,
	weight: 10,
	start_at: null,
	end_at: null,
	daily_impression_limit: 0,
	total_impression_limit: 0,
	frequency_cap: 0,
	notes: '',
	placement_ids: [],
	targeting: {
		devices: [],
		visitor: 'all',
		include: {
			home: false,
			post_ids: [],
			post_types: [],
			categories: [],
			tags: [],
		},
		exclude: {
			home: false,
			post_ids: [],
			post_types: [],
			categories: [],
			tags: [],
		},
		days: [],
		hours: { from: null, to: null },
		countries: { mode: 'off', codes: [] },
	},
};

const SIZES = [
	{ value: '', label: __( 'Custom size', 'yourwordpressad' ) },
	{ value: '728x90', label: __( 'Leaderboard 728×90', 'yourwordpressad' ) },
	{ value: '970x250', label: __( 'Billboard 970×250', 'yourwordpressad' ) },
	{
		value: '300x250',
		label: __( 'Medium rectangle 300×250', 'yourwordpressad' ),
	},
	{
		value: '336x280',
		label: __( 'Large rectangle 336×280', 'yourwordpressad' ),
	},
	{ value: '300x600', label: __( 'Half page 300×600', 'yourwordpressad' ) },
	{
		value: '160x600',
		label: __( 'Wide skyscraper 160×600', 'yourwordpressad' ),
	},
	{
		value: '320x100',
		label: __( 'Large mobile banner 320×100', 'yourwordpressad' ),
	},
	{ value: '320x50', label: __( 'Mobile banner 320×50', 'yourwordpressad' ) },
];

const DAYS = [
	__( 'Sun', 'yourwordpressad' ),
	__( 'Mon', 'yourwordpressad' ),
	__( 'Tue', 'yourwordpressad' ),
	__( 'Wed', 'yourwordpressad' ),
	__( 'Thu', 'yourwordpressad' ),
	__( 'Fri', 'yourwordpressad' ),
	__( 'Sat', 'yourwordpressad' ),
];

function Preview( { ad } ) {
	const [ html, setHtml ] = useState( '' );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ error, setError ] = useState( null );
	const timer = useRef();
	const key = JSON.stringify( [
		ad.type,
		ad.title,
		ad.destination_url,
		ad.headline,
		ad.body,
		ad.cta_text,
		ad.display_url,
		ad.html,
		ad.image_url,
		ad.image_tablet_url,
		ad.image_mobile_url,
		ad.alt_text,
		ad.width,
		ad.height,
		ad.open_new_tab,
	] );
	useEffect( () => {
		clearTimeout( timer.current );
		timer.current = setTimeout( () => {
			api.post( '/ads/preview', ad )
				.then( ( r ) => {
					setHtml( r.html );
					setError( null );
				} )
				.catch( ( e ) => setError( api.errorMessage( e ) ) );
		}, 400 );
		return () => clearTimeout( timer.current );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key ] );
	const widths = { desktop: '100%', tablet: '768px', mobile: '375px' };
	return (
		<Card
			title={ __( 'Live preview', 'yourwordpressad' ) }
			className="ywa-preview-card"
		>
			<div
				className="ywa-segmented"
				role="group"
				aria-label={ __( 'Preview device', 'yourwordpressad' ) }
			>
				{ [ 'desktop', 'tablet', 'mobile' ].map( ( d ) => (
					<button
						key={ d }
						type="button"
						className={ device === d ? 'is-active' : '' }
						onClick={ () => setDevice( d ) }
					>
						{
							{
								desktop: __( 'Desktop', 'yourwordpressad' ),
								tablet: __( 'Tablet', 'yourwordpressad' ),
								mobile: __( 'Mobile', 'yourwordpressad' ),
							}[ d ]
						}
					</button>
				) ) }
			</div>
			<div className="ywa-preview">
				<div
					className="ywa-preview__frame"
					style={ { maxWidth: widths[ device ] } }
				>
					{ error ? (
						<p className="ywa-muted">{ error }</p>
					) : (
						<div
							className="ywa-slot ywa-align-center"
							dangerouslySetInnerHTML={ { __html: html } }
						/>
					) }
				</div>
			</div>
			<p className="ywa-muted">
				{ __(
					'Clicks in the preview are not tracked. Device-specific images switch at your configured breakpoints on the live site.',
					'yourwordpressad'
				) }
			</p>
		</Card>
	);
}

function AdEditor( { id } ) {
	const [ , go ] = useRoute();
	const notify = useToast();
	const [ ad, setAd ] = useState( id ? null : EMPTY_AD );
	const [ errors, setErrors ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ loadError, setLoadError ] = useState( null );
	const meta = useAsync( () => api.get( '/meta' ), [] );
	const campaigns = useAsync(
		() =>
			api.get( '/campaigns', {
				per_page: 200,
				orderby: 'name',
				order: 'asc',
			} ),
		[]
	);
	const advertisers = useAsync(
		() =>
			api.get( '/advertisers', {
				per_page: 200,
				orderby: 'name',
				order: 'asc',
			} ),
		[]
	);
	const placements = useAsync(
		() => api.get( '/placements', { per_page: 200 } ),
		[]
	);

	useEffect( () => {
		if ( id ) {
			api.get( `/ads/${ id }` )
				.then( ( data ) =>
					setAd( {
						...EMPTY_AD,
						...data,
						targeting: { ...EMPTY_AD.targeting, ...data.targeting },
					} )
				)
				.catch( setLoadError );
		}
	}, [ id ] );

	if ( loadError ) {
		return <ErrorNotice error={ loadError } />;
	}
	if ( ! ad ) {
		return <Loading />;
	}

	const set = ( patch ) => setAd( ( a ) => ( { ...a, ...patch } ) );
	const setT = ( patch ) =>
		setAd( ( a ) => ( { ...a, targeting: { ...a.targeting, ...patch } } ) );
	const setGroup = ( group, patch ) =>
		setAd( ( a ) => ( {
			...a,
			targeting: {
				...a.targeting,
				[ group ]: { ...a.targeting[ group ], ...patch },
			},
		} ) );
	const toggle = ( list, value ) =>
		list.includes( value )
			? list.filter( ( v ) => v !== value )
			: [ ...list, value ];
	const err = ( k ) => errors[ k ];

	const save = ( statusOverride ) => {
		setSaving( true );
		setErrors( {} );
		const payload = {
			...ad,
			...( statusOverride ? { status: statusOverride } : {} ),
		};
		[
			'id',
			'created_at',
			'updated_at',
			'total_impressions',
			'total_clicks',
			'ctr',
			'created_by',
			'is_demo',
			'meta',
		].forEach( ( k ) => delete payload[ k ] );
		const req = id
			? api.put( `/ads/${ id }`, payload )
			: api.post( '/ads', payload );
		req.then( ( saved ) => {
			notify(
				id
					? __( 'Advertisement saved.', 'yourwordpressad' )
					: __( 'Advertisement created.', 'yourwordpressad' )
			);
			if ( ! id ) {
				go( { view: 'edit', id: saved.id }, { replace: true } );
			} else {
				setAd( {
					...EMPTY_AD,
					...saved,
					targeting: { ...EMPTY_AD.targeting, ...saved.targeting },
				} );
			}
		} )
			.catch( ( e ) => {
				setErrors( api.fieldErrors( e ) );
				notify( api.errorMessage( e ), 'error' );
			} )
			.finally( () => setSaving( false ) );
	};

	const sizeValue =
		ad.width && ad.height ? `${ ad.width }x${ ad.height }` : '';
	const isImage = ad.type === 'image' || ad.type === 'responsive';
	const postTypes = meta.data?.post_types || [];
	const contentRules = ( group, title ) => (
		<fieldset className="ywa-fieldset">
			<legend>{ title }</legend>
			<ToggleControl
				label={ __( 'Home page', 'yourwordpressad' ) }
				checked={ !! ad.targeting[ group ].home }
				onChange={ ( home ) => setGroup( group, { home } ) }
				__nextHasNoMarginBottom
			/>
			<Field label={ __( 'Post types', 'yourwordpressad' ) }>
				<div className="ywa-checks">
					{ postTypes.map( ( pt ) => (
						<CheckboxControl
							key={ pt.id }
							label={ pt.name }
							checked={ ad.targeting[ group ].post_types.includes(
								pt.id
							) }
							onChange={ () =>
								setGroup( group, {
									post_types: toggle(
										ad.targeting[ group ].post_types,
										pt.id
									),
								} )
							}
							__nextHasNoMarginBottom
						/>
					) ) }
				</div>
			</Field>
			<TermPicker
				taxonomy="categories"
				label={ __( 'Categories', 'yourwordpressad' ) }
				value={ ad.targeting[ group ].categories }
				onChange={ ( categories ) => setGroup( group, { categories } ) }
			/>
			<TermPicker
				taxonomy="tags"
				label={ __( 'Tags', 'yourwordpressad' ) }
				value={ ad.targeting[ group ].tags }
				onChange={ ( tags ) => setGroup( group, { tags } ) }
			/>
			<PostPicker
				label={ __( 'Specific posts and pages', 'yourwordpressad' ) }
				value={ ad.targeting[ group ].post_ids }
				onChange={ ( post_ids ) => setGroup( group, { post_ids } ) }
			/>
		</fieldset>
	);

	return (
		<>
			<PageHeader
				back={ {
					label: __( 'All advertisements', 'yourwordpressad' ),
					onClick: () => go( {} ),
				} }
				title={
					id
						? sprintf(
								/* translators: %s: title */ __(
									'Edit: %s',
									'yourwordpressad'
								),
								ad.title ||
									__( '(untitled)', 'yourwordpressad' )
						  )
						: __( 'Create advertisement', 'yourwordpressad' )
				}
				actions={
					<>
						{ id > 0 && (
							<Button
								variant="tertiary"
								onClick={ () => go( { view: 'view', id } ) }
							>
								{ __( 'View performance', 'yourwordpressad' ) }
							</Button>
						) }
						<Button
							variant="secondary"
							isBusy={ saving }
							disabled={ saving || ! canManage() }
							onClick={ () => save() }
						>
							{ ad.status === 'active'
								? __( 'Save', 'yourwordpressad' )
								: __( 'Save draft', 'yourwordpressad' ) }
						</Button>
						{ ad.status !== 'active' && (
							<Button
								variant="primary"
								isBusy={ saving }
								disabled={ saving || ! canManage() }
								onClick={ () => save( 'active' ) }
							>
								{ __( 'Save & activate', 'yourwordpressad' ) }
							</Button>
						) }
					</>
				}
			/>
			{ Object.keys( errors ).length > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'Please fix the highlighted fields.',
						'yourwordpressad'
					) }
				</Notice>
			) }
			<div className="ywa-editor">
				<div className="ywa-editor__main">
					<Card title={ __( '1. Basics', 'yourwordpressad' ) }>
						<Field error={ err( 'title' ) }>
							<TextControl
								label={ __( 'Title', 'yourwordpressad' ) }
								help={ __(
									'Internal name, also used as image alt text if none is set.',
									'yourwordpressad'
								) }
								value={ ad.title }
								onChange={ ( title ) => set( { title } ) }
								__nextHasNoMarginBottom
							/>
						</Field>
						<Field
							label={ __( 'Type', 'yourwordpressad' ) }
							error={ err( 'type' ) }
						>
							<div className="ywa-typecards">
								{ ( meta.data?.types || [] ).map( ( t ) => (
									<button
										key={ t.id }
										type="button"
										className={
											ad.type === t.id ? 'is-active' : ''
										}
										onClick={ () => set( { type: t.id } ) }
										aria-pressed={ ad.type === t.id }
									>
										<span aria-hidden="true">
											{ {
												image: '🖼️',
												text: '🔤',
												html: '</>',
												responsive: '📱',
											}[ t.id ] || '◻️' }
										</span>
										{ t.name }
									</button>
								) ) }
							</div>
						</Field>
						<div className="ywa-cols">
							<SelectControl
								label={ __( 'Status', 'yourwordpressad' ) }
								value={ ad.status }
								options={ (
									meta.data?.ad_statuses || [
										'draft',
										'active',
										'paused',
										'archived',
									]
								).map( ( s ) => ( {
									value: s,
									label: STATUS_LABELS[ s ],
								} ) ) }
								onChange={ ( status ) => set( { status } ) }
								__nextHasNoMarginBottom
							/>
							<SelectControl
								label={ __( 'Advertiser', 'yourwordpressad' ) }
								value={ ad.advertiser_id }
								options={ [
									{
										value: 0,
										label: __(
											'— None —',
											'yourwordpressad'
										),
									},
									...( advertisers.data || [] ).map(
										( a ) => ( {
											value: a.id,
											label: a.name,
										} )
									),
								] }
								onChange={ ( v ) =>
									set( { advertiser_id: parseInt( v, 10 ) } )
								}
								help={ err( 'advertiser_id' ) }
								__nextHasNoMarginBottom
							/>
							<SelectControl
								label={ __( 'Campaign', 'yourwordpressad' ) }
								value={ ad.campaign_id }
								options={ [
									{
										value: 0,
										label: __(
											'— None —',
											'yourwordpressad'
										),
									},
									...( campaigns.data || [] ).map(
										( c ) => ( {
											value: c.id,
											label: c.name,
										} )
									),
								] }
								onChange={ ( v ) =>
									set( { campaign_id: parseInt( v, 10 ) } )
								}
								help={
									err( 'campaign_id' ) ||
									__(
										'Campaign schedules and limits also apply.',
										'yourwordpressad'
									)
								}
								__nextHasNoMarginBottom
							/>
						</div>
						<Field error={ err( 'destination_url' ) }>
							<TextControl
								type="url"
								label={ __(
									'Destination URL',
									'yourwordpressad'
								) }
								placeholder="https://"
								value={ ad.destination_url }
								onChange={ ( destination_url ) =>
									set( { destination_url } )
								}
								__nextHasNoMarginBottom
							/>
						</Field>
						<ToggleControl
							label={ __(
								'Open in a new tab',
								'yourwordpressad'
							) }
							checked={ !! ad.open_new_tab }
							onChange={ ( open_new_tab ) =>
								set( { open_new_tab } )
							}
							__nextHasNoMarginBottom
						/>
						<TextareaControl
							label={ __(
								'Description (internal)',
								'yourwordpressad'
							) }
							value={ ad.description }
							onChange={ ( description ) =>
								set( { description } )
							}
							rows={ 2 }
							__nextHasNoMarginBottom
						/>
					</Card>

					<Card title={ __( '2. Creative', 'yourwordpressad' ) }>
						{ isImage && (
							<>
								<Field
									label={
										ad.type === 'responsive'
											? __(
													'Desktop image',
													'yourwordpressad'
											  )
											: __( 'Image', 'yourwordpressad' )
									}
									error={ err( 'image_url' ) }
								>
									<MediaButton
										value={ ad.image_url }
										onSelect={ ( m ) =>
											set( {
												image_id: m.id,
												image_url: m.url,
												...( ad.type === 'image' &&
												m.width
													? {
															width: m.width,
															height: m.height,
													  }
													: {} ),
												...( m.alt && ! ad.alt_text
													? { alt_text: m.alt }
													: {} ),
											} )
										}
									/>
									<TextControl
										label={ __(
											'or image URL',
											'yourwordpressad'
										) }
										value={ ad.image_url }
										onChange={ ( image_url ) =>
											set( { image_url } )
										}
										__nextHasNoMarginBottom
									/>
								</Field>
								{ ad.type === 'responsive' && (
									<div className="ywa-cols">
										<Field
											label={ __(
												'Tablet image (optional)',
												'yourwordpressad'
											) }
											error={ err( 'image_tablet_url' ) }
										>
											<MediaButton
												value={ ad.image_tablet_url }
												onSelect={ ( m ) =>
													set( {
														image_tablet_url: m.url,
													} )
												}
											/>
										</Field>
										<Field
											label={ __(
												'Mobile image (optional)',
												'yourwordpressad'
											) }
											error={ err( 'image_mobile_url' ) }
										>
											<MediaButton
												value={ ad.image_mobile_url }
												onSelect={ ( m ) =>
													set( {
														image_mobile_url: m.url,
													} )
												}
											/>
										</Field>
									</div>
								) }
								<TextControl
									label={ __(
										'Alternative text',
										'yourwordpressad'
									) }
									help={ __(
										'Describes the image for screen readers.',
										'yourwordpressad'
									) }
									value={ ad.alt_text }
									onChange={ ( alt_text ) =>
										set( { alt_text } )
									}
									__nextHasNoMarginBottom
								/>
							</>
						) }
						{ ad.type === 'text' && (
							<>
								<Field error={ err( 'headline' ) }>
									<TextControl
										label={ __(
											'Headline',
											'yourwordpressad'
										) }
										value={ ad.headline }
										onChange={ ( headline ) =>
											set( { headline } )
										}
										__nextHasNoMarginBottom
									/>
								</Field>
								<TextareaControl
									label={ __(
										'Body text',
										'yourwordpressad'
									) }
									value={ ad.body }
									onChange={ ( body ) => set( { body } ) }
									rows={ 3 }
									__nextHasNoMarginBottom
								/>
								<div className="ywa-cols">
									<TextControl
										label={ __(
											'Display URL',
											'yourwordpressad'
										) }
										help={ __(
											'Defaults to the destination domain.',
											'yourwordpressad'
										) }
										value={ ad.display_url }
										onChange={ ( display_url ) =>
											set( { display_url } )
										}
										__nextHasNoMarginBottom
									/>
									<TextControl
										label={ __(
											'Call to action',
											'yourwordpressad'
										) }
										placeholder={ __(
											'Learn more',
											'yourwordpressad'
										) }
										value={ ad.cta_text }
										onChange={ ( cta_text ) =>
											set( { cta_text } )
										}
										__nextHasNoMarginBottom
									/>
								</div>
							</>
						) }
						{ ad.type === 'html' && (
							<Field
								error={ err( 'html' ) }
								help={ __(
									'Use {{click_url}} in links to route clicks through tracking. Other links inside the ad are tracked automatically.',
									'yourwordpressad'
								) }
							>
								{ ! meta.data?.unfiltered_html && (
									<Notice
										status="warning"
										isDismissible={ false }
									>
										{ __(
											'Your account cannot save unfiltered HTML, so scripts and unsafe markup will be removed.',
											'yourwordpressad'
										) }
									</Notice>
								) }
								<TextareaControl
									className="ywa-code"
									label={ __(
										'HTML code',
										'yourwordpressad'
									) }
									value={ ad.html }
									onChange={ ( html ) => set( { html } ) }
									rows={ 8 }
									__nextHasNoMarginBottom
								/>
							</Field>
						) }
						{ ad.type !== 'responsive' && (
							<div className="ywa-cols">
								<SelectControl
									label={ __(
										'Size preset',
										'yourwordpressad'
									) }
									value={
										SIZES.some(
											( s ) => s.value === sizeValue
										)
											? sizeValue
											: ''
									}
									options={ SIZES }
									onChange={ ( v ) => {
										if ( v ) {
											const [ width, height ] = v
												.split( 'x' )
												.map( Number );
											set( { width, height } );
										}
									} }
									__nextHasNoMarginBottom
								/>
								<TextControl
									type="number"
									min={ 0 }
									label={ __(
										'Width (px)',
										'yourwordpressad'
									) }
									value={ ad.width || '' }
									onChange={ ( v ) =>
										set( { width: parseInt( v || 0, 10 ) } )
									}
									__nextHasNoMarginBottom
								/>
								<TextControl
									type="number"
									min={ 0 }
									label={ __(
										'Height (px)',
										'yourwordpressad'
									) }
									value={ ad.height || '' }
									onChange={ ( v ) =>
										set( {
											height: parseInt( v || 0, 10 ),
										} )
									}
									__nextHasNoMarginBottom
								/>
							</div>
						) }
					</Card>

					<Card
						title={ __(
							'3. Delivery & schedule',
							'yourwordpressad'
						) }
					>
						<div className="ywa-cols">
							<RangeControl
								label={ __( 'Priority', 'yourwordpressad' ) }
								help={ __(
									'10 = most important. Used by the "Highest priority" and "Performance" strategies.',
									'yourwordpressad'
								) }
								min={ 1 }
								max={ 10 }
								value={ ad.priority }
								onChange={ ( priority ) => set( { priority } ) }
								__nextHasNoMarginBottom
							/>
							<RangeControl
								label={ __( 'Weight', 'yourwordpressad' ) }
								help={ __(
									'Relative share in weighted rotation. Weight 20 is shown twice as often as 10.',
									'yourwordpressad'
								) }
								min={ 1 }
								max={ 100 }
								value={ ad.weight }
								onChange={ ( weight ) => set( { weight } ) }
								__nextHasNoMarginBottom
							/>
						</div>
						<div className="ywa-cols">
							<Field error={ err( 'start_at' ) }>
								<TextControl
									type="datetime-local"
									label={ __( 'Start', 'yourwordpressad' ) }
									help={ __(
										'Leave empty to start immediately.',
										'yourwordpressad'
									) }
									value={ toInput( ad.start_at ) }
									onChange={ ( v ) =>
										set( { start_at: fromInput( v ) } )
									}
									__nextHasNoMarginBottom
								/>
							</Field>
							<Field error={ err( 'end_at' ) }>
								<TextControl
									type="datetime-local"
									label={ __( 'End', 'yourwordpressad' ) }
									help={ __(
										'Leave empty to run until paused.',
										'yourwordpressad'
									) }
									value={ toInput( ad.end_at ) }
									onChange={ ( v ) =>
										set( { end_at: fromInput( v ) } )
									}
									__nextHasNoMarginBottom
								/>
							</Field>
						</div>
						<div className="ywa-cols">
							<Field error={ err( 'daily_impression_limit' ) }>
								<TextControl
									type="number"
									min={ 0 }
									label={ __(
										'Daily impression limit',
										'yourwordpressad'
									) }
									help={ __(
										'0 = unlimited',
										'yourwordpressad'
									) }
									value={ ad.daily_impression_limit }
									onChange={ ( v ) =>
										set( {
											daily_impression_limit: parseInt(
												v || 0,
												10
											),
										} )
									}
									__nextHasNoMarginBottom
								/>
							</Field>
							<TextControl
								type="number"
								min={ 0 }
								label={ __(
									'Total impression limit',
									'yourwordpressad'
								) }
								help={ __(
									'0 = unlimited',
									'yourwordpressad'
								) }
								value={ ad.total_impression_limit }
								onChange={ ( v ) =>
									set( {
										total_impression_limit: parseInt(
											v || 0,
											10
										),
									} )
								}
								__nextHasNoMarginBottom
							/>
							<TextControl
								type="number"
								min={ 0 }
								label={ __(
									'Frequency cap (per visitor per day)',
									'yourwordpressad'
								) }
								help={ __( '0 = no cap', 'yourwordpressad' ) }
								value={ ad.frequency_cap }
								onChange={ ( v ) =>
									set( {
										frequency_cap: parseInt( v || 0, 10 ),
									} )
								}
								__nextHasNoMarginBottom
							/>
						</div>
					</Card>

					<Card title={ __( '4. Targeting', 'yourwordpressad' ) }>
						<p className="ywa-muted">
							{ __(
								'All rules must match. Leave a rule empty to target everyone. Inside "Show only on", matching any one item is enough.',
								'yourwordpressad'
							) }
						</p>
						<div className="ywa-cols">
							<Field
								label={ __( 'Devices', 'yourwordpressad' ) }
								help={ __(
									'None selected = all devices.',
									'yourwordpressad'
								) }
							>
								<div className="ywa-checks">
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
												checked={ ad.targeting.devices.includes(
													d
												) }
												onChange={ () =>
													setT( {
														devices: toggle(
															ad.targeting
																.devices,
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
							<SelectControl
								label={ __( 'Visitors', 'yourwordpressad' ) }
								value={ ad.targeting.visitor }
								options={ [
									{
										value: 'all',
										label: __(
											'Everyone',
											'yourwordpressad'
										),
									},
									{
										value: 'logged_out',
										label: __(
											'Logged-out visitors only',
											'yourwordpressad'
										),
									},
									{
										value: 'logged_in',
										label: __(
											'Logged-in users only',
											'yourwordpressad'
										),
									},
								] }
								onChange={ ( visitor ) => setT( { visitor } ) }
								__nextHasNoMarginBottom
							/>
						</div>
						<div className="ywa-cols">
							{ contentRules(
								'include',
								__( 'Show only on', 'yourwordpressad' )
							) }
							{ contentRules(
								'exclude',
								__( 'Never show on', 'yourwordpressad' )
							) }
						</div>
						<div className="ywa-cols">
							<Field
								label={ __(
									'Days of the week',
									'yourwordpressad'
								) }
								help={ __(
									'None selected = every day.',
									'yourwordpressad'
								) }
							>
								<div className="ywa-checks ywa-checks--inline">
									{ DAYS.map( ( label, i ) => (
										<CheckboxControl
											key={ i }
											label={ label }
											checked={ ad.targeting.days.includes(
												i
											) }
											onChange={ () =>
												setT( {
													days: toggle(
														ad.targeting.days,
														i
													).sort(),
												} )
											}
											__nextHasNoMarginBottom
										/>
									) ) }
								</div>
							</Field>
							<Field
								label={ __(
									'Hours of the day (site time)',
									'yourwordpressad'
								) }
								help={ __(
									'For example 22 → 6 for night-time only.',
									'yourwordpressad'
								) }
							>
								<div className="ywa-inline">
									<SelectControl
										label={ __(
											'From',
											'yourwordpressad'
										) }
										value={ ad.targeting.hours.from ?? '' }
										options={ [
											{
												value: '',
												label: __(
													'Any',
													'yourwordpressad'
												),
											},
											...Array.from(
												{ length: 24 },
												( _, h ) => ( {
													value: h,
													label: `${ h }:00`,
												} )
											),
										] }
										onChange={ ( v ) =>
											setT( {
												hours: {
													...ad.targeting.hours,
													from:
														v === ''
															? null
															: parseInt( v, 10 ),
													to:
														v === ''
															? null
															: ad.targeting.hours
																	.to ?? 23,
												},
											} )
										}
										__nextHasNoMarginBottom
									/>
									<SelectControl
										label={ __( 'To', 'yourwordpressad' ) }
										value={ ad.targeting.hours.to ?? '' }
										options={ [
											{
												value: '',
												label: __(
													'Any',
													'yourwordpressad'
												),
											},
											...Array.from(
												{ length: 24 },
												( _, h ) => ( {
													value: h,
													label: `${ h }:59`,
												} )
											),
										] }
										onChange={ ( v ) =>
											setT( {
												hours: {
													...ad.targeting.hours,
													to:
														v === ''
															? null
															: parseInt( v, 10 ),
													from:
														v === ''
															? null
															: ad.targeting.hours
																	.from ?? 0,
												},
											} )
										}
										__nextHasNoMarginBottom
									/>
								</div>
							</Field>
						</div>
						<Field
							label={ __( 'Countries', 'yourwordpressad' ) }
							help={ __(
								'Requires "Geographic targeting" in Settings and a host or CDN that sends a country header (e.g. Cloudflare). No IP lookups are performed.',
								'yourwordpressad'
							) }
						>
							<div className="ywa-inline">
								<SelectControl
									label={ __( 'Mode', 'yourwordpressad' ) }
									hideLabelFromVision
									value={ ad.targeting.countries.mode }
									options={ [
										{
											value: 'off',
											label: __(
												'All countries',
												'yourwordpressad'
											),
										},
										{
											value: 'include',
											label: __(
												'Only these countries',
												'yourwordpressad'
											),
										},
										{
											value: 'exclude',
											label: __(
												'All except these',
												'yourwordpressad'
											),
										},
									] }
									onChange={ ( mode ) =>
										setT( {
											countries: {
												...ad.targeting.countries,
												mode,
											},
										} )
									}
									__nextHasNoMarginBottom
								/>
								{ ad.targeting.countries.mode !== 'off' && (
									<TextControl
										label={ __(
											'Country codes',
											'yourwordpressad'
										) }
										hideLabelFromVision
										placeholder="US, CA, GB"
										value={ ad.targeting.countries.codes.join(
											', '
										) }
										onChange={ ( v ) =>
											setT( {
												countries: {
													...ad.targeting.countries,
													codes: v
														.toUpperCase()
														.split( /[\s,]+/ )
														.filter( Boolean ),
												},
											} )
										}
										__nextHasNoMarginBottom
									/>
								) }
							</div>
						</Field>
					</Card>

					<Card title={ __( '5. Placements', 'yourwordpressad' ) }>
						{ ( placements.data || [] ).length === 0 ? (
							<p className="ywa-muted">
								{ __(
									'No placements yet.',
									'yourwordpressad'
								) }{ ' ' }
								<a
									href={ pageUrl( 'placements', {
										view: 'new',
									} ) }
								>
									{ __(
										'Create a placement',
										'yourwordpressad'
									) }
								</a>
							</p>
						) : (
							<div className="ywa-checks">
								{ placements.data.map( ( p ) => (
									<CheckboxControl
										key={ p.id }
										label={ `${
											p.name
										} (${ p.location.replace(
											'_',
											' '
										) })` }
										checked={ (
											ad.placement_ids || []
										).includes( p.id ) }
										onChange={ () =>
											set( {
												placement_ids: toggle(
													ad.placement_ids || [],
													p.id
												),
											} )
										}
										__nextHasNoMarginBottom
									/>
								) ) }
							</div>
						) }
						{ id > 0 && (
							<div className="ywa-embed">
								<CopyField
									label={ __(
										'Embed this ad directly with a shortcode',
										'yourwordpressad'
									) }
									value={ `[yourwordpressad ad="${ id }"]` }
								/>
								<CopyField
									label={ __(
										'or in a theme template',
										'yourwordpressad'
									) }
									value={ `<?php ywa_ad( ${ id } ); ?>` }
								/>
							</div>
						) }
						<TextareaControl
							label={ __(
								'Notes (internal)',
								'yourwordpressad'
							) }
							value={ ad.notes }
							onChange={ ( notes ) => set( { notes } ) }
							rows={ 2 }
							__nextHasNoMarginBottom
						/>
					</Card>
				</div>
				<aside className="ywa-editor__side">
					<Preview ad={ ad } />
				</aside>
			</div>
		</>
	);
}

/* ------------------------------------------------------------------ */
/* Detail                                                              */
/* ------------------------------------------------------------------ */

function AdDetail( { id } ) {
	const [ , go ] = useRoute();
	const {
		data: ad,
		error,
		loading,
		reload,
	} = useAsync( () => api.get( `/ads/${ id }` ), [ id ] );
	const actions = useAdActions( reload );
	const preview = useAsync(
		() => ( ad ? api.post( '/ads/preview', ad ) : Promise.resolve( null ) ),
		[ ad?.id, ad?.updated_at ]
	);

	if ( error ) {
		return <ErrorNotice error={ error } onRetry={ reload } />;
	}
	if ( ! ad && loading ) {
		return <Loading />;
	}

	return (
		<>
			<PageHeader
				back={ {
					label: __( 'All advertisements', 'yourwordpressad' ),
					onClick: () => go( {} ),
				} }
				title={ ad.title }
				subtitle={
					<>
						<Badge status={ ad.status } /> · { ad.type } ·{ ' ' }
						{ sprintf(
							/* translators: 1: priority, 2: weight */ __(
								'priority %1$d, weight %2$d',
								'yourwordpressad'
							),
							ad.priority,
							ad.weight
						) }{ ' ' }
						·{ ' ' }
						{ ad.start_at || ad.end_at
							? `${ ad.start_at ? date( ad.start_at ) : '…' } – ${
									ad.end_at ? date( ad.end_at ) : '…'
							  }`
							: __( 'always on', 'yourwordpressad' ) }{ ' ' }
						·{ ' ' }
						{ sprintf(
							/* translators: 1: impressions, 2: clicks */ __(
								'lifetime %1$s impressions, %2$s clicks',
								'yourwordpressad'
							),
							num( ad.total_impressions ),
							num( ad.total_clicks )
						) }
					</>
				}
				actions={
					canManage() && (
						<>
							{ ad.status === 'active' ? (
								<Button
									variant="secondary"
									onClick={ () =>
										actions.setStatus( ad, 'paused' )
									}
								>
									{ __( 'Pause', 'yourwordpressad' ) }
								</Button>
							) : (
								<Button
									variant="secondary"
									onClick={ () =>
										actions.setStatus( ad, 'active' )
									}
								>
									{ __( 'Activate', 'yourwordpressad' ) }
								</Button>
							) }
							<Button
								variant="secondary"
								onClick={ () => actions.duplicate( ad ) }
							>
								{ __( 'Duplicate', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="secondary"
								isDestructive
								onClick={ () =>
									actions.remove( ad, () => go( {} ) )
								}
							>
								{ __( 'Delete', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="primary"
								onClick={ () => go( { view: 'edit', id } ) }
							>
								{ __( 'Edit', 'yourwordpressad' ) }
							</Button>
						</>
					)
				}
			/>
			<Performance
				scope="ad"
				id={ id }
				extra={
					preview.data?.html ? (
						<Card title={ __( 'Creative', 'yourwordpressad' ) }>
							<div
								className="ywa-slot ywa-align-center"
								dangerouslySetInnerHTML={ {
									__html: preview.data.html,
								} }
							/>
						</Card>
					) : null
				}
			/>
			{ actions.dialog }
		</>
	);
}
