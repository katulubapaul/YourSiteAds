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
import { num, pct, STATUS_LABELS } from '../lib/format';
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

const canManage = () => window.yourSiteAdsAdmin?.canManage;

function AdvertiserForm( { advertiser, onClose, onSaved } ) {
	const notify = useToast();
	const [ a, setA ] = useState(
		advertiser || {
			name: '',
			contact_name: '',
			email: '',
			phone: '',
			website: '',
			status: 'active',
			notes: '',
		}
	);
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( p ) => setA( ( x ) => ( { ...x, ...p } ) );
	const save = () => {
		setBusy( true );
		const payload = {
			name: a.name,
			contact_name: a.contact_name,
			email: a.email,
			phone: a.phone,
			website: a.website,
			status: a.status,
			notes: a.notes,
		};
		( a.id
			? api.put( `/advertisers/${ a.id }`, payload )
			: api.post( '/advertisers', payload )
		)
			.then( ( saved ) => {
				notify( __( 'Advertiser saved.', 'yoursiteads' ) );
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
				a.id
					? __( 'Edit advertiser', 'yoursiteads' )
					: __( 'New advertiser', 'yoursiteads' )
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
					label={ __( 'Company / name', 'yoursiteads' ) }
					value={ a.name }
					onChange={ ( name ) => set( { name } ) }
					__nextHasNoMarginBottom
				/>
			</Field>
			<div className="ysa-cols">
				<TextControl
					label={ __( 'Contact person', 'yoursiteads' ) }
					value={ a.contact_name }
					onChange={ ( contact_name ) => set( { contact_name } ) }
					__nextHasNoMarginBottom
				/>
				<Field error={ errors.email }>
					<TextControl
						type="email"
						label={ __( 'Email', 'yoursiteads' ) }
						value={ a.email }
						onChange={ ( email ) => set( { email } ) }
						__nextHasNoMarginBottom
					/>
				</Field>
				<TextControl
					label={ __( 'Phone', 'yoursiteads' ) }
					value={ a.phone }
					onChange={ ( phone ) => set( { phone } ) }
					__nextHasNoMarginBottom
				/>
			</div>
			<div className="ysa-cols">
				<Field error={ errors.website }>
					<TextControl
						type="url"
						label={ __( 'Website', 'yoursiteads' ) }
						value={ a.website }
						onChange={ ( website ) => set( { website } ) }
						__nextHasNoMarginBottom
					/>
				</Field>
				<SelectControl
					label={ __( 'Status', 'yoursiteads' ) }
					value={ a.status }
					options={ [ 'active', 'inactive' ].map( ( s ) => ( {
						value: s,
						label: STATUS_LABELS[ s ],
					} ) ) }
					onChange={ ( status ) => set( { status } ) }
					__nextHasNoMarginBottom
				/>
			</div>
			<TextareaControl
				label={ __( 'Notes', 'yoursiteads' ) }
				value={ a.notes }
				onChange={ ( notes ) => set( { notes } ) }
				rows={ 3 }
				__nextHasNoMarginBottom
			/>
			<p className="ysa-muted">
				{ __(
					'Contact details are stored only in your WordPress database and are never shown publicly.',
					'yoursiteads'
				) }
			</p>
			<div className="ysa-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'yoursiteads' ) }
				</Button>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ save }
				>
					{ __( 'Save advertiser', 'yoursiteads' ) }
				</Button>
			</div>
		</Modal>
	);
}

export default function Advertisers() {
	const [ route, go ] = useRoute();
	const notify = useToast();
	const [ confirm, dialog ] = useConfirm();
	const [ editing, setEditing ] = useState( null );
	const list = useAsync(
		() =>
			api.get( '/advertisers', {
				per_page: 200,
				orderby: 'name',
				order: 'asc',
			} ),
		[]
	);

	const remove = async ( a ) => {
		if (
			! ( await confirm( {
				title: __( 'Delete advertiser?', 'yoursiteads' ),
				message: __(
					'Campaigns and advertisements are kept and detached from this advertiser.',
					'yoursiteads'
				),
				confirmLabel: __( 'Delete', 'yoursiteads' ),
				destructive: true,
			} ) )
		) {
			return;
		}
		api.del( `/advertisers/${ a.id }` )
			.then( () => {
				notify( __( 'Advertiser deleted.', 'yoursiteads' ) );
				list.reload();
				go( {} );
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
	};

	const form = editing && (
		<AdvertiserForm
			advertiser={ editing.id ? editing : null }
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
		const a = list.data?.find( ( x ) => x.id === parseInt( route.id, 10 ) );
		if ( ! a ) {
			return list.loading ? (
				<Loading />
			) : (
				<ErrorNotice
					error={ __( 'Advertiser not found.', 'yoursiteads' ) }
				/>
			);
		}
		return (
			<>
				<PageHeader
					back={ {
						label: __( 'All advertisers', 'yoursiteads' ),
						onClick: () => go( {} ),
					} }
					title={ a.name }
					subtitle={
						<>
							<Badge status={ a.status } />{ ' ' }
							{ a.contact_name && `· ${ a.contact_name }` }{ ' ' }
							{ a.email && `· ${ a.email }` } ·{ ' ' }
							{ sprintf(
								/* translators: 1: campaigns, 2: ads */ __(
									'%1$d campaigns, %2$d ads',
									'yoursiteads'
								),
								a.campaigns,
								a.ads
							) }
						</>
					}
					actions={
						canManage() && (
							<>
								<Button
									variant="secondary"
									isDestructive
									onClick={ () => remove( a ) }
								>
									{ __( 'Delete', 'yoursiteads' ) }
								</Button>
								<Button
									variant="secondary"
									href={ pageUrl( 'ads', { view: 'new' } ) }
								>
									{ __( 'New ad', 'yoursiteads' ) }
								</Button>
								<Button
									variant="primary"
									onClick={ () => setEditing( a ) }
								>
									{ __( 'Edit', 'yoursiteads' ) }
								</Button>
							</>
						)
					}
				/>
				<Performance scope="advertiser" id={ a.id } />
				{ form }
				{ dialog }
			</>
		);
	}

	return (
		<>
			<PageHeader
				title={ __( 'Advertisers', 'yoursiteads' ) }
				subtitle={ __(
					'The businesses and people whose ads you run, with their campaigns and results.',
					'yoursiteads'
				) }
				actions={
					canManage() && (
						<Button
							variant="primary"
							onClick={ () => setEditing( {} ) }
						>
							{ __( 'New advertiser', 'yoursiteads' ) }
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
								icon="🤝"
								title={ __(
									'No advertisers yet',
									'yoursiteads'
								) }
								action={
									canManage() && (
										<Button
											variant="primary"
											onClick={ () => setEditing( {} ) }
										>
											{ __(
												'New advertiser',
												'yoursiteads'
											) }
										</Button>
									)
								}
							>
								{ __(
									'Register advertisers to organise campaigns and share performance reports with them.',
									'yoursiteads'
								) }
							</EmptyState>
						}
						columns={ [
							{
								key: 'name',
								label: __( 'Advertiser', 'yoursiteads' ),
								render: ( a ) => (
									<div className="ysa-cell-title">
										<a
											href={ pageUrl( 'advertisers', {
												view: 'view',
												id: a.id,
											} ) }
											onClick={ ( e ) => {
												e.preventDefault();
												go( {
													view: 'view',
													id: a.id,
												} );
											} }
										>
											<strong>{ a.name }</strong>
										</a>
										<span className="ysa-muted">
											{ [ a.contact_name, a.email ]
												.filter( Boolean )
												.join( ' · ' ) }
										</span>
										{ canManage() && (
											<span className="ysa-row-actions">
												<button
													type="button"
													onClick={ () =>
														setEditing( a )
													}
												>
													{ __(
														'Edit',
														'yoursiteads'
													) }
												</button>
												<button
													type="button"
													className="is-destructive"
													onClick={ () =>
														remove( a )
													}
												>
													{ __(
														'Delete',
														'yoursiteads'
													) }
												</button>
											</span>
										) }
									</div>
								),
							},
							{
								key: 'status',
								label: __( 'Status', 'yoursiteads' ),
								render: ( a ) => <Badge status={ a.status } />,
							},
							{
								key: 'campaigns',
								label: __( 'Campaigns', 'yoursiteads' ),
								align: 'right',
							},
							{
								key: 'ads',
								label: __( 'Ads', 'yoursiteads' ),
								align: 'right',
								render: ( a ) =>
									`${ a.active_ads } / ${ a.ads }`,
							},
							{
								key: 'impressions',
								label: __( 'Impressions', 'yoursiteads' ),
								align: 'right',
								render: ( a ) => num( a.impressions ),
							},
							{
								key: 'clicks',
								label: __( 'Clicks', 'yoursiteads' ),
								align: 'right',
								render: ( a ) => num( a.clicks ),
							},
							{
								key: 'ctr',
								label: __( 'CTR', 'yoursiteads' ),
								align: 'right',
								render: ( a ) => pct( a.ctr ),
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
