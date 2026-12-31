import { __, sprintf } from '@wordpress/i18n';
import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import * as api from '../lib/api';
import { dateTime } from '../lib/format';
import { pageUrl } from '../lib/router';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	Table,
	Badge,
	useAsync,
	useToast,
	EmptyState,
} from '../components/ui';

const ICONS = { success: '+', warning: '!', info: 'i' };

export function Recommendation( { rec, compact, onApply, busy } ) {
	const canApply =
		window.yourSiteAdsAdmin?.canManage && rec.action && onApply;
	const ev = rec.evidence || {};
	return (
		<div className={ 'ysa-rec is-' + rec.severity }>
			<span className="ysa-rec__icon" aria-hidden="true">
				{ ICONS[ rec.severity ] }
			</span>
			<div className="ysa-rec__body">
				<strong>{ rec.title }</strong>
				<p>{ rec.message }</p>
				{ ! compact && ev.z !== undefined && (
					<p className="ysa-muted ysa-small">
						{ sprintf(
							/* translators: 1: impressions, 2: clicks, 3: z-score, 4: days */
							__(
								'Evidence: %1$s impressions, %2$s clicks, z = %3$s over the last %4$d days.',
								'yoursiteads'
							),
							ev.impressions,
							ev.clicks,
							ev.z,
							ev.window_days
						) }
					</p>
				) }
			</div>
			<div className="ysa-rec__actions">
				{ canApply && ! compact && (
					<Button
						variant="primary"
						size="small"
						isBusy={ busy }
						disabled={ busy }
						onClick={ () => onApply( rec ) }
					>
						{ __( 'Apply', 'yoursiteads' ) }
					</Button>
				) }
				{ ev.ad_id && (
					<Button
						variant="tertiary"
						size="small"
						href={ pageUrl( 'ads', {
							view: 'view',
							id: ev.ad_id,
						} ) }
					>
						{ __( 'View ad', 'yoursiteads' ) }
					</Button>
				) }
				{ ! ev.ad_id && ev.placement_id && (
					<Button
						variant="tertiary"
						size="small"
						href={ pageUrl( 'placements', {
							view: 'edit',
							id: ev.placement_id,
						} ) }
					>
						{ __( 'View placement', 'yoursiteads' ) }
					</Button>
				) }
			</div>
		</div>
	);
}

export default function Optimization() {
	const notify = useToast();
	const { data, error, loading, reload } = useAsync(
		() => api.get( '/optimization' ),
		[]
	);
	const [ busy, setBusy ] = useState( null );
	const [ showInfo, setShowInfo ] = useState( false );

	const apply = ( rec ) => {
		setBusy( rec.id );
		api.post( '/optimization/apply', { id: rec.id } )
			.then( () => {
				notify(
					__(
						'Change applied. You can revert it from the history below.',
						'yoursiteads'
					)
				);
				reload();
			} )
			.catch( ( e ) => {
				notify( api.errorMessage( e ), 'error' );
				reload();
			} )
			.finally( () => setBusy( null ) );
	};
	const revert = ( entry ) =>
		api
			.post( `/optimization/revert/${ entry.id }` )
			.then( () => {
				notify( __( 'Change reverted.', 'yoursiteads' ) );
				reload();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );

	if ( error ) {
		return <ErrorNotice error={ error } onRetry={ reload } />;
	}
	if ( ! data && loading ) {
		return <Loading />;
	}
	const actionable = data.recommendations.filter(
		( r ) => r.severity !== 'info' || r.action
	);
	const info = data.recommendations.filter(
		( r ) => r.severity === 'info' && ! r.action
	);

	return (
		<>
			<PageHeader
				title={ __( 'Optimization', 'yoursiteads' ) }
				subtitle={ __(
					'Transparent, statistically tested suggestions. Nothing changes unless you apply it, or enable automatic optimization in Settings.',
					'yoursiteads'
				) }
				actions={
					<Button
						variant="secondary"
						onClick={ reload }
						isBusy={ loading }
					>
						{ __( 'Re-analyse', 'yoursiteads' ) }
					</Button>
				}
			/>
			<Notice status="info" isDismissible={ false }>
				{ __(
					"How it works: within each placement every ad's CTR is compared with the other ads using a two-proportion z-test over the last 30 days. Only differences with at least 95 percent confidence produce a weight recommendation. Weight changes apply to that placement only and can be reverted.",
					'yoursiteads'
				) }
			</Notice>
			<Card title={ __( 'Recommendations', 'yoursiteads' ) }>
				{ actionable.length ? (
					actionable.map( ( r ) => (
						<Recommendation
							key={ r.id }
							rec={ r }
							onApply={ apply }
							busy={ busy === r.id }
						/>
					) )
				) : (
					<EmptyState
						icon="✅"
						title={ __( 'No changes recommended', 'yoursiteads' ) }
					>
						{ __(
							'Your ads are performing within the expected range, or there is not yet enough data to tell them apart.',
							'yoursiteads'
						) }
					</EmptyState>
				) }
				{ info.length > 0 && (
					<>
						<Button
							variant="link"
							onClick={ () => setShowInfo( ! showInfo ) }
						>
							{ showInfo
								? __(
										'Hide informational notes',
										'yoursiteads'
								  )
								: sprintf(
										/* translators: %d: count */ __(
											'Show %d informational notes',
											'yoursiteads'
										),
										info.length
								  ) }
						</Button>
						{ showInfo &&
							info.map( ( r ) => (
								<Recommendation
									key={ r.id }
									rec={ r }
									compact
								/>
							) ) }
					</>
				) }
			</Card>
			<Card title={ __( 'History', 'yoursiteads' ) } flush>
				<Table
					rows={ data.log }
					empty={
						<p className="ysa-muted ysa-pad">
							{ __(
								'No optimization changes have been made yet.',
								'yoursiteads'
							) }
						</p>
					}
					columns={ [
						{
							key: 'created_at',
							label: __( 'When', 'yoursiteads' ),
							render: ( e ) => dateTime( e.created_at ),
						},
						{
							key: 'what',
							label: __( 'Change', 'yoursiteads' ),
							render: ( e ) => (
								<span>
									<strong>
										{ e.ad_title || e.placement_name }
									</strong>{ ' ' }
									{ e.placement_name && e.ad_title
										? `@ ${ e.placement_name }`
										: '' }
									<br />
									<span className="ysa-muted">
										{ e.field }: { e.old_value } →{ ' ' }
										{ e.new_value }
									</span>
								</span>
							),
						},
						{
							key: 'by',
							label: __( 'By', 'yoursiteads' ),
							render: ( e ) =>
								e.is_automatic ? (
									<Badge status="paused">
										{ __( 'Automatic', 'yoursiteads' ) }
									</Badge>
								) : (
									e.applied_by_name
								),
						},
						{
							key: 'state',
							label: __( 'State', 'yoursiteads' ),
							render: ( e ) =>
								e.reverted_at ? (
									<Badge status="archived">
										{ __( 'Reverted', 'yoursiteads' ) }
									</Badge>
								) : (
									<Badge status="active">
										{ __( 'Applied', 'yoursiteads' ) }
									</Badge>
								),
						},
						{
							key: 'actions',
							label: '',
							render: ( e ) =>
								! e.reverted_at &&
								window.yourSiteAdsAdmin?.canManage && (
									<Button
										variant="link"
										onClick={ () => revert( e ) }
									>
										{ __( 'Revert', 'yoursiteads' ) }
									</Button>
								),
						},
					] }
				/>
			</Card>
		</>
	);
}
