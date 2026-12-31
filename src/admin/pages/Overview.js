import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import * as api from '../lib/api';
import { num, pct, ctr, DEVICE_LABELS } from '../lib/format';
import { pageUrl } from '../lib/router';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	StatCard,
	EmptyState,
	Table,
	Badge,
	useAsync,
} from '../components/ui';
import { PerformanceChart, ShareBars } from '../components/charts';
import { Recommendation } from './Optimization';

export default function Overview() {
	const { data, error, loading, reload } = useAsync(
		() => api.get( '/dashboard' ),
		[]
	);
	const canManage = window.ywaAdmin?.canManage;

	if ( loading && ! data ) {
		return <Loading />;
	}
	if ( error ) {
		return <ErrorNotice error={ error } onRetry={ reload } />;
	}

	const totalAds = Object.values( data.counts.ads ).reduce(
		( a, b ) => a + b,
		0
	);
	const change = ( cur, prev ) =>
		prev > 0 ? ( ( cur - prev ) / prev ) * 100 : null;

	return (
		<>
			<PageHeader
				title={ __( 'Overview', 'yourwordpressad' ) }
				subtitle={ __(
					'Performance of your advertising over the last 30 days.',
					'yourwordpressad'
				) }
				actions={
					canManage && (
						<>
							<Button
								variant="secondary"
								href={ pageUrl( 'placements', {
									view: 'new',
								} ) }
							>
								{ __( 'New placement', 'yourwordpressad' ) }
							</Button>
							<Button
								variant="primary"
								href={ pageUrl( 'ads', { view: 'new' } ) }
							>
								{ __(
									'Create advertisement',
									'yourwordpressad'
								) }
							</Button>
						</>
					)
				}
			/>

			{ totalAds === 0 && (
				<Card>
					<EmptyState
						icon="🚀"
						title={ __(
							'Welcome to YourWordpressAd',
							'yourwordpressad'
						) }
						action={
							canManage && (
								<div className="ywa-steps">
									<Button
										variant="primary"
										href={ pageUrl( 'ads', {
											view: 'new',
										} ) }
									>
										{ __(
											'1. Create your first advertisement',
											'yourwordpressad'
										) }
									</Button>
									<Button
										variant="secondary"
										href={ pageUrl( 'placements', {
											view: 'new',
										} ) }
									>
										{ __(
											'2. Choose where it appears',
											'yourwordpressad'
										) }
									</Button>
									<Button
										variant="tertiary"
										href={ pageUrl( 'docs' ) }
									>
										{ __(
											'Read the quick start guide',
											'yourwordpressad'
										) }
									</Button>
								</div>
							)
						}
					>
						{ __(
							'Create an advertisement, add it to a placement such as "After content", and YourWordpressAd will start delivering and measuring it.',
							'yourwordpressad'
						) }
					</EmptyState>
				</Card>
			) }

			<div className="ywa-stats">
				<StatCard
					label={ __( 'Impressions (30 days)', 'yourwordpressad' ) }
					value={ num( data.last30.impressions ) }
					delta={ change(
						data.last30.impressions,
						data.prev30.impressions
					) }
					hint={ sprintf(
						/* translators: %s: number */ __(
							'Today: %s',
							'yourwordpressad'
						),
						num( data.today.impressions )
					) }
				/>
				<StatCard
					label={ __( 'Clicks (30 days)', 'yourwordpressad' ) }
					value={ num( data.last30.clicks ) }
					delta={ change( data.last30.clicks, data.prev30.clicks ) }
					hint={ sprintf(
						/* translators: %s: number */ __(
							'Today: %s',
							'yourwordpressad'
						),
						num( data.today.clicks )
					) }
				/>
				<StatCard
					accent
					label={ __( 'CTR (30 days)', 'yourwordpressad' ) }
					value={ pct( data.last30.ctr ) }
					delta={
						data.prev30.impressions
							? data.last30.ctr - data.prev30.ctr
							: null
					}
					deltaUnit={ __( 'pts', 'yourwordpressad' ) }
					deltaDigits={ 2 }
					hint={ sprintf(
						/* translators: %s: percent */ __(
							'Today: %s',
							'yourwordpressad'
						),
						pct( data.today.ctr )
					) }
				/>
				<StatCard
					label={ __( 'Active advertisements', 'yourwordpressad' ) }
					value={ num( data.counts.ads.active || 0 ) }
					hint={ sprintf(
						/* translators: 1: total ads, 2: placements */ __(
							'%1$s total · %2$s placements',
							'yourwordpressad'
						),
						num( totalAds ),
						num( data.counts.placements )
					) }
				/>
			</div>

			<div className="ywa-grid ywa-grid--2-1">
				<Card
					title={ __( 'Impressions and clicks', 'yourwordpressad' ) }
					actions={
						<a href={ pageUrl( 'analytics' ) }>
							{ __( 'Open analytics →', 'yourwordpressad' ) }
						</a>
					}
				>
					<PerformanceChart data={ data.series } />
					{ data.pending > 0 && (
						<p className="ywa-muted">
							{ sprintf(
								/* translators: %d: events */ __(
									'%d recent events are still being processed.',
									'yourwordpressad'
								),
								data.pending
							) }
						</p>
					) }
				</Card>
				<Card title={ __( 'Devices', 'yourwordpressad' ) }>
					<ShareBars
						rows={ data.devices }
						labelKey="device"
						labels={ DEVICE_LABELS }
					/>
				</Card>
			</div>

			<div className="ywa-grid ywa-grid--2">
				<Card
					title={ __( 'Top advertisements', 'yourwordpressad' ) }
					flush
				>
					<Table
						rowKey="ad_id"
						rows={ data.top_ads }
						empty={
							<p className="ywa-muted ywa-pad">
								{ __(
									'No impressions recorded in the last 30 days.',
									'yourwordpressad'
								) }
							</p>
						}
						columns={ [
							{
								key: 'title',
								label: __( 'Advertisement', 'yourwordpressad' ),
								render: ( r ) => (
									<a
										href={ pageUrl( 'ads', {
											view: 'view',
											id: r.ad_id,
										} ) }
									>
										{ r.title }
									</a>
								),
							},
							{
								key: 'status',
								label: __( 'Status', 'yourwordpressad' ),
								render: ( r ) => <Badge status={ r.status } />,
							},
							{
								key: 'impressions',
								label: __( 'Impr.', 'yourwordpressad' ),
								align: 'right',
								render: ( r ) => num( r.impressions ),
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
								render: ( r ) =>
									pct( ctr( r.clicks, r.impressions ) ),
							},
						] }
					/>
				</Card>
				<Card
					title={ __( 'Recommendations', 'yourwordpressad' ) }
					actions={
						<a href={ pageUrl( 'optimization' ) }>
							{ __( 'All recommendations →', 'yourwordpressad' ) }
						</a>
					}
				>
					{ data.recommendations.length ? (
						data.recommendations.map( ( r ) => (
							<Recommendation key={ r.id } rec={ r } compact />
						) )
					) : (
						<p className="ywa-muted">
							{ __(
								'Nothing to act on right now. Recommendations appear once ads have collected enough impressions.',
								'yourwordpressad'
							) }
						</p>
					) }
				</Card>
			</div>
		</>
	);
}
