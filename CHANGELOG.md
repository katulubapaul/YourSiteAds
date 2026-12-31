# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0]

### Added
- Advertisement management: image, text, HTML and responsive ads; draft/active/paused/archived lifecycle; duplicate, bulk actions, live preview with device switcher.
- Campaigns (schedules, objectives, combined impression limits) and advertisers (contacts, campaign and ad grouping).
- Placements: header, footer, sidebar, before/after/between content, manual; shortcode `[yourwordpressad]`, Gutenberg block, classic widget, `ywa_placement()` / `ywa_ad()` template tags.
- Delivery engine with priority, weighted, even, random and performance strategies; schedules, daily/total limits, frequency caps, pacing, size fitting, no repeats on a page; delivery simulator.
- Targeting by content, post type, taxonomy, home page, device, logged-in state, day/hour and country (header based).
- Client-side delivery that is compatible with page caching. Optional server-side mode.
- Tracking of viewable impressions and click redirects, with signed tokens, duplicate protection, refresh-spam protection, rate limits and bot filtering.
- Background aggregation into daily statistics, retention policies, and WP-CLI commands (`wp ywa aggregate|prune|stats|seed|unseed`).
- Analytics dashboard: KPIs with period comparison, charts, CTR trend, device/placement/campaign/advertiser breakdowns, top and underperforming ads, ad comparison, CSV export.
- Reports for ads, campaigns and advertisers in branded PDF, CSV and print-friendly HTML; secure share links with expiry and revocation.
- Optimization engine with statistically tested recommendations, apply/revert, audit history and optional daily automatic optimization.
- REST API (`ywa/v1`), hooks and filters, documentation, PHPUnit integration test suite.
