# Roadmap

## Milestones delivered in 1.0

| # | Milestone | Scope | Verified by |
|---|---|---|---|
| M1 | Foundation | Bootstrap, autoloader, schema, installer, settings, capabilities | `AdManagementTest::test_tables_and_indexes_exist` |
| M2 | Ad management | Ads, campaigns, advertisers, validation, lifecycle | `AdManagementTest` |
| M3 | Delivery | Placements, targeting, engine, strategies, pacing, slots | `DeliveryEngineTest`, `TargetingTest`, `PlacementRenderingTest` |
| M4 | Tracking | Tokens, tracker, fraud protection, front-end script | `TrackingTest`, browser smoke test |
| M5 | Analytics | Aggregation, stats queries, retention | `AnalyticsTest` |
| M6 | Reports | Report builder, PDF, CSV, HTML, share links | `ReportsTest` |
| M7 | Optimization | Recommendations, apply/revert, auto mode | `OptimizationTest` |
| M8 | Admin UI | React dashboard for every section | browser smoke test on every screen |
| M9 | Distribution | Docs, CI, ZIP packaging | `bin/build-zip.sh` |

## Next

- Advertiser portal: read-only dashboard for WordPress users linked through `yoursiteads_advertisers.user_id`.
- Image A/B variants inside one ad.
- Click heatmap per placement.
- Import/export of ads and placements (JSON).

## Later (architecture is ready, not implemented)

- Budgets and CPC/CPM billing, built on the `yoursiteads_event_recorded` action and the campaign `meta` column.
- Self-service ad submission with moderation.
- Multi-site dashboards that aggregate per-site statistics tables.
- External ad network fallback, as a custom ad type.
- AI-assisted recommendations, through the `yoursiteads_optimization_rules` filter.
