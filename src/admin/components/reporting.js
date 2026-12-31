/**
 * Report downloads and secure share links.
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	SelectControl,
	TextControl,
	Modal,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import * as api from '../lib/api';
import { dateTime, date, num } from '../lib/format';
import {
	Table,
	Badge,
	useAsync,
	useToast,
	CopyField,
	useConfirm,
	Loading,
} from './ui';

export function DownloadButtons( { downloads } ) {
	if ( ! downloads ) {
		return null;
	}
	return (
		<div className="ywa-buttons">
			<Button
				variant="secondary"
				href={ downloads.html }
				target="_blank"
				rel="noopener"
			>
				{ __( 'View / print report', 'yourwordpressad' ) }
			</Button>
			<Button variant="secondary" href={ downloads.pdf }>
				{ __( 'Download PDF', 'yourwordpressad' ) }
			</Button>
			<Button variant="secondary" href={ downloads.csv }>
				{ __( 'Download CSV', 'yourwordpressad' ) }
			</Button>
		</div>
	);
}

function CreateLinkModal( { scope, scopeId, range, onClose, onCreated } ) {
	const [ expires, setExpires ] = useState( '30' );
	const [ period, setPeriod ] = useState( 'rolling' );
	const [ days, setDays ] = useState( '30' );
	const [ label, setLabel ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ created, setCreated ] = useState( null );
	const [ error, setError ] = useState( null );

	const submit = () => {
		setBusy( true );
		setError( null );
		const data = {
			scope,
			scope_id: scopeId,
			expires_days: parseInt( expires, 10 ),
			label,
		};
		if ( period === 'fixed' ) {
			data.date_from = range.from;
			data.date_to = range.to;
		} else {
			data.range_days = parseInt( days, 10 );
		}
		api.post( '/share-links', data )
			.then( ( link ) => {
				setCreated( link );
				onCreated();
			} )
			.catch( setError )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={ __( 'Create a shareable report link', 'yourwordpressad' ) }
			onRequestClose={ onClose }
		>
			{ created ? (
				<>
					<Notice status="success" isDismissible={ false }>
						{ __(
							'Copy this link now. For security only a fingerprint is stored, so the full link cannot be shown again.',
							'yourwordpressad'
						) }
					</Notice>
					<CopyField
						value={ created.url }
						label={ __( 'Share link', 'yourwordpressad' ) }
					/>
					<div className="ywa-modal-actions">
						<Button
							variant="secondary"
							href={ created.url }
							target="_blank"
							rel="noopener"
						>
							{ __( 'Open', 'yourwordpressad' ) }
						</Button>
						<Button variant="primary" onClick={ onClose }>
							{ __( 'Done', 'yourwordpressad' ) }
						</Button>
					</div>
				</>
			) : (
				<>
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ api.errorMessage( error ) }
						</Notice>
					) }
					<TextControl
						label={ __( 'Label (optional)', 'yourwordpressad' ) }
						help={ __(
							'For your reference, e.g. the advertiser contact.',
							'yourwordpressad'
						) }
						value={ label }
						onChange={ setLabel }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Link expires', 'yourwordpressad' ) }
						value={ expires }
						options={ [
							{
								value: '1',
								label: __( 'After 1 day', 'yourwordpressad' ),
							},
							{
								value: '7',
								label: __( 'After 7 days', 'yourwordpressad' ),
							},
							{
								value: '30',
								label: __( 'After 30 days', 'yourwordpressad' ),
							},
							{
								value: '90',
								label: __( 'After 90 days', 'yourwordpressad' ),
							},
							{
								value: '365',
								label: __( 'After 1 year', 'yourwordpressad' ),
							},
							{
								value: '0',
								label: __(
									'Never (until revoked)',
									'yourwordpressad'
								),
							},
						] }
						onChange={ setExpires }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Reporting period', 'yourwordpressad' ) }
						value={ period }
						options={ [
							{
								value: 'rolling',
								label: __(
									'Rolling: always the most recent days',
									'yourwordpressad'
								),
							},
							{
								value: 'fixed',
								label: sprintf(
									/* translators: 1: from, 2: to */ __(
										'Fixed: %1$s – %2$s',
										'yourwordpressad'
									),
									date( range.from ),
									date( range.to )
								),
							},
						] }
						onChange={ setPeriod }
						__nextHasNoMarginBottom
					/>
					{ period === 'rolling' && (
						<SelectControl
							label={ __( 'Number of days', 'yourwordpressad' ) }
							value={ days }
							options={ [
								'7',
								'14',
								'30',
								'60',
								'90',
								'180',
								'365',
							].map( ( d ) => ( { value: d, label: d } ) ) }
							onChange={ setDays }
							__nextHasNoMarginBottom
						/>
					) }
					<div className="ywa-modal-actions">
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Cancel', 'yourwordpressad' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ submit }
						>
							{ __( 'Create link', 'yourwordpressad' ) }
						</Button>
					</div>
				</>
			) }
		</Modal>
	);
}

export function ShareLinks( { scope, scopeId, range } ) {
	const notify = useToast();
	const [ confirm, dialog ] = useConfirm();
	const [ open, setOpen ] = useState( false );
	const links = useAsync(
		() => api.get( '/share-links', { scope, scope_id: scopeId } ),
		[ scope, scopeId ]
	);

	const revoke = async ( link ) => {
		if (
			! ( await confirm( {
				title: __( 'Revoke link?', 'yourwordpressad' ),
				message: __(
					'Anyone using this link will lose access immediately.',
					'yourwordpressad'
				),
				confirmLabel: __( 'Revoke', 'yourwordpressad' ),
				destructive: true,
			} ) )
		) {
			return;
		}
		api.post( `/share-links/${ link.id }/revoke` )
			.then( () => {
				notify( __( 'Link revoked.', 'yourwordpressad' ) );
				links.reload();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );
	};
	const remove = ( link ) =>
		api
			.del( `/share-links/${ link.id }` )
			.then( () => links.reload() )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) );

	return (
		<div className="ywa-sharelinks">
			<div className="ywa-row-between">
				<p className="ywa-muted">
					{ __(
						'Give advertisers read-only access to this report without a WordPress account.',
						'yourwordpressad'
					) }
				</p>
				<Button variant="primary" onClick={ () => setOpen( true ) }>
					{ __( 'Create share link', 'yourwordpressad' ) }
				</Button>
			</div>
			{ links.loading && ! links.data ? (
				<Loading />
			) : (
				<Table
					rows={ links.data || [] }
					empty={
						<p className="ywa-muted">
							{ __( 'No share links yet.', 'yourwordpressad' ) }
						</p>
					}
					columns={ [
						{
							key: 'label',
							label: __( 'Link', 'yourwordpressad' ),
							render: ( l ) => (
								<span>
									<code>{ l.token_hint }…</code> { l.label }
								</span>
							),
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
							key: 'period',
							label: __( 'Period', 'yourwordpressad' ),
							render: ( l ) =>
								l.date_from
									? `${ date( l.date_from ) } – ${ date(
											l.date_to
									  ) }`
									: sprintf(
											/* translators: %d: days */ __(
												'Last %d days',
												'yourwordpressad'
											),
											l.range_days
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
							key: 'actions',
							label: '',
							render: ( l ) =>
								l.state === 'active' ? (
									<Button
										variant="link"
										isDestructive
										onClick={ () => revoke( l ) }
									>
										{ __( 'Revoke', 'yourwordpressad' ) }
									</Button>
								) : (
									<Button
										variant="link"
										onClick={ () => remove( l ) }
									>
										{ __( 'Delete', 'yourwordpressad' ) }
									</Button>
								),
						},
					] }
				/>
			) }
			{ open && (
				<CreateLinkModal
					scope={ scope }
					scopeId={ scopeId }
					range={ range }
					onClose={ () => setOpen( false ) }
					onCreated={ () => links.reload() }
				/>
			) }
			{ dialog }
		</div>
	);
}
