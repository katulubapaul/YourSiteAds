import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TextControl,
	TextareaControl,
	SelectControl,
	Modal,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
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
	useAsync,
	useToast,
	useConfirm,
	Field,
} from '../components/ui';
import Performance from '../components/performance';

const canManage = () => window.ywaAdmin?.canManage;

const OBJECTIVES = {
	balanced: __( 'Balanced', 'yourwordpressad' ),
	clicks: __( 'Maximize clicks', 'yourwordpressad' ),
	impressions: __( 'Maximize reach (impressions)', 'yourwordpressad' ),
};

export function CampaignForm( { campaign, advertisers, onClose, onSaved } ) {
	const notify = useToast();
	const [ c, setC ] = useState(
		campaign || {
			name: '',
			advertiser_id: 0,
			status: 'active',
			objective: 'balanced',
			start_at: null,
			end_at: null,
			daily_impression_limit: 0,
			total_impression_limit: 0,
			notes: '',
		}
	);
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( p ) => setC( ( x ) => ( { ...x, ...p } ) );

	const save = () => {
		setBusy( true );
		const payload = {
			name: c.name,
			advertiser_id: c.advertiser_id,
			status: c.status,
			objective: c.objective,
			start_at: c.start_at,
			end_at: c.end_at,
			daily_impression_limit: c.daily_impression_limit,
			total_impression_limit: c.total_impression_limit,
			notes: c.notes,
		};
		( c.id
			? api.put( `/campaigns/${ c.id }`, payload )
			: api.post( '/campaigns', payload )
		)
			.then( ( saved ) => {
				notify( __( 'Campaign saved.', 'yourwordpressad' ) );
				onSaved( saved );
			} )
			.catch( ( e ) => {
				setErrors( api.fieldErrors( e ) );
				notify( api.errorMessage( e ), 'error' );
			} )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={
				c.id
					? __( 'Edit campaign', 'yourwordpressad' )
					: __( 'New campaign', 'yourwordpressad' )
			}
			onRequestClose={ onClose }
			size="medium"
		>
			{ Object.keys( errors ).length > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ Object.values( errors ).join( ' ' ) }
				</Notice>
			) }
			<Field error={ errors.name }>
				<TextControl
					label={ __( 'Name', 'yourwordpressad' ) }
					value={ c.name }
					onChange={ ( name ) => set( { name } ) }
					__nextHasNoMarginBottom
				/>
			</Field>
			<div className="ywa-cols">
				<SelectControl
					label={ __( 'Advertiser', 'yourwordpressad' ) }
					value={ c.advertiser_id }
					options={ [
						{
							value: 0,
							label: __( '— None —', 'yourwordpressad' ),
						},
						...advertisers.map( ( a ) => ( {
							value: a.id,
							label: a.name,
						} ) ),
					] }
					onChange={ ( v ) =>
						set( { advertiser_id: parseInt( v, 10 ) } )
					}
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Status', 'yourwordpressad' ) }
					value={ c.status }
					options={ [ 'active', 'paused', 'archived' ].map(
						( s ) => ( { value: s, label: STATUS_LABELS[ s ] } )
					) }
					onChange={ ( status ) => set( { status } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Objective', 'yourwordpressad' ) }
					help={ __(
						'Used by the performance strategy: "reach" ignores CTR.',
						'yourwordpressad'
					) }
					value={ c.objective }
					options={ Object.keys( OBJECTIVES ).map( ( k ) => ( {
						value: k,
						label: OBJECTIVES[ k ],
					} ) ) }
					onChange={ ( objective ) => set( { objective } ) }
					__nextHasNoMarginBottom
				/>
			</div>
			<div className="ywa-cols">
				<TextControl
					type="datetime-local"
					label={ __( 'Start', 'yourwordpressad' ) }
					value={ toInput( c.start_at ) }
					onChange={ ( v ) => set( { start_at: fromInput( v ) } ) }
					__nextHasNoMarginBottom
				/>
				<Field error={ errors.end_at }>
					<TextControl
						type="datetime-local"
						label={ __( 'End', 'yourwordpressad' ) }
						value={ toInput( c.end_at ) }
						onChange={ ( v ) => set( { end_at: fromInput( v ) } ) }
						__nextHasNoMarginBottom
					/>
				</Field>
			</div>
			<div className="ywa-cols">
				<TextControl
					type="number"
					min={ 0 }
					label={ __(
						'Daily impression limit (all ads)',
						'yourwordpressad'
					) }
					help={ __( '0 = unlimited', 'yourwordpressad' ) }
					value={ c.daily_impression_limit }
					onChange={ ( v ) =>
						set( {
							daily_impression_limit: parseInt( v || 0, 10 ),
						} )
					}
					__nextHasNoMarginBottom
				/>
				<TextControl
					type="number"
					min={ 0 }
					label={ __(
						'Total impression limit (all ads)',
						'yourwordpressad'
					) }
					help={ __( '0 = unlimited', 'yourwordpressad' ) }
					value={ c.total_impression_limit }
					onChange={ ( v ) =>
						set( {
							total_impression_limit: parseInt( v || 0, 10 ),
						} )
					}
					__nextHasNoMarginBottom
				/>
			</div>
			<TextareaControl
				label={ __( 'Notes', 'yourwordpressad' ) }
				value={ c.notes }
				onChange={ ( notes ) => set( { notes } ) }
				rows={ 2 }
				__nextHasNoMarginBottom
			/>
			<div className="ywa-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'yourwordpressad' ) }
				</Button>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ save }
				>
					{ __( 'Save campaign', 'yourwordpressad' ) }
				</Button>
			</div>
		</Modal>
	);
}

export default function Campaigns() {
	const [ route, go ] = useRoute();
	const notify = useToast();
	const [ confirm, dialog ] = useConfirm();
	const [ editing, setEditing ] = useState( null );
	const list = useAsync(
		() =>
			api.get( '/campaigns', {
				per_page: 200,
				orderby: 'id',
				order: 'desc',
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
	const advName = ( id ) =>
		advertisers.data?.find( ( a ) => a.id === id )?.name;

	const remove = async ( c ) => {
		if (
			! ( await confirm( {
				title: __( 'Delete campaign?', 'yourwordpressad' ),
				message: __(
					'Its advertisements are kept and simply detached from the campaign.',
					'yourwordpressad'
				),
				confirmLabel: __( 'Delete', 'yourwordpressad' ),
				destructive: true,
			} ) )
		) {
			return;
		}
		api.del( `/campaigns/${ c.id }` )
			.then( () => {
				notify( __( 'Campaign deleted.', 'yourwordpressad' ) );
				list.reload();
				if ( route.id ) {
					go( {} );
				}
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
	};

	const form = editing && (
		<CampaignForm
			campaign={ editing.id ? editing : null }
			advertisers={ advertisers.data || [] }
			onClose={ () => setEditing( null ) }
			onSaved={ ( saved ) => {
				setEditing( null );
				list.reload();
				if ( ! editing.id ) {
					go( { view: 'view', id: saved.id } );
				}
			} }
		/>
	);

	if ( route.view === 'view' && route.id ) {
		const c = list.data?.find( ( x ) => x.id === parseInt( route.id, 10 ) );
		if ( ! c ) {
			return list.loading ? (
				<Loading />
			) : (
				<ErrorNotice
					error={ __( 'Campaign not found.', 'yourwordpressad' ) }
				/>
			);
		}
		return (
			<>
				<PageHeader
					back={ {
						label: __( 'All campaigns', 'yourwordpressad' ),
						onClick: () => go( {} ),
					} }
					title={ c.name }
					subtitle={
						<>
							<Badge status={ c.status } /> ·{ ' ' }
							{ OBJECTIVES[ c.objective ] } ·{ ' ' }
							{ c.start_at || c.end_at
								? `${
										c.start_at ? date( c.start_at ) : '…'
								  } – ${ c.end_at ? date( c.end_at ) : '…' }`
								: __( 'no end date', 'yourwordpressad' ) }
							{ advName( c.advertiser_id )
								? ` · ${ advName( c.advertiser_id ) }`
								: '' }{ ' ' }
							·{ ' ' }
							{ sprintf(
								/* translators: %d: ads */ __(
									'%d ads',
									'yourwordpressad'
								),
								c.ads
							) }
						</>
					}
					actions={
						canManage() && (
							<>
								<Button
									variant="secondary"
									isDestructive
									onClick={ () => remove( c ) }
								>
									{ __( 'Delete', 'yourwordpressad' ) }
								</Button>
								<Button
									variant="secondary"
									href={ pageUrl( 'ads', {
										campaign_id: c.id,
									} ) }
								>
									{ __( 'Manage ads', 'yourwordpressad' ) }
								</Button>
								<Button
									variant="primary"
									onClick={ () => setEditing( c ) }
								>
									{ __( 'Edit', 'yourwordpressad' ) }
								</Button>
							</>
						)
					}
				/>
				<Performance scope="campaign" id={ c.id } />
				{ form }
				{ dialog }
			</>
		);
	}

	return (
		<>
			<PageHeader
				title={ __( 'Campaigns', 'yourwordpressad' ) }
				subtitle={ __(
					'Group advertisements with shared schedules, limits and objectives.',
					'yourwordpressad'
				) }
				actions={
					canManage() && (
						<Button
							variant="primary"
							onClick={ () => setEditing( {} ) }
						>
							{ __( 'New campaign', 'yourwordpressad' ) }
						</Button>
					)
				}
			/>
			<Card flush>
				<ErrorNotice error={ list.error } onRetry={ list.reload } />
				{ list.loading && ! list.data ? (
					<Loading />
				) : (
					<Table
						rows={ list.data || [] }
						empty={
							<EmptyState
								icon="🗂️"
								title={ __(
									'No campaigns yet',
									'yourwordpressad'
								) }
								action={
									canManage() && (
										<Button
											variant="primary"
											onClick={ () => setEditing( {} ) }
										>
											{ __(
												'New campaign',
												'yourwordpressad'
											) }
										</Button>
									)
								}
							>
								{ __(
									'Campaigns are optional. Use them to schedule several ads together or cap their combined impressions.',
									'yourwordpressad'
								) }
							</EmptyState>
						}
						columns={ [
							{
								key: 'name',
								label: __( 'Campaign', 'yourwordpressad' ),
								render: ( c ) => (
									<div className="ywa-cell-title">
										<a
											href={ pageUrl( 'campaigns', {
												view: 'view',
												id: c.id,
											} ) }
											onClick={ ( e ) => {
												e.preventDefault();
												go( {
													view: 'view',
													id: c.id,
												} );
											} }
										>
											<strong>{ c.name }</strong>
										</a>
										<span className="ywa-muted">
											{ advName( c.advertiser_id ) ||
												__(
													'No advertiser',
													'yourwordpressad'
												) }
										</span>
										{ canManage() && (
											<span className="ywa-row-actions">
												<button
													type="button"
													onClick={ () =>
														setEditing( c )
													}
												>
													{ __(
														'Edit',
														'yourwordpressad'
													) }
												</button>
												<button
													type="button"
													className="is-destructive"
													onClick={ () =>
														remove( c )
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
								render: ( c ) => <Badge status={ c.status } />,
							},
							{
								key: 'schedule',
								label: __( 'Schedule', 'yourwordpressad' ),
								render: ( c ) =>
									c.start_at || c.end_at
										? `${
												c.start_at
													? date( c.start_at )
													: '…'
										  } – ${
												c.end_at
													? date( c.end_at )
													: '…'
										  }`
										: '—',
							},
							{
								key: 'ads',
								label: __( 'Ads', 'yourwordpressad' ),
								align: 'right',
								render: ( c ) =>
									`${ c.active_ads } / ${ c.ads }`,
							},
							{
								key: 'impressions',
								label: __( 'Impressions', 'yourwordpressad' ),
								align: 'right',
								render: ( c ) => num( c.impressions ),
							},
							{
								key: 'clicks',
								label: __( 'Clicks', 'yourwordpressad' ),
								align: 'right',
								render: ( c ) => num( c.clicks ),
							},
							{
								key: 'ctr',
								label: __( 'CTR', 'yourwordpressad' ),
								align: 'right',
								render: ( c ) => pct( c.ctr ),
							},
						] }
					/>
				) }
			</Card>
			{ form }
			{ dialog }
		</>
	);
}
