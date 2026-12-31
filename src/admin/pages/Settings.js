import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TextControl,
	SelectControl,
	ToggleControl,
	CheckboxControl,
	Notice,
	RangeControl,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import * as api from '../lib/api';
import { dateTime } from '../lib/format';
import {
	PageHeader,
	Card,
	Loading,
	ErrorNotice,
	useAsync,
	useToast,
	Field,
} from '../components/ui';

export default function Settings() {
	const notify = useToast();
	const settings = useAsync( () => api.get( '/settings' ), [] );
	const meta = useAsync( () => api.get( '/meta' ), [] );
	const [ s, setS ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ tool, setTool ] = useState( null );

	useEffect( () => {
		if ( settings.data ) {
			setS( settings.data );
		}
	}, [ settings.data ] );

	if ( settings.error ) {
		return (
			<ErrorNotice error={ settings.error } onRetry={ settings.reload } />
		);
	}
	if ( ! s ) {
		return <Loading />;
	}
	const set = ( patch ) => setS( ( x ) => ( { ...x, ...patch } ) );
	const int = ( key ) => ( v ) => set( { [ key ]: parseInt( v || 0, 10 ) } );
	const toggleType = ( id ) =>
		set( {
			content_post_types: s.content_post_types.includes( id )
				? s.content_post_types.filter( ( x ) => x !== id )
				: [ ...s.content_post_types, id ],
		} );

	const save = () => {
		setSaving( true );
		api.put( '/settings', s )
			.then( ( saved ) => {
				setS( saved );
				notify( __( 'Settings saved.', 'yoursiteads' ) );
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) )
			.finally( () => setSaving( false ) );
	};
	const runTool = ( name ) => {
		setTool( name );
		api.post( `/tools/${ name }` )
			.then( ( r ) => {
				notify( r.message );
				meta.reload();
			} )
			.catch( ( e ) => notify( api.errorMessage( e ), 'error' ) )
			.finally( () => setTool( null ) );
	};

	return (
		<>
			<PageHeader
				title={ __( 'Settings', 'yoursiteads' ) }
				actions={
					<Button
						variant="primary"
						isBusy={ saving }
						disabled={ saving }
						onClick={ save }
					>
						{ __( 'Save settings', 'yoursiteads' ) }
					</Button>
				}
			/>
			<div className="ysa-grid ysa-grid--2">
				<Card title={ __( 'Delivery', 'yoursiteads' ) }>
					<SelectControl
						label={ __( 'Delivery mode', 'yoursiteads' ) }
						value={ s.delivery_mode }
						options={ [
							{
								value: 'client',
								label: __(
									'Client-side (recommended, works with page caching)',
									'yoursiteads'
								),
							},
							{
								value: 'server',
								label: __(
									'Server-side (only for sites without page caching)',
									'yoursiteads'
								),
							},
						] }
						help={ __(
							'Client-side mode selects ads per visitor in a single lightweight request after the page loads, so cached pages still show correctly targeted ads.',
							'yoursiteads'
						) }
						onChange={ ( delivery_mode ) =>
							set( { delivery_mode } )
						}
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Front-end endpoint', 'yoursiteads' ) }
						value={ s.endpoint }
						options={ [
							{
								value: 'rest',
								label: __(
									'REST API (recommended)',
									'yoursiteads'
								),
							},
							{
								value: 'ajax',
								label: __(
									'admin-ajax.php (compatibility mode)',
									'yoursiteads'
								),
							},
						] }
						help={ __(
							'If a security plugin blocks the REST API for visitors, ads switch to admin-ajax.php automatically. Choose compatibility mode to always use it, including for click links.',
							'yoursiteads'
						) }
						onChange={ ( endpoint ) => set( { endpoint } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __(
							'Default strategy for new placements',
							'yoursiteads'
						) }
						value={ s.default_strategy }
						options={ ( meta.data?.strategies || [] ).map(
							( x ) => ( { value: x.id, label: x.label } )
						) }
						onChange={ ( default_strategy ) =>
							set( { default_strategy } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Pacing: spread impression goals evenly over the schedule',
							'yoursiteads'
						) }
						checked={ s.pacing }
						onChange={ ( pacing ) => set( { pacing } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Frequency capping (cookie without identifiers)',
							'yoursiteads'
						) }
						checked={ s.frequency_capping }
						onChange={ ( frequency_capping ) =>
							set( { frequency_capping } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Show an "Advertisement" label above ads',
							'yoursiteads'
						) }
						checked={ s.show_label }
						onChange={ ( show_label ) => set( { show_label } ) }
						__nextHasNoMarginBottom
					/>
					{ s.show_label && (
						<TextControl
							label={ __( 'Label text', 'yoursiteads' ) }
							value={ s.label_text }
							onChange={ ( label_text ) => set( { label_text } ) }
							__nextHasNoMarginBottom
						/>
					) }
					<div className="ysa-cols">
						<TextControl
							type="number"
							label={ __( 'Mobile below (px)', 'yoursiteads' ) }
							value={ s.mobile_breakpoint }
							onChange={ int( 'mobile_breakpoint' ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							type="number"
							label={ __( 'Tablet below (px)', 'yoursiteads' ) }
							value={ s.tablet_breakpoint }
							onChange={ int( 'tablet_breakpoint' ) }
							__nextHasNoMarginBottom
						/>
					</div>
					<Field
						label={ __(
							'Default post types for content placements',
							'yoursiteads'
						) }
					>
						<div className="ysa-checks ysa-checks--inline">
							{ ( meta.data?.post_types || [] ).map( ( pt ) => (
								<CheckboxControl
									key={ pt.id }
									label={ pt.name }
									checked={ s.content_post_types.includes(
										pt.id
									) }
									onChange={ () => toggleType( pt.id ) }
									__nextHasNoMarginBottom
								/>
							) ) }
						</div>
					</Field>
				</Card>

				<Card
					title={ __( 'Tracking & fraud protection', 'yoursiteads' ) }
				>
					<ToggleControl
						label={ __(
							'Count only viewable impressions (at least 50% visible)',
							'yoursiteads'
						) }
						checked={ s.viewable_impressions }
						onChange={ ( viewable_impressions ) =>
							set( { viewable_impressions } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Filter bots, crawlers and automated browsers',
							'yoursiteads'
						) }
						checked={ s.bot_filtering }
						onChange={ ( bot_filtering ) =>
							set( { bot_filtering } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Exclude logged-in ad managers from statistics',
							'yoursiteads'
						) }
						checked={ s.exclude_managers }
						onChange={ ( exclude_managers ) =>
							set( { exclude_managers } )
						}
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Ignore repeat impressions of the same ad by the same visitor within (seconds)',
							'yoursiteads'
						) }
						help={ __(
							'Prevents inflated counts from rapid page refreshes. 0 = off.',
							'yoursiteads'
						) }
						value={ s.dedupe_window }
						onChange={ int( 'dedupe_window' ) }
						__nextHasNoMarginBottom
					/>
					<div className="ysa-cols">
						<TextControl
							type="number"
							label={ __(
								'Max impressions per visitor per minute',
								'yoursiteads'
							) }
							value={ s.impression_rate_limit }
							onChange={ int( 'impression_rate_limit' ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							type="number"
							label={ __(
								'Max clicks per visitor per hour',
								'yoursiteads'
							) }
							value={ s.click_rate_limit }
							onChange={ int( 'click_rate_limit' ) }
							__nextHasNoMarginBottom
						/>
					</div>
					<SelectControl
						label={ __( 'Visitor IP source', 'yoursiteads' ) }
						help={ __(
							'Only change this if your site is behind a proxy or CDN. The IP is never stored. It only feeds a daily-rotating anonymous hash.',
							'yoursiteads'
						) }
						value={ s.ip_header }
						options={ [
							{
								value: 'REMOTE_ADDR',
								label: __(
									'Direct connection (REMOTE_ADDR)',
									'yoursiteads'
								),
							},
							{
								value: 'HTTP_CF_CONNECTING_IP',
								label: 'Cloudflare (CF-Connecting-IP)',
							},
							{ value: 'HTTP_X_REAL_IP', label: 'X-Real-IP' },
							{
								value: 'HTTP_X_FORWARDED_FOR',
								label: 'X-Forwarded-For',
							},
							{
								value: 'HTTP_TRUE_CLIENT_IP',
								label: 'True-Client-IP',
							},
						] }
						onChange={ ( ip_header ) => set( { ip_header } ) }
						__nextHasNoMarginBottom
					/>
				</Card>

				<Card title={ __( 'Privacy & data retention', 'yoursiteads' ) }>
					<p className="ysa-muted">
						{ __(
							'YourSiteAds never stores IP addresses, user agents, precise locations or personal data about visitors. Unique visitors are counted with a salted hash that rotates daily.',
							'yoursiteads'
						) }
					</p>
					<ToggleControl
						label={ __(
							'Do not track visitors who send Do Not Track or Global Privacy Control',
							'yoursiteads'
						) }
						checked={ s.respect_dnt }
						onChange={ ( respect_dnt ) => set( { respect_dnt } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Geographic targeting (uses country headers from your host or CDN; no IP lookups)',
							'yoursiteads'
						) }
						checked={ s.geo_targeting }
						onChange={ ( geo_targeting ) =>
							set( { geo_targeting } )
						}
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Keep raw events for (days)',
							'yoursiteads'
						) }
						help={ __(
							'Raw events are only needed for duplicate protection and re-aggregation. Daily statistics are kept separately.',
							'yoursiteads'
						) }
						value={ s.raw_retention_days }
						onChange={ int( 'raw_retention_days' ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Keep daily statistics for (days)',
							'yoursiteads'
						) }
						help={ __( '0 = keep forever.', 'yoursiteads' ) }
						value={ s.stats_retention_days }
						onChange={ int( 'stats_retention_days' ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Default share link lifetime (days)',
							'yoursiteads'
						) }
						value={ s.share_link_days }
						onChange={ int( 'share_link_days' ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Delete all YourSiteAds data when the plugin is uninstalled',
							'yoursiteads'
						) }
						checked={ s.delete_data_on_uninstall }
						onChange={ ( delete_data_on_uninstall ) =>
							set( { delete_data_on_uninstall } )
						}
						__nextHasNoMarginBottom
					/>
				</Card>

				<Card title={ __( 'Optimization', 'yoursiteads' ) }>
					<ToggleControl
						label={ __(
							'Automatic optimization: apply weight recommendations once a day',
							'yoursiteads'
						) }
						help={ __(
							'Every automatic change is logged on the Optimization page and can be reverted. Pausing ads and changing strategies are never automatic.',
							'yoursiteads'
						) }
						checked={ s.optimization_auto }
						onChange={ ( optimization_auto ) =>
							set( { optimization_auto } )
						}
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Minimum impressions before judging an ad',
							'yoursiteads'
						) }
						value={ s.optimization_min_impr }
						onChange={ int( 'optimization_min_impr' ) }
						__nextHasNoMarginBottom
					/>
					<RangeControl
						label={ __(
							'Weight adjustment step (%)',
							'yoursiteads'
						) }
						min={ 5 }
						max={ 100 }
						value={ s.optimization_step }
						onChange={ ( optimization_step ) =>
							set( { optimization_step } )
						}
						__nextHasNoMarginBottom
					/>
					<RangeControl
						label={ __(
							'Exploration share for the performance strategy (%)',
							'yoursiteads'
						) }
						help={ __(
							'Share of views spread evenly so new and weaker ads keep being tested.',
							'yoursiteads'
						) }
						min={ 0 }
						max={ 50 }
						value={ s.optimization_exploration }
						onChange={ ( optimization_exploration ) =>
							set( { optimization_exploration } )
						}
						__nextHasNoMarginBottom
					/>
				</Card>

				<Card title={ __( 'System status & tools', 'yoursiteads' ) }>
					{ meta.data && (
						<dl className="ysa-dl">
							<dt>{ __( 'Version', 'yoursiteads' ) }</dt>
							<dd>{ meta.data.version }</dd>
							<dt>
								{ __(
									'Events waiting for aggregation',
									'yoursiteads'
								) }
							</dt>
							<dd>{ meta.data.pending_events }</dd>
							<dt>
								{ __(
									'Next background aggregation',
									'yoursiteads'
								) }
							</dt>
							<dd>
								{ meta.data.next_aggregation
									? dateTime(
											new Date(
												meta.data.next_aggregation
											)
												.toISOString()
												.replace( 'T', ' ' )
												.slice( 0, 19 )
									  ) + ' UTC'
									: __( 'Not scheduled', 'yoursiteads' ) }
							</dd>
							<dt>
								{ __(
									'Persistent object cache',
									'yoursiteads'
								) }
							</dt>
							<dd>
								{ meta.data.object_cache
									? __( 'Yes', 'yoursiteads' )
									: __(
											'No (transients are used)',
											'yoursiteads'
									  ) }
							</dd>
						</dl>
					) }
					{ meta.data?.cron_disabled && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'WP-Cron is disabled. Make sure a system cron runs wp-cron.php, or run "wp yoursiteads aggregate" every few minutes.',
								'yoursiteads'
							) }
						</Notice>
					) }
					<div className="ysa-buttons">
						<Button
							variant="secondary"
							isBusy={ tool === 'aggregate' }
							onClick={ () => runTool( 'aggregate' ) }
						>
							{ __( 'Aggregate statistics now', 'yoursiteads' ) }
						</Button>
						<Button
							variant="secondary"
							isBusy={ tool === 'retention' }
							onClick={ () => runTool( 'retention' ) }
						>
							{ __(
								'Apply retention policy now',
								'yoursiteads'
							) }
						</Button>
						<Button
							variant="secondary"
							isBusy={ tool === 'flush-cache' }
							onClick={ () => runTool( 'flush-cache' ) }
						>
							{ __( 'Clear delivery cache', 'yoursiteads' ) }
						</Button>
					</div>
					<p className="ysa-muted">
						{ sprintf(
							/* translators: %s: plugin name */ __(
								'If you use a page cache, %s works without exclusions in client-side mode.',
								'yoursiteads'
							),
							'YourSiteAds'
						) }
					</p>
				</Card>
			</div>
			<div className="ysa-footer-actions">
				<Button
					variant="primary"
					isBusy={ saving }
					disabled={ saving }
					onClick={ save }
				>
					{ __( 'Save settings', 'yoursiteads' ) }
				</Button>
			</div>
		</>
	);
}
