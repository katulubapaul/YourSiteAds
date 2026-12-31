import { __ } from '@wordpress/i18n';
import { PageHeader, Card, CopyField } from '../components/ui';

const REPO = 'https://github.com/katulubapaul/YourWordpressAds/blob/HEAD/docs/';

export default function Docs() {
	return (
		<>
			<PageHeader
				title={ __( 'Documentation', 'yoursiteads' ) }
				subtitle={ __(
					'Everything you need to run ads on your site.',
					'yoursiteads'
				) }
			/>
			<div className="ysa-grid ysa-grid--2">
				<Card title={ __( 'Quick start', 'yoursiteads' ) }>
					<ol className="ysa-steps-list">
						<li>
							{ __(
								'Go to Advertisements → Create advertisement. Pick a type, upload a banner or write a text ad, and set the destination URL.',
								'yoursiteads'
							) }
						</li>
						<li>
							{ __(
								'Go to Placements → New placement. Choose a location such as "After content" and add your ad to it.',
								'yoursiteads'
							) }
						</li>
						<li>
							{ __(
								'Activate the ad. Visit a post in a private window (ad managers are excluded from stats by default).',
								'yoursiteads'
							) }
						</li>
						<li>
							{ __(
								"Watch results on Overview and Analytics. Download or share reports from each ad's page.",
								'yoursiteads'
							) }
						</li>
					</ol>
				</Card>
				<Card title={ __( 'Displaying ads', 'yoursiteads' ) }>
					<p>
						{ __(
							'Automatic locations need no code. For manual placements use any of:',
							'yoursiteads'
						) }
					</p>
					<CopyField
						label={ __(
							'Shortcode (placement by slug or ID)',
							'yoursiteads'
						) }
						value={ '[yoursiteads placement="sidebar-banner"]' }
					/>
					<CopyField
						label={ __( 'Shortcode (single ad)', 'yoursiteads' ) }
						value={ '[yoursiteads ad="12" align="center"]' }
					/>
					<CopyField
						label={ __( 'PHP template tag', 'yoursiteads' ) }
						value={
							"<?php if ( function_exists( 'yoursiteads_placement' ) ) { yoursiteads_placement( 'sidebar-banner' ); } ?>"
						}
					/>
					<p>
						{ __(
							'In the block editor, insert the "YourSiteAds" block. In classic widget areas, add the "YourSiteAds Placement" widget.',
							'yoursiteads'
						) }
					</p>
				</Card>
				<Card title={ __( 'How ads are chosen', 'yoursiteads' ) }>
					<p>
						{ __(
							"For each view, ads in the placement are filtered by status, campaign, schedule, impression limits, size, device, targeting and frequency cap. The placement's strategy then picks from the eligible ads:",
							'yoursiteads'
						) }
					</p>
					<ul className="ysa-list">
						<li>
							<strong>
								{ __( 'Highest priority', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __(
								'top-priority ads first; weight breaks ties.',
								'yoursiteads'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Weighted rotation', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __(
								'chance proportional to weight.',
								'yoursiteads'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Even distribution', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __( 'the least-shown ad today.', 'yoursiteads' ) }
						</li>
						<li>
							<strong>{ __( 'Random', 'yoursiteads' ) }</strong>:{ ' ' }
							{ __( 'equal chance.', 'yoursiteads' ) }
						</li>
						<li>
							<strong>
								{ __( 'Performance optimized', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __(
								'score = weight × expected CTR ÷ placement CTR × priority ÷ 5, with a share of exploration.',
								'yoursiteads'
							) }
						</li>
					</ul>
					<p>
						{ __(
							'Use the Delivery simulator on any placement to see the exact probabilities and rejection reasons.',
							'yoursiteads'
						) }
					</p>
				</Card>
				<Card title={ __( 'Metrics', 'yoursiteads' ) }>
					<ul className="ysa-list">
						<li>
							<strong>
								{ __( 'Impression', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __(
								'an ad was at least 50% visible in the browser (configurable). Bots, duplicate requests and rapid refreshes are ignored.',
								'yoursiteads'
							) }
						</li>
						<li>
							<strong>
								{ __( 'Unique impression', 'yoursiteads' ) }
							</strong>
							:{ ' ' }
							{ __(
								'the first impression of an ad by a visitor on a given day.',
								'yoursiteads'
							) }
						</li>
						<li>
							<strong>{ __( 'Click', 'yoursiteads' ) }</strong>:{ ' ' }
							{ __(
								'one per displayed ad per visitor; clicks without a matching impression are discarded as invalid.',
								'yoursiteads'
							) }
						</li>
						<li>
							<strong>CTR</strong>:{ ' ' }
							{ __(
								'(clicks ÷ impressions) × 100.',
								'yoursiteads'
							) }
						</li>
					</ul>
					<p className="ysa-muted">
						{ __(
							'Statistics are aggregated in the background every five minutes. Dashboards trigger an update when opened.',
							'yoursiteads'
						) }
					</p>
				</Card>
				<Card title={ __( 'Developer documentation', 'yoursiteads' ) }>
					<ul className="ysa-list">
						<li>
							<a
								href={ REPO + 'CONFIGURATION.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Configuration guide', 'yoursiteads' ) }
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
									'yoursiteads'
								) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'HOOKS.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Hooks and filters', 'yoursiteads' ) }
							</a>
						</li>
						<li>
							<a
								href={ REPO + 'REST-API.md' }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'REST API', 'yoursiteads' ) }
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
									'yoursiteads'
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
									'yoursiteads'
								) }
							</a>
						</li>
					</ul>
				</Card>
				<Card title={ __( 'Caching & performance', 'yoursiteads' ) }>
					<p>
						{ __(
							'In client-side mode (default) the cached HTML contains only an empty slot with the page context. A ~4 KB script fills all slots on the page with one request and reports impressions with sendBeacon. No exclusions are needed in WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache or CDN page caching.',
							'yoursiteads'
						) }
					</p>
					<p>
						{ __(
							'If you minify or delay JavaScript, exclude assets/js/front.js from "delay until interaction" so ads load promptly.',
							'yoursiteads'
						) }
					</p>
				</Card>
			</div>
		</>
	);
}
