# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.2] - 2026-12-31

### Changed
- All queries on the plugin's own tables go through one class, `YourSiteAds\Database\Db`. It always uses `$wpdb->prepare()` placeholders (`%i` for table and column names, `%s`/`%d` for values), so no query is built by joining strings with data.
- Read queries are cached in the object cache (group `yoursiteads`) and invalidated on every write, the same "last changed" pattern WordPress core uses. Raw tracking events, rate limits and duplicate checks are never cached.
- Uninstall uses the same gateway to remove the plugin's tables.
- The local coding-standards check now flags direct database calls anywhere outside the gateway.

### Fixed
- WordPress.org Plugin Check: 155 warnings reduced to 0.

## [1.0.1] - 2026-12-31

### Changed
- The GitHub repository moved to https://github.com/katulubapaul/YourSiteAds. Links in the plugin header, admin Documentation page and docs point to the new address (the old address redirects).

## [1.0.0] - 2026-12-31

First public release.

### Changed
- The plugin is now called **YourSiteAds** (slug and text domain `yoursiteads`) and is credited to Katuluba Paul.
- New logo, admin menu icon, block icon, and branded reports.
- Every function, hook, option, table, capability and REST route uses the `yoursiteads` prefix. The shortcode is `[yoursiteads]`, the block is `yoursiteads/placement`, and the WP-CLI command is `wp yoursiteads`.

### Added
- Automatic admin-ajax.php fallback when a security plugin blocks the REST API for visitors, plus a "Front-end endpoint" setting to force it (including click links).
- WordPress privacy tools: suggested privacy-policy text, and export/erase of advertiser contact data by email.
- Site Health test for background aggregation and a debug information section.
- RTL stylesheet for the admin app and logical CSS properties for ads on right-to-left sites.
- Multisite PHPUnit configuration; CI now covers PHP 8.1–8.4, WordPress 6.5 and latest, multisite, PHPCS and ESLint.

### Improved
- All SQL table names use `%i` identifier placeholders.
- Translations and upgrade routines load on `init` (avoids the WordPress 6.7+ "translation loading triggered too early" notice).
- Ads are not rendered on AMP pages, which do not allow the delivery script.

### Fixed
- Period changes on stat cards show a +/− sign and "vs previous" text instead of relying on an arrow glyph and colour.
- "Underperforming" now lists ads below the average CTR, so it is no longer empty on sites with only a few ads.
- Two colour-contrast failures (WCAG AA) in the placement editor and optimization history.

### Included in 1.0.0
- Advertisement management: image, text, HTML and responsive ads; draft/active/paused/archived lifecycle; duplicate, bulk actions, live preview with device switcher.
- Campaigns (schedules, objectives, combined impression limits) and advertisers (contacts, campaign and ad grouping).
- Placements: header, footer, sidebar, before/after/between content, manual; shortcode `[yoursiteads]`, Gutenberg block, classic widget, `yoursiteads_placement()` / `yoursiteads_ad()` template tags.
- Delivery engine with priority, weighted, even, random and performance strategies; schedules, daily/total limits, frequency caps, pacing, size fitting, no repeats on a page; delivery simulator.
- Targeting by content, post type, taxonomy, home page, device, logged-in state, day/hour and country (header based).
- Client-side delivery that is compatible with page caching. Optional server-side mode.
- Tracking of viewable impressions and click redirects, with signed tokens, duplicate protection, refresh-spam protection, rate limits and bot filtering.
- Background aggregation into daily statistics, retention policies, and WP-CLI commands (`wp yoursiteads aggregate|prune|stats|seed|unseed`).
- Analytics dashboard: KPIs with period comparison, charts, CTR trend, device/placement/campaign/advertiser breakdowns, top and underperforming ads, ad comparison, CSV export.
- Reports for ads, campaigns and advertisers in branded PDF, CSV and print-friendly HTML; secure share links with expiry and revocation.
- Optimization engine with statistically tested recommendations, apply/revert, audit history and optional daily automatic optimization.
- REST API (`yoursiteads/v1`), hooks and filters, documentation, PHPUnit integration test suite.

[Unreleased]: https://github.com/katulubapaul/YourSiteAds/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/katulubapaul/YourSiteAds/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/katulubapaul/YourSiteAds/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/katulubapaul/YourSiteAds/releases/tag/v1.0.0
