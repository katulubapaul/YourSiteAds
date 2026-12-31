import { __ } from '@wordpress/i18n';
import { SelectControl, Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import * as api from '../lib/api';
import { num, pct, date, dateTime } from '../lib/format';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	DateRange,
	useDateRange,
	useAsync,
	KpiRow,
	Table,
	Badge,
	EmptyState,
} from '../components/ui';
import { DownloadButtons, ShareLinks } from '../components/reporting';
import { PerformanceChart } from '../components/charts';

export default function Reports() {
	const [ scope, setScope ] = useState( 'ad' );
	const [ id, setId ] = useState( '' );
	const [ range, setRange ] = useDateRange( '30' );
	const ads = useAsync(
		() =>
			api.get( '/ads', {
				per_page: 500,
				status: 'draft,active,paused,archived',
				orderby: 'title',
				order: 'asc',
			} ),
		[]
	);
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
	const links = useAsync( () => api.get( '/share-links' ), [] );
	const report = useAsync(
		() =>
			id
				? api.get( `/reports/${ scope }/${ id }`, {
						from: range.from,
						to: range.to,
				  } )
				: Promise.resolve( null ),
		[ scope, id, range.from, range.to ]
	);

	const sources = {
		ad: ads.data,
		campaign: campaigns.data,
		advertiser: advertisers.data,
	};
	const options = ( sources[ scope ] || [] ).map( ( x ) => ( {
		value: String( x.id ),
		label: x.title || x.name,
	} ) );
	const nameOf = ( l ) => {
		const list = sources[ l.scope ] || [];
		const item = list.find( ( x ) => x.id === l.scope_id );
		return item ? item.title || item.name : `#${ l.scope_id }`;
	};

	return (
		<>
			<PageHeader
				title={ __( 'Reports', 'yourwordpressad' ) }
				subtitle={ __(
					'Branded PDF, CSV and print-friendly reports for any advertisement, campaign or advertiser, with secure share links.',
					'yourwordpressad'
				) }
			/>
			<Card title={ __( 'Build a report', 'yourwordpressad' ) }>
				<div className="ywa-toolbar">
					<SelectControl
						label={ __( 'Report on', 'yourwordpressad' ) }
						value={ scope }
						options={ [
							{
								value: 'ad',
								label: __( 'Advertisement', 'yourwordpressad' ),
							},
							{
								value: 'campaign',
								label: __( 'Campaign', 'yourwordpressad' ),
							},
							{
								value: 'advertiser',
								label: __( 'Advertiser', 'yourwordpressad' ),
							},
						] }
						onChange={ ( s ) => {
							setScope( s );
							setId( '' );
						} }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Subject', 'yourwordpressad' ) }
						value={ id }
						options={ [
							{
								value: '',
								label: __( '— Choose —', 'yourwordpressad' ),
							},
							...options,
						] }
						onChange={ setId }
						__nextHasNoMarginBottom
					/>
					<div>
						<span className="ywa-field__label">
							{ __( 'Period', 'yourwordpressad' ) }
						</span>
						<DateRange value={ range } onChange={ setRange } />
					</div>
				</div>
			</Card>

			{ ! id && (
				<Card>
					<EmptyState
						icon="📄"
						title={ __(
							'Choose what to report on',
							'yourwordpressad'
						) }
					>
						{ __(
							'Reports include campaign details, totals with comparison to the previous period, daily performance, devices, placements and charts.',
							'yourwordpressad'
						) }
					</EmptyState>
				</Card>
			) }
			{ id && report.error && (
				<ErrorNotice error={ report.error } onRetry={ report.reload } />
			) }
			{ id && report.loading && ! report.data && <Loading /> }
			{ id && report.data && (
				<div className={ report.loading ? 'is-refreshing' : '' }>
					<Card
						title={ report.data.title }
						actions={
							<DownloadButtons
								downloads={ report.data.downloads }
							/>
						}
					>
						<p className="ywa-muted">
							{ date( report.data.period.from ) } –{ ' ' }
							{ date( report.data.period.to ) } ·{ ' ' }
							{ __( 'compared with', 'yourwordpressad' ) }{ ' ' }
							{ date( report.data.previous.from ) } –{ ' ' }
							{ date( report.data.previous.to ) }
						</p>
						<KpiRow
							totals={ report.data.totals }
							changes={ report.data.changes }
						/>
						<PerformanceChart data={ report.data.series } />
					</Card>
					<Card
						title={ __( 'Share this report', 'yourwordpressad' ) }
					>
						<ShareLinks
							scope={ scope }
							scopeId={ parseInt( id, 10 ) }
							range={ range }
						/>
					</Card>
				</div>
			) }

			<Card
				title={ __( 'All share links', 'yourwordpressad' ) }
				flush
				actions={
					<Button
						variant="tertiary"
						size="small"
						onClick={ links.reload }
					>
						{ __( 'Refresh', 'yourwordpressad' ) }
					</Button>
				}
			>
				{ links.loading && ! links.data ? (
					<Loading />
				) : (
					<Table
						rows={ links.data || [] }
						empty={
							<p className="ywa-muted ywa-pad">
								{ __(
									'No share links have been created.',
									'yourwordpressad'
								) }
							</p>
						}
						columns={ [
							{
								key: 'subject',
								label: __( 'Subject', 'yourwordpressad' ),
								render: ( l ) => (
									<span>
										{ nameOf( l ) }{ ' ' }
										<span className="ywa-muted">
											({ l.scope })
										</span>
									</span>
								),
							},
							{
								key: 'label',
								label: __( 'Label', 'yourwordpressad' ),
								render: ( l ) =>
									l.label || <code>{ l.token_hint }…</code>,
							},
							{
								key: 'state',
								label: __( 'Status', 'yourwordpressad' ),
								render: ( l ) => (
									<Badge
										status={
											l.state === 'active'
												? 'active'
												: 'archived'
										}
									>
										{ l.state }
									</Badge>
								),
							},
							{
								key: 'expires_at',
								label: __( 'Expires', 'yourwordpressad' ),
								render: ( l ) =>
									l.expires_at
										? dateTime( l.expires_at )
										: __( 'Never', 'yourwordpressad' ),
							},
							{
								key: 'views',
								label: __( 'Views', 'yourwordpressad' ),
								align: 'right',
								render: ( l ) => num( l.views ),
							},
							{
								key: 'last',
								label: __( 'Last viewed', 'yourwordpressad' ),
								render: ( l ) => dateTime( l.last_viewed_at ),
							},
						] }
					/>
				) }
			</Card>
			{ report.data && (
				<p className="ywa-muted">{ sprintf_ctr( report.data ) }</p>
			) }
		</>
	);
}

function sprintf_ctr( d ) {
	return `${ __(
		'CTR = clicks ÷ impressions × 100.',
		'yourwordpressad'
	) } ${ num( d.totals.clicks ) } ÷ ${ num(
		d.totals.impressions
	) } × 100 = ${ pct( d.totals.ctr ) }`;
}
