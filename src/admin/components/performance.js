/**
 * Performance dashboard for a single ad, campaign or advertiser.
 */
import { __ } from '@wordpress/i18n';
import { TabPanel } from '@wordpress/components';
import * as api from '../lib/api';
import { num, pct, date, DEVICE_LABELS } from '../lib/format';
import { pageUrl } from '../lib/router';
import {
	Card,
	DateRange,
	useDateRange,
	useAsync,
	Loading,
	ErrorNotice,
	KpiRow,
	Table,
} from './ui';
import { PerformanceChart, CtrChart, ShareBars } from './charts';
import { DownloadButtons, ShareLinks } from './reporting';

const metricCols = [
	{
		key: 'impressions',
		label: __( 'Impressions', 'yourwordpressad' ),
		align: 'right',
		render: ( r ) => num( r.impressions ),
	},
	{
		key: 'unique_impressions',
		label: __( 'Unique', 'yourwordpressad' ),
		align: 'right',
		render: ( r ) => num( r.unique_impressions ),
	},
	{
		key: 'clicks',
		label: __( 'Clicks', 'yourwordpressad' ),
		align: 'right',
		render: ( r ) => num( r.clicks ),
	},
	{
		key: 'ctr',
		label: __( 'CTR', 'yourwordpressad' ),
		align: 'right',
		render: ( r ) => pct( r.ctr ),
	},
];

export default function Performance( { scope, id, extra } ) {
	const [ range, setRange ] = useDateRange( '30' );
	const report = useAsync(
		() =>
			api.get( `/reports/${ scope }/${ id }`, {
				from: range.from,
				to: range.to,
			} ),
		[ scope, id, range.from, range.to ]
	);
	const d = report.data;

	return (
		<>
			<div className="ywa-toolbar">
				<DateRange value={ range } onChange={ setRange } />
				{ d && (
					<span className="ywa-muted">
						{ __( 'Compared with', 'yourwordpressad' ) }{ ' ' }
						{ date( d.previous.from ) } – { date( d.previous.to ) }
					</span>
				) }
				<span className="ywa-spacer" />
				{ d && <DownloadButtons downloads={ d.downloads } /> }
			</div>
			{ report.error && (
				<ErrorNotice error={ report.error } onRetry={ report.reload } />
			) }
			{ ! d && report.loading && <Loading /> }
			{ d && (
				<div className={ report.loading ? 'is-refreshing' : '' }>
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
						</Card>
					</div>
					<Card
						title={ __(
							'Click-through rate trend',
							'yourwordpressad'
						) }
					>
						<CtrChart data={ d.series } />
					</Card>
					{ extra }
					<Card flush>
						<TabPanel
							className="ywa-tabs"
							tabs={ [
								...( d.ads && d.ads.length
									? [
											{
												name: 'ads',
												title: __(
													'Advertisements',
													'yourwordpressad'
												),
											},
									  ]
									: [] ),
								{
									name: 'placements',
									title: __(
										'Placements',
										'yourwordpressad'
									),
								},
								{
									name: 'daily',
									title: __(
										'Daily performance',
										'yourwordpressad'
									),
								},
								{
									name: 'share',
									title: __(
										'Share report',
										'yourwordpressad'
									),
								},
							] }
						>
							{ ( tab ) => {
								if ( tab.name === 'ads' ) {
									return (
										<Table
											rowKey="ad_id"
											rows={ d.ads }
											columns={ [
												{
													key: 'title',
													label: __(
														'Advertisement',
														'yourwordpressad'
													),
													render: ( r ) => (
														<a
															href={ pageUrl(
																'ads',
																{
																	view: 'view',
																	id: r.ad_id,
																}
															) }
														>
															{ r.title }
														</a>
													),
												},
												...metricCols,
											] }
										/>
									);
								}
								if ( tab.name === 'placements' ) {
									return (
										<Table
											rowKey="placement_id"
											rows={ d.placements }
											columns={ [
												{
													key: 'name',
													label: __(
														'Placement',
														'yourwordpressad'
													),
												},
												...metricCols,
											] }
										/>
									);
								}
								if ( tab.name === 'daily' ) {
									return (
										<Table
											rowKey="period"
											rows={ [ ...d.daily ].reverse() }
											columns={ [
												{
													key: 'period',
													label: __(
														'Date',
														'yourwordpressad'
													),
													render: ( r ) =>
														date( r.period ),
												},
												...metricCols,
											] }
										/>
									);
								}
								return (
									<div className="ywa-pad">
										<ShareLinks
											scope={ scope }
											scopeId={ id }
											range={ range }
										/>
									</div>
								);
							} }
						</TabPanel>
					</Card>
				</div>
			) }
		</>
	);
}
