import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	SelectControl,
	CheckboxControl,
	TabPanel,
} from '@wordpress/components';
import { useState, useMemo } from '@wordpress/element';
import * as api from '../lib/api';
import { num, pct, date, DEVICE_LABELS } from '../lib/format';
import { pageUrl } from '../lib/router';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	Table,
	Badge,
	DateRange,
	useDateRange,
	useAsync,
	KpiRow,
} from '../components/ui';
import {
	PerformanceChart,
	CtrChart,
	ShareBars,
	TimeChart,
	COLORS,
} from '../components/charts';

const metricCols = [
	{
		key: 'impressions',
		label: __( 'Impressions', 'yourwordpressad' ),
		align: 'right',
		sort: 'impressions',
		render: ( r ) => num( r.impressions ),
	},
	{
		key: 'unique_impressions',
		label: __( 'Unique', 'yourwordpressad' ),
		align: 'right',
		sort: 'unique_impressions',
		render: ( r ) => num( r.unique_impressions ),
	},
	{
		key: 'clicks',
		label: __( 'Clicks', 'yourwordpressad' ),
		align: 'right',
		sort: 'clicks',
		render: ( r ) => num( r.clicks ),
	},
	{
		key: 'ctr',
		label: __( 'CTR', 'yourwordpressad' ),
		align: 'right',
		sort: 'ctr',
		render: ( r ) => pct( r.ctr ),
	},
];

function sortRows( rows, sort ) {
	const out = [ ...rows ];
	out.sort( ( a, b ) => {
		const x = a[ sort.orderby ];
		const y = b[ sort.orderby ];
		const cmp =
			typeof x === 'string'
				? x.localeCompare( y )
				: ( x || 0 ) - ( y || 0 );
		return sort.order === 'asc' ? cmp : -cmp;
	} );
	return out;
}

function downloadCsv( filename, rows, cols ) {
	const esc = ( v ) => {
		let s = String( v ?? '' );
		if ( /^[=+\-@]/.test( s ) && isNaN( Number( s ) ) ) {
			s = "'" + s;
		}
		return /[",\n]/.test( s ) ? '"' + s.replace( /"/g, '""' ) + '"' : s;
	};
	const csv = [
		cols.map( ( c ) => esc( c.label ) ).join( ',' ),
		...rows.map( ( r ) =>
			cols.map( ( c ) => esc( r[ c.key ] ) ).join( ',' )
		),
	].join( '\n' );
	const url = URL.createObjectURL(
		new Blob( [ '\ufeff' + csv ], { type: 'text/csv;charset=utf-8' } )
	);
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = filename;
	a.click();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}

function SortableTable( { rows, columns, rowKey, initial = 'impressions' } ) {
	const [ sort, setSort ] = useState( { orderby: initial, order: 'desc' } );
	return (
		<Table
			rowKey={ rowKey }
			rows={ sortRows( rows, sort ) }
			columns={ columns }
			sort={ sort }
			onSort={ setSort }
		/>
	);
}

function Compare( { range, ads } ) {
	const [ ids, setIds ] = useState( [] );
	const [ metric, setMetric ] = useState( 'ctr' );
	const data = useAsync(
		() =>
			ids.length
				? api.get( '/analytics/compare', {
						ids: ids.join( ',' ),
						from: range.from,
						to: range.to,
				  } )
				: Promise.resolve( null ),
		[ ids.join( ',' ), range.from, range.to ]
	);

	const merged = useMemo( () => {
		if ( ! data.data ) {
			return [];
		}
		const rows = {};
		data.data.ads.forEach( ( a ) =>
			a.series.forEach( ( p ) => {
				rows[ p.period ] = rows[ p.period ] || { period: p.period };
				rows[ p.period ][ 'a' + a.ad_id ] = p[ metric ];
			} )
		);
		return Object.values( rows );
	}, [ data.data, metric ] );

	return (
		<div className="ywa-pad">
			<p className="ywa-muted">
				{ __(
					'Select up to six advertisements to compare their daily performance.',
					'yourwordpressad'
				) }
			</p>
			<div className="ywa-checks ywa-checks--inline ywa-compare-picks">
				{ ads.map( ( a ) => (
					<CheckboxControl
						key={ a.ad_id }
						label={ a.title }
						checked={ ids.includes( a.ad_id ) }
						disabled={
							! ids.includes( a.ad_id ) && ids.length >= 6
						}
						onChange={ () =>
							setIds(
								ids.includes( a.ad_id )
									? ids.filter( ( x ) => x !== a.ad_id )
									: [ ...ids, a.ad_id ]
							)
						}
						__nextHasNoMarginBottom
					/>
				) ) }
			</div>
			<SelectControl
				label={ __( 'Metric', 'yourwordpressad' ) }
				value={ metric }
				options={ [
					{ value: 'ctr', label: __( 'CTR', 'yourwordpressad' ) },
					{
						value: 'impressions',
						label: __( 'Impressions', 'yourwordpressad' ),
					},
					{
						value: 'clicks',
						label: __( 'Clicks', 'yourwordpressad' ),
					},
				] }
				onChange={ setMetric }
				__nextHasNoMarginBottom
			/>
			{ data.loading && ids.length > 0 && <Loading /> }
			{ data.data && (
				<>
					<TimeChart
						data={ merged }
						series={ data.data.ads.map( ( a, i ) => ( {
							key: 'a' + a.ad_id,
							label: a.title,
							color: COLORS[ i % COLORS.length ],
							type: 'line',
							format: metric === 'ctr' ? 'pct' : undefined,
						} ) ) }
					/>
					<Table
						rowKey="ad_id"
						rows={ data.data.ads.map( ( a ) => ( {
							ad_id: a.ad_id,
							title: a.title,
							...a.totals,
						} ) ) }
						columns={ [
							{
								key: 'title',
								label: __( 'Advertisement', 'yourwordpressad' ),
							},
							...metricCols,
						] }
					/>
				</>
			) }
		</div>
	);
}

export default function Analytics() {
	const [ range, setRange ] = useDateRange( '30' );
	const [ filters, setFilters ] = useState( {
		interval: 'day',
		device: '',
		campaign_id: '',
		advertiser_id: '',
		placement_id: '',
	} );
	const campaigns = useAsync(
		() => api.get( '/campaigns', { per_page: 200 } ),
		[]
	);
	const advertisers = useAsync(
		() => api.get( '/advertisers', { per_page: 200 } ),
		[]
	);
	const placements = useAsync(
		() => api.get( '/placements', { per_page: 200 } ),
		[]
	);
	const res = useAsync(
		() =>
			api.get( '/analytics', {
				from: range.from,
				to: range.to,
				...filters,
			} ),
		[ range.from, range.to, JSON.stringify( filters ) ]
	);
	const d = res.data;
	const set = ( p ) => setFilters( ( f ) => ( { ...f, ...p } ) );
	const opts = ( list, all, key = 'name' ) => [
		{ value: '', label: all },
		...( list || [] ).map( ( x ) => ( {
			value: String( x.id ),
			label: x[ key ],
		} ) ),
	];

	const adCols = [
		{
			key: 'title',
			label: __( 'Advertisement', 'yourwordpressad' ),
			sort: 'title',
			render: ( r ) => (
				<a href={ pageUrl( 'ads', { view: 'view', id: r.ad_id } ) }>
					{ r.title }
				</a>
			),
		},
		{
			key: 'status',
			label: __( 'Status', 'yourwordpressad' ),
			render: ( r ) => <Badge status={ r.status } />,
		},
		...metricCols,
	];

	return (
		<>
			<PageHeader
				title={ __( 'Analytics', 'yourwordpressad' ) }
				subtitle={ __(
					'Impressions, clicks and click-through rate across ads, placements, campaigns and devices.',
					'yourwordpressad'
				) }
			/>
			<div className="ywa-toolbar ywa-filters">
				<DateRange value={ range } onChange={ setRange } />
				<SelectControl
					label={ __( 'Interval', 'yourwordpressad' ) }
					hideLabelFromVision
					value={ filters.interval }
					options={ [
						{
							value: 'day',
							label: __( 'Daily', 'yourwordpressad' ),
						},
						{
							value: 'week',
							label: __( 'Weekly', 'yourwordpressad' ),
						},
						{
							value: 'month',
							label: __( 'Monthly', 'yourwordpressad' ),
						},
					] }
					onChange={ ( interval ) => set( { interval } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Device', 'yourwordpressad' ) }
					hideLabelFromVision
					value={ filters.device }
					options={ [
						{
							value: '',
							label: __( 'All devices', 'yourwordpressad' ),
						},
						{ value: 'desktop', label: DEVICE_LABELS.desktop },
						{ value: 'tablet', label: DEVICE_LABELS.tablet },
						{ value: 'mobile', label: DEVICE_LABELS.mobile },
					] }
					onChange={ ( device ) => set( { device } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Placement', 'yourwordpressad' ) }
					hideLabelFromVision
					value={ filters.placement_id }
					options={ opts(
						placements.data,
						__( 'All placements', 'yourwordpressad' )
					) }
					onChange={ ( placement_id ) => set( { placement_id } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Campaign', 'yourwordpressad' ) }
					hideLabelFromVision
					value={ filters.campaign_id }
					options={ opts(
						campaigns.data,
						__( 'All campaigns', 'yourwordpressad' )
					) }
					onChange={ ( campaign_id ) => set( { campaign_id } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Advertiser', 'yourwordpressad' ) }
					hideLabelFromVision
					value={ filters.advertiser_id }
					options={ opts(
						advertisers.data,
						__( 'All advertisers', 'yourwordpressad' )
					) }
					onChange={ ( advertiser_id ) => set( { advertiser_id } ) }
					__nextHasNoMarginBottom
				/>
			</div>
			<ErrorNotice error={ res.error } onRetry={ res.reload } />
			{ ! d && res.loading && <Loading /> }
			{ d && (
				<div className={ res.loading ? 'is-refreshing' : '' }>
					<p className="ywa-muted">
						{ sprintf(
							/* translators: 1: from, 2: to, 3: prev from, 4: prev to */ __(
								'%1$s – %2$s, compared with %3$s – %4$s',
								'yourwordpressad'
							),
							date( d.range.from ),
							date( d.range.to ),
							date( d.previous.from ),
							date( d.previous.to )
						) }
						{ d.pending > 0 &&
							' · ' +
								sprintf(
									/* translators: %d: count */ __(
										'%d events waiting for processing',
										'yourwordpressad'
									),
									d.pending
								) }
					</p>
					<KpiRow totals={ d.totals } changes={ d.changes } />
					<div className="ywa-grid ywa-grid--2-1">
						<Card
							title={ __(
								'Impressions and clicks',
								'yourwordpressad'
							) }
						>
							<PerformanceChart data={ d.series } />
						</Card>
						<Card title={ __( 'Devices', 'yourwordpressad' ) }>
							<ShareBars
								rows={ d.devices }
								labelKey="device"
								labels={ DEVICE_LABELS }
							/>
							<h3 className="ywa-h3">
								{ __( 'Clicks by device', 'yourwordpressad' ) }
							</h3>
							<ShareBars
								rows={ d.devices }
								labelKey="device"
								valueKey="clicks"
								labels={ DEVICE_LABELS }
							/>
						</Card>
					</div>
					<Card title={ __( 'CTR trend', 'yourwordpressad' ) }>
						<CtrChart data={ d.series } />
					</Card>
					<div className="ywa-grid ywa-grid--2">
						<Card
							title={ __( 'Top performers', 'yourwordpressad' ) }
							flush
							actions={
								<span className="ywa-muted">
									{ sprintf(
										/* translators: %s: average CTR */
										__(
											'CTR at or above %s',
											'yourwordpressad'
										),
										pct( d.ranking.average_ctr )
									) }
								</span>
							}
						>
							<Table
								rowKey="ad_id"
								rows={ d.ranking.top }
								empty={
									<p className="ywa-muted ywa-pad">
										{ sprintf(
											/* translators: %d: impressions */ __(
												'Ads need at least %d impressions in this period to be ranked.',
												'yourwordpressad'
											),
											d.ranking.min_impressions
										) }
									</p>
								}
								columns={ [
									adCols[ 0 ],
									metricCols[ 0 ],
									metricCols[ 2 ],
									metricCols[ 3 ],
								] }
							/>
						</Card>
						<Card
							title={ __( 'Underperforming', 'yourwordpressad' ) }
							flush
							actions={
								<a href={ pageUrl( 'optimization' ) }>
									{ __(
										'Optimization →',
										'yourwordpressad'
									) }
								</a>
							}
						>
							<Table
								rowKey="ad_id"
								rows={ d.ranking.under }
								empty={
									<p className="ywa-muted ywa-pad">
										{ sprintf(
											/* translators: %s: average CTR */
											__(
												'No ad with enough impressions is below the average CTR of %s.',
												'yourwordpressad'
											),
											pct( d.ranking.average_ctr )
										) }
									</p>
								}
								columns={ [
									adCols[ 0 ],
									metricCols[ 0 ],
									metricCols[ 2 ],
									metricCols[ 3 ],
								] }
							/>
						</Card>
					</div>
					<Card flush>
						<TabPanel
							className="ywa-tabs"
							tabs={ [
								{
									name: 'ads',
									title: __(
										'Advertisements',
										'yourwordpressad'
									),
								},
								{
									name: 'placements',
									title: __(
										'Placements',
										'yourwordpressad'
									),
								},
								{
									name: 'campaigns',
									title: __( 'Campaigns', 'yourwordpressad' ),
								},
								{
									name: 'advertisers',
									title: __(
										'Advertisers',
										'yourwordpressad'
									),
								},
								{
									name: 'periods',
									title: __( 'By period', 'yourwordpressad' ),
								},
								{
									name: 'compare',
									title: __(
										'Compare ads',
										'yourwordpressad'
									),
								},
							] }
						>
							{ ( tab ) => {
								switch ( tab.name ) {
									case 'ads':
										return (
											<>
												<div className="ywa-pad ywa-row-between">
													<span className="ywa-muted">
														{ sprintf(
															/* translators: %d: count */ __(
																'%d advertisements with activity',
																'yourwordpressad'
															),
															d.ads.length
														) }
													</span>
													<Button
														variant="secondary"
														size="small"
														disabled={
															! d.ads.length
														}
														onClick={ () =>
															downloadCsv(
																`ywa-ads-${ d.range.from }-${ d.range.to }.csv`,
																d.ads,
																[
																	{
																		key: 'ad_id',
																		label: 'ID',
																	},
																	{
																		key: 'title',
																		label: 'Advertisement',
																	},
																	{
																		key: 'status',
																		label: 'Status',
																	},
																	{
																		key: 'impressions',
																		label: 'Impressions',
																	},
																	{
																		key: 'unique_impressions',
																		label: 'Unique impressions',
																	},
																	{
																		key: 'clicks',
																		label: 'Clicks',
																	},
																	{
																		key: 'ctr',
																		label: 'CTR %',
																	},
																]
															)
														}
													>
														{ __(
															'Export CSV',
															'yourwordpressad'
														) }
													</Button>
												</div>
												<SortableTable
													rowKey="ad_id"
													rows={ d.ads }
													columns={ adCols }
												/>
											</>
										);
									case 'placements':
										return (
											<SortableTable
												rowKey="placement_id"
												rows={ d.placements }
												columns={ [
													{
														key: 'name',
														label: __(
															'Placement',
															'yourwordpressad'
														),
														sort: 'name',
													},
													...metricCols,
												] }
											/>
										);
									case 'campaigns':
										return (
											<SortableTable
												rowKey="id"
												rows={ d.campaigns }
												columns={ [
													{
														key: 'name',
														label: __(
															'Campaign',
															'yourwordpressad'
														),
														sort: 'name',
														render: ( r ) =>
															r.id ? (
																<a
																	href={ pageUrl(
																		'campaigns',
																		{
																			view: 'view',
																			id: r.id,
																		}
																	) }
																>
																	{ r.name }
																</a>
															) : (
																r.name
															),
													},
													{
														key: 'ads',
														label: __(
															'Ads',
															'yourwordpressad'
														),
														align: 'right',
													},
													...metricCols,
												] }
											/>
										);
									case 'advertisers':
										return (
											<SortableTable
												rowKey="id"
												rows={ d.advertisers }
												columns={ [
													{
														key: 'name',
														label: __(
															'Advertiser',
															'yourwordpressad'
														),
														sort: 'name',
														render: ( r ) =>
															r.id ? (
																<a
																	href={ pageUrl(
																		'advertisers',
																		{
																			view: 'view',
																			id: r.id,
																		}
																	) }
																>
																	{ r.name }
																</a>
															) : (
																r.name
															),
													},
													{
														key: 'ads',
														label: __(
															'Ads',
															'yourwordpressad'
														),
														align: 'right',
													},
													...metricCols,
												] }
											/>
										);
									case 'periods':
										return (
											<Table
												rowKey="period"
												rows={ [
													...d.series,
												].reverse() }
												columns={ [
													{
														key: 'period',
														label: __(
															'Period',
															'yourwordpressad'
														),
														render: ( r ) =>
															filters.interval ===
															'week'
																? sprintf(
																		/* translators: %s: date */ __(
																			'Week of %s',
																			'yourwordpressad'
																		),
																		date(
																			r.period
																		)
																  )
																: filters.interval ===
																  'month'
																? r.period
																: date(
																		r.period
																  ),
													},
													...metricCols,
												] }
											/>
										);
									default:
										return (
											<Compare
												range={ range }
												ads={ d.ads }
											/>
										);
								}
							} }
						</TabPanel>
					</Card>
				</div>
			) }
		</>
	);
}
