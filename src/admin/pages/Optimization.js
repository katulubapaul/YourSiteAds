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
	const canApply = window.ywaAdmin?.canManage && rec.action && onApply;
	const ev = rec.evidence || {};
	return (
		<div className={ 'ywa-rec is-' + rec.severity }>
			<span className="ywa-rec__icon" aria-hidden="true">
				{ ICONS[ rec.severity ] }
			</span>
			<div className="ywa-rec__body">
				<strong>{ rec.title }</strong>
				<p>{ rec.message }</p>
				{ ! compact && ev.z !== undefined && (
					<p className="ywa-muted ywa-small">
						{ sprintf(
							/* translators: 1: impressions, 2: clicks, 3: z-score, 4: days */
							__(
								'Evidence: %1$s impressions, %2$s clicks, z = %3$s over the last %4$d days.',
								'yourwordpressad'
							),
							ev.impressions,
							ev.clicks,
							ev.z,
							ev.window_days
						) }
					</p>
				) }
			</div>
			<div className="ywa-rec__actions">
				{ canApply && ! compact && (
					<Button
						variant="primary"
						size="small"
						isBusy={ busy }
						disabled={ busy }
						onClick={ () => onApply( rec ) }
					>
						{ __( 'Apply', 'yourwordpressad' ) }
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
						{ __( 'View ad', 'yourwordpressad' ) }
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
						{ __( 'View placement', 'yourwordpressad' ) }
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
						'yourwordpressad'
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
				notify( __( 'Change reverted.', 'yourwordpressad' ) );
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
				title={ __( 'Optimization', 'yourwordpressad' ) }
				subtitle={ __(
					'Transparent, statistically tested suggestions. Nothing changes unless you apply it, or enable automatic optimization in Settings.',
					'yourwordpressad'
				) }
				actions={
					<Button
						variant="secondary"
						onClick={ reload }
						isBusy={ loading }
					>
						{ __( 'Re-analyse', 'yourwordpressad' ) }
					</Button>
				}
			/>
			<Notice status="info" isDismissible={ false }>
				{ __(
					"How it works: within each placement every ad's CTR is compared with the other ads using a two-proportion z-test over the last 30 days. Only differences with at least 95 percent confidence produce a weight recommendation. Weight changes apply to that placement only and can be reverted.",
					'yourwordpressad'
				) }
			</Notice>
			<Card title={ __( 'Recommendations', 'yourwordpressad' ) }>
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
						title={ __(
							'No changes recommended',
							'yourwordpressad'
						) }
					>
						{ __(
							'Your ads are performing within the expected range, or there is not yet enough data to tell them apart.',
							'yourwordpressad'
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
										'yourwordpressad'
								  )
								: sprintf(
										/* translators: %d: count */ __(
											'Show %d informational notes',
											'yourwordpressad'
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
			<Card title={ __( 'History', 'yourwordpressad' ) } flush>
				<Table
					rows={ data.log }
					empty={
						<p className="ywa-muted ywa-pad">
							{ __(
								'No optimization changes have been made yet.',
								'yourwordpressad'
							) }
						</p>
					}
					columns={ [
						{
							key: 'created_at',
							label: __( 'When', 'yourwordpressad' ),
							render: ( e ) => dateTime( e.created_at ),
						},
						{
							key: 'what',
							label: __( 'Change', 'yourwordpressad' ),
							render: ( e ) => (
								<span>
									<strong>
										{ e.ad_title || e.placement_name }
									</strong>{ ' ' }
									{ e.placement_name && e.ad_title
										? `@ ${ e.placement_name }`
										: '' }
									<br />
									<span className="ywa-muted">
										{ e.field }: { e.old_value } →{ ' ' }
										{ e.new_value }
									</span>
								</span>
							),
						},
						{
							key: 'by',
							label: __( 'By', 'yourwordpressad' ),
							render: ( e ) =>
								e.is_automatic ? (
									<Badge status="paused">
										{ __( 'Automatic', 'yourwordpressad' ) }
									</Badge>
								) : (
									e.applied_by_name
								),
						},
						{
							key: 'state',
							label: __( 'State', 'yourwordpressad' ),
							render: ( e ) =>
								e.reverted_at ? (
									<Badge status="archived">
										{ __( 'Reverted', 'yourwordpressad' ) }
									</Badge>
								) : (
									<Badge status="active">
										{ __( 'Applied', 'yourwordpressad' ) }
									</Badge>
								),
						},
						{
							key: 'actions',
							label: '',
							render: ( e ) =>
								! e.reverted_at &&
								window.ywaAdmin?.canManage && (
									<Button
										variant="link"
										onClick={ () => revert( e ) }
									>
										{ __( 'Revert', 'yourwordpressad' ) }
									</Button>
								),
						},
					] }
				/>
			</Card>
		</>
	);
}
