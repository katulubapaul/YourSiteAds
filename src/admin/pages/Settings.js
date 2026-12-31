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
				notify( __( 'Settings saved.', 'yourwordpressad' ) );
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
				title={ __( 'Settings', 'yourwordpressad' ) }
				actions={
					<Button
						variant="primary"
						isBusy={ saving }
						disabled={ saving }
						onClick={ save }
					>
						{ __( 'Save settings', 'yourwordpressad' ) }
					</Button>
				}
			/>
			<div className="ywa-grid ywa-grid--2">
				<Card title={ __( 'Delivery', 'yourwordpressad' ) }>
					<SelectControl
						label={ __( 'Delivery mode', 'yourwordpressad' ) }
						value={ s.delivery_mode }
						options={ [
							{
								value: 'client',
								label: __(
									'Client-side (recommended, works with page caching)',
									'yourwordpressad'
								),
							},
							{
								value: 'server',
								label: __(
									'Server-side (only for sites without page caching)',
									'yourwordpressad'
								),
							},
						] }
						help={ __(
							'Client-side mode selects ads per visitor in a single lightweight request after the page loads, so cached pages still show correctly targeted ads.',
							'yourwordpressad'
						) }
						onChange={ ( delivery_mode ) =>
							set( { delivery_mode } )
						}
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Front-end endpoint', 'yourwordpressad' ) }
						value={ s.endpoint }
						options={ [
							{
								value: 'rest',
								label: __(
									'REST API (recommended)',
									'yourwordpressad'
								),
							},
							{
								value: 'ajax',
								label: __(
									'admin-ajax.php (compatibility mode)',
									'yourwordpressad'
								),
							},
						] }
						help={ __(
							'If a security plugin blocks the REST API for visitors, ads switch to admin-ajax.php automatically. Choose compatibility mode to always use it, including for click links.',
							'yourwordpressad'
						) }
						onChange={ ( endpoint ) => set( { endpoint } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __(
							'Default strategy for new placements',
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						checked={ s.pacing }
						onChange={ ( pacing ) => set( { pacing } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Frequency capping (cookie without identifiers)',
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						checked={ s.show_label }
						onChange={ ( show_label ) => set( { show_label } ) }
						__nextHasNoMarginBottom
					/>
					{ s.show_label && (
						<TextControl
							label={ __( 'Label text', 'yourwordpressad' ) }
							value={ s.label_text }
							onChange={ ( label_text ) => set( { label_text } ) }
							__nextHasNoMarginBottom
						/>
					) }
					<div className="ywa-cols">
						<TextControl
							type="number"
							label={ __(
								'Mobile below (px)',
								'yourwordpressad'
							) }
							value={ s.mobile_breakpoint }
							onChange={ int( 'mobile_breakpoint' ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							type="number"
							label={ __(
								'Tablet below (px)',
								'yourwordpressad'
							) }
							value={ s.tablet_breakpoint }
							onChange={ int( 'tablet_breakpoint' ) }
							__nextHasNoMarginBottom
						/>
					</div>
					<Field
						label={ __(
							'Default post types for content placements',
							'yourwordpressad'
						) }
					>
						<div className="ywa-checks ywa-checks--inline">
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
					title={ __(
						'Tracking & fraud protection',
						'yourwordpressad'
					) }
				>
					<ToggleControl
						label={ __(
							'Count only viewable impressions (at least 50% visible)',
							'yourwordpressad'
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
							'yourwordpressad'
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
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						help={ __(
							'Prevents inflated counts from rapid page refreshes. 0 = off.',
							'yourwordpressad'
						) }
						value={ s.dedupe_window }
						onChange={ int( 'dedupe_window' ) }
						__nextHasNoMarginBottom
					/>
					<div className="ywa-cols">
						<TextControl
							type="number"
							label={ __(
								'Max impressions per visitor per minute',
								'yourwordpressad'
							) }
							value={ s.impression_rate_limit }
							onChange={ int( 'impression_rate_limit' ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							type="number"
							label={ __(
								'Max clicks per visitor per hour',
								'yourwordpressad'
							) }
							value={ s.click_rate_limit }
							onChange={ int( 'click_rate_limit' ) }
							__nextHasNoMarginBottom
						/>
					</div>
					<SelectControl
						label={ __( 'Visitor IP source', 'yourwordpressad' ) }
						help={ __(
							'Only change this if your site is behind a proxy or CDN. The IP is never stored. It only feeds a daily-rotating anonymous hash.',
							'yourwordpressad'
						) }
						value={ s.ip_header }
						options={ [
							{
								value: 'REMOTE_ADDR',
								label: __(
									'Direct connection (REMOTE_ADDR)',
									'yourwordpressad'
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

				<Card
					title={ __(
						'Privacy & data retention',
						'yourwordpressad'
					) }
				>
					<p className="ywa-muted">
						{ __(
							'YourWordpressAd never stores IP addresses, user agents, precise locations or personal data about visitors. Unique visitors are counted with a salted hash that rotates daily.',
							'yourwordpressad'
						) }
					</p>
					<ToggleControl
						label={ __(
							'Do not track visitors who send Do Not Track or Global Privacy Control',
							'yourwordpressad'
						) }
						checked={ s.respect_dnt }
						onChange={ ( respect_dnt ) => set( { respect_dnt } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Geographic targeting (uses country headers from your host or CDN; no IP lookups)',
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						help={ __(
							'Raw events are only needed for duplicate protection and re-aggregation. Daily statistics are kept separately.',
							'yourwordpressad'
						) }
						value={ s.raw_retention_days }
						onChange={ int( 'raw_retention_days' ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Keep daily statistics for (days)',
							'yourwordpressad'
						) }
						help={ __( '0 = keep forever.', 'yourwordpressad' ) }
						value={ s.stats_retention_days }
						onChange={ int( 'stats_retention_days' ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						type="number"
						label={ __(
							'Default share link lifetime (days)',
							'yourwordpressad'
						) }
						value={ s.share_link_days }
						onChange={ int( 'share_link_days' ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Delete all YourWordpressAd data when the plugin is uninstalled',
							'yourwordpressad'
						) }
						checked={ s.delete_data_on_uninstall }
						onChange={ ( delete_data_on_uninstall ) =>
							set( { delete_data_on_uninstall } )
						}
						__nextHasNoMarginBottom
					/>
				</Card>

				<Card title={ __( 'Optimization', 'yourwordpressad' ) }>
					<ToggleControl
						label={ __(
							'Automatic optimization: apply weight recommendations once a day',
							'yourwordpressad'
						) }
						help={ __(
							'Every automatic change is logged on the Optimization page and can be reverted. Pausing ads and changing strategies are never automatic.',
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						value={ s.optimization_min_impr }
						onChange={ int( 'optimization_min_impr' ) }
						__nextHasNoMarginBottom
					/>
					<RangeControl
						label={ __(
							'Weight adjustment step (%)',
							'yourwordpressad'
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
							'yourwordpressad'
						) }
						help={ __(
							'Share of views spread evenly so new and weaker ads keep being tested.',
							'yourwordpressad'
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

				<Card
					title={ __( 'System status & tools', 'yourwordpressad' ) }
				>
					{ meta.data && (
						<dl className="ywa-dl">
							<dt>{ __( 'Version', 'yourwordpressad' ) }</dt>
							<dd>{ meta.data.version }</dd>
							<dt>
								{ __(
									'Events waiting for aggregation',
									'yourwordpressad'
								) }
							</dt>
							<dd>{ meta.data.pending_events }</dd>
							<dt>
								{ __(
									'Next background aggregation',
									'yourwordpressad'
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
									: __( 'Not scheduled', 'yourwordpressad' ) }
							</dd>
							<dt>
								{ __(
									'Persistent object cache',
									'yourwordpressad'
								) }
							</dt>
							<dd>
								{ meta.data.object_cache
									? __( 'Yes', 'yourwordpressad' )
									: __(
											'No (transients are used)',
											'yourwordpressad'
									  ) }
							</dd>
						</dl>
					) }
					{ meta.data?.cron_disabled && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'WP-Cron is disabled. Make sure a system cron runs wp-cron.php, or run "wp ywa aggregate" every few minutes.',
								'yourwordpressad'
							) }
						</Notice>
					) }
					<div className="ywa-buttons">
						<Button
							variant="secondary"
							isBusy={ tool === 'aggregate' }
							onClick={ () => runTool( 'aggregate' ) }
						>
							{ __(
								'Aggregate statistics now',
								'yourwordpressad'
							) }
						</Button>
						<Button
							variant="secondary"
							isBusy={ tool === 'retention' }
							onClick={ () => runTool( 'retention' ) }
						>
							{ __(
								'Apply retention policy now',
								'yourwordpressad'
							) }
						</Button>
						<Button
							variant="secondary"
							isBusy={ tool === 'flush-cache' }
							onClick={ () => runTool( 'flush-cache' ) }
						>
							{ __( 'Clear delivery cache', 'yourwordpressad' ) }
						</Button>
					</div>
					<p className="ywa-muted">
						{ sprintf(
							/* translators: %s: plugin name */ __(
								'If you use a page cache, %s works without exclusions in client-side mode.',
								'yourwordpressad'
							),
							'YourWordpressAd'
						) }
					</p>
				</Card>
			</div>
			<div className="ywa-footer-actions">
				<Button
					variant="primary"
					isBusy={ saving }
					disabled={ saving }
					onClick={ save }
				>
					{ __( 'Save settings', 'yourwordpressad' ) }
				</Button>
			</div>
		</>
	);
}
