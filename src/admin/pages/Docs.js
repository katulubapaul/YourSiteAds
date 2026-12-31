import { __ } from '@wordpress/i18n';
import { PageHeader, Card, CopyField } from '../components/ui';

const REPO = 'https://github.com/katulubapaul/YourWordpressAds/blob/main/docs/';

export default function Docs() {
	return (
		<>
			<PageHeader
				title={ __( 'Documentation', 'yourwordpressad' ) }
				subtitle={ __(
					'Everything you need to run ads on your site.',
					'yourwordpressad'
				) }
			/>
			<div className="ywa-grid ywa-grid--2">
				<Card title={ __( 'Quick start', 'yourwordpressad' ) }>
					<ol className="ywa-steps-list">
						<li>
							{ __(
								'Go to Advertisements → Create advertisement. Pick a type, upload a banner or write a text ad, and set the destination URL.',
								'yourwordpressad'
							) }
						</li>
						<li>
							{ __(
								'Go to Placements → New placement. Choose a location such as "After content" and add your ad to it.',
								'yourwordpressad'
							) }
						</li>
						<li>
							{ __(
								'Activate the ad. Visit a post in a private window (ad managers are excluded from stats by default).',
								'yourwordpressad'
							) }
						</li>
						<li>
							{ __(
								"Watch results on Overview and Analytics. Download or share reports from each ad's page.",
								'yourwordpressad'
							) }
						</li>
					</ol>
				</Card>
				<Card title={ __( 'Displaying ads', 'yourwordpressad' ) }>
					<p>
						{ __(
							'Automatic locations need no code. For manual placements use any of:',
							'yourwordpressad'
						) }
					</p>
					<CopyField
						label={ __(
							'Shortcode (placement by slug or ID)',
							'yourwordpressad'
						) }
						value={ '[yourwordpressad placement="sidebar-banner"]' }
					/>
					<CopyField
						label={ __(
							'Shortcode (single ad)',
							'yourwordpressad'
						) }
						value={ '[yourwordpressad ad="12" align="center"]' }
					/>
					<CopyField
						label={ __( 'PHP template tag', 'yourwordpressad' ) }
						value={
							"<?php if ( function_exists( 'ywa_placement' ) ) { ywa_placement( 'sidebar-banner' ); } ?>"
						}
					/>
					<p>
						{ __(
							'In the block editor, insert the "YourWordpressAd" block. In classic widget areas, add the "YourWordpressAd Placement" widget.',
							'yourwordpressad'
						) }
					</p>
				</Card>
				<Card title={ __( 'How ads are chosen', 'yourwordpressad' ) }>
					<p>
						{ __(
							"For each view, ads in the placement are filtered by status, campaign, schedule, impression limits, size, device, targeting and frequency cap. The placement's strategy then picks from the eligible ads:",
							'yourwordpressad'
						) }
					</p>
					<ul className="ywa-list">
						<li>
							<strong>
								{ __( 'Highest priority', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'top-priority ads first; weight breaks ties.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Weighted rotation', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'chance proportional to weight.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Even distribution', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'the least-shown ad today.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Random', 'yourwordpressad' ) }
							</strong>
							: { __( 'equal chance.', 'yourwordpressad' ) }
						</li>
						<li>
							<strong>
								{ __(
									'Performance optimized',
									'yourwordpressad'
								) }
							</strong>
							:{ ' ' }
							{ __(
								'score = weight × expected CTR ÷ placement CTR × priority ÷ 5, with a share of exploration.',
								'yourwordpressad'
							) }
						</li>
					</ul>
					<p>
						{ __(
							'Use the Delivery simulator on any placement to see the exact probabilities and rejection reasons.',
							'yourwordpressad'
						) }
					</p>
				</Card>
				<Card title={ __( 'Metrics', 'yourwordpressad' ) }>
					<ul className="ywa-list">
						<li>
							<strong>
								{ __( 'Impression', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'an ad was at least 50% visible in the browser (configurable). Bots, duplicate requests and rapid refreshes are ignored.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Unique impression', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'the first impression of an ad by a visitor on a given day.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Click', 'yourwordpressad' ) }
							</strong>
							:{ ' ' }
							{ __(
								'one per displayed ad per visitor; clicks without a matching impression are discarded as invalid.',
								'yourwordpressad'
							) }
						</li>
						<li>
							<strong>CTR</strong>:{ ' ' }
							{ __(
								'(clicks ÷ impressions) × 100.',
								'yourwordpressad'
							) }
						</li>
					</ul>
					<p className="ywa-muted">
						{ __(
							'Statistics are aggregated in the background every five minutes. Dashboards trigger an update when opened.',
							'yourwordpressad'
						) }
					</p>
				</Card>
				<Card
					title={ __( 'Developer documentation', 'yourwordpressad' ) }
				>
					<ul className="ywa-list">
						<li>
							<a
								href={ REPO + 'CONFIGURATION.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Configuration guide',
									'yourwordpressad'
								) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'SHORTCODES.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Shortcodes, block, widget and template tags',
									'yourwordpressad'
								) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'HOOKS.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Hooks and filters', 'yourwordpressad' ) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'REST-API.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'REST API', 'yourwordpressad' ) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'ARCHITECTURE.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Architecture, database schema and delivery algorithm',
									'yourwordpressad'
								) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'DEVELOPMENT.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Local development, testing and packaging',
									'yourwordpressad'
								) }
							</a>
						</li>
					</ul>
				</Card>
				<Card
					title={ __( 'Caching & performance', 'yourwordpressad' ) }
				>
					<p>
						{ __(
							'In client-side mode (default) the cached HTML contains only an empty slot with the page context. A ~4 KB script fills all slots on the page with one request and reports impressions with sendBeacon. No exclusions are needed in WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache or CDN page caching.',
							'yourwordpressad'
						) }
					</p>
					<p>
						{ __(
							'If you minify or delay JavaScript, exclude assets/js/front.js from "delay until interaction" so ads load promptly.',
							'yourwordpressad'
						) }
					</p>
				</Card>
			</div>
		</>
	);
}
