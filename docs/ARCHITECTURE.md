# Architecture

## 1. Module map

```
yoursiteads.php         bootstrap: constants, autoloader, activation hooks
includes/
  Core/          Plugin (service wiring), Installer (activation + upgrades), Capabilities, Cron, Clock, Autoloader
  Database/      Db (the only class that talks to $wpdb: prepared queries + cached reads),
                 Schema (dbDelta), Tables (names), Repository (CRUD base)
  Support/       Sanitize helpers
  Settings/      Settings (defaults, sanitization, access)
  Ads/           AdRepository, AdService (lifecycle), AdRenderer (markup)
  Campaigns/     CampaignRepository, CampaignService
  Advertisers/   AdvertiserRepository, AdvertiserService
  Placements/    PlacementRepository, PlacementService, Locations (auto-insertion),
                 Shortcode, Widget, Block, SlotRenderer
  Delivery/      (also) DeliveryService: fills slots and issues tokens
  Targeting/     Context (request context), TargetingRules, DeviceDetector, GeoResolver
  Delivery/      DeliveryIndex (cached data), Engine, Pacing, RandomSource,
                 Strategies/* (one class per strategy), StrategyRegistry
  Tracking/      Token (HMAC), Visitor (daily salted hash), BotDetector, FrequencyCap, Tracker
  Analytics/     Aggregator (raw → daily), StatsQuery (read models), Metrics, Retention
  Reports/       ReportBuilder, CsvExporter, PdfRenderer + Pdf/PdfDocument, HtmlReport,
                 SvgChart, ShareLinks, ReportController (downloads and public share URLs)
  Optimization/  Optimizer (recommendations), OptimizationLog (apply/revert), Statistics
  Rest/          one controller per resource + PublicController (serve/track/click)
  Admin/         Menu and asset loading for the React admin app
  Frontend/      Assets (lazy front-end script)
  Cli/           `wp yoursiteads` commands (aggregate, seed demo data, stats)
src/             React admin app, Gutenberg block, front-end script (built to build/)
```

Every class is constructed once in `Core\Plugin` and receives its dependencies through the
constructor. There is no global service locator except `yoursiteads()` (returns the Plugin instance),
which exists for template functions and third-party code.

## 2. Request flows

### 2.1 Page render (client mode, default, cache-safe)
1. A placement location, shortcode, block, widget or template function asks `SlotRenderer` for a slot.
2. `SlotRenderer` prints `<div class="ysa-slot" data-ysa-placement="12" data-ysa-ctx="…">`.
   `ctx` holds only **page** context: post ID, post type, term IDs and home flag. These values are the
   same for every visitor, so a cached copy of the page stays correct.
3. `ysa-front.js` collects all slots and sends **one** `POST /yoursiteads/v1/serve` with the slots, the
   viewport-derived device and the already-shown ad IDs.
4. The server adds **visitor** context (logged-in state from the auth cookie, country header,
   frequency-cap cookie), runs the engine per slot without repeating ads across slots, and returns HTML
   plus a signed token per ad.
5. When an ad is at least 50% visible (IntersectionObserver), the script batches impression events
   to `POST /yoursiteads/v1/track` with `navigator.sendBeacon`.
6. Ad links point to `GET /yoursiteads/v1/click/{token}`. That endpoint validates the token, records the click
   and issues a 302 to the ad's **stored** destination, so it cannot be used as an open redirect.

### 2.2 Server mode
The engine runs during page generation and the markup is printed directly. Device detection uses the
user-agent. Use this mode only on sites without full-page caching.

## 3. Database schema

All tables use the `{$wpdb->prefix}yoursiteads_` prefix, `utf8mb4` and InnoDB.

| Table | Purpose | Key indexes |
|---|---|---|
| `yoursiteads_ads` | advertisements | `status`, `campaign_id`, `advertiser_id` |
| `yoursiteads_campaigns` | campaigns | `status`, `advertiser_id` |
| `yoursiteads_advertisers` | advertisers | `status`, `user_id` |
| `yoursiteads_placements` | placements | unique `slug`, `location` |
| `yoursiteads_placement_ads` | placement ↔ ad pool | PK (`placement_id`,`ad_id`), `ad_id` |
| `yoursiteads_events` | raw impressions and clicks (append-only, pruned) | unique `dedupe_key`, (`visitor_hash`,`ad_id`,`created_at`), `created_at` |
| `yoursiteads_stats_daily` | aggregated metrics | PK (`stat_date`,`ad_id`,`placement_id`,`device`), (`ad_id`,`stat_date`), (`placement_id`,`stat_date`) |
| `yoursiteads_share_links` | report share links (hash only) | unique `token_hash` |
| `yoursiteads_optimization_log` | audited optimization changes | `ad_id`, `created_at` |

Columns are defined in `includes/Database/Schema.php`. Each entity table has a `meta` JSON column
so extensions can store data without schema changes.

### Event model
`type` 1 = impression, 2 = click. `device` 1 = desktop, 2 = tablet, 3 = mobile, 0 = unknown.
`visitor_hash` = first 32 hex characters of `sha256(daily_salt | ip | user_agent)`. The salt rotates every
day and the previous salt is discarded, so a hash cannot be linked across days or reversed to an IP.
`dedupe_key` = `md5(type | token_id | visitor_hash)`. Its UNIQUE index makes duplicate tracking requests
a no-op at the database level (`INSERT IGNORE`).

### Aggregation
Every 5 minutes (WP-Cron, or `wp yoursiteads aggregate`), `Aggregator` runs, holding a lock:
```sql
INSERT INTO yoursiteads_stats_daily (stat_date, ad_id, placement_id, device, impressions, unique_impressions, clicks)
SELECT DATE(created_at), ad_id, placement_id, device, SUM(type=1), SUM(type=1 AND is_unique), SUM(type=2)
FROM yoursiteads_events WHERE id > :last AND id <= :max GROUP BY 1,2,3,4
ON DUPLICATE KEY UPDATE impressions = impressions + VALUES(impressions), …
```
The high-water mark (`yoursiteads_last_aggregated_event`) advances in the same transaction, so each event is counted exactly once. Only events at least 10 seconds old are picked up, so rows with lower auto-increment IDs that are still being committed are never skipped. Type 3 (invalid clicks) is kept for auditing but never aggregated.
Ad lifetime counters (`yoursiteads_ads.total_impressions/total_clicks`) and the delivery counter cache are
refreshed in the same run. Dashboards read only `yoursiteads_stats_daily`. Before reading, they trigger an
incremental aggregation, which is cheap because it only touches new rows.

## 4. Delivery algorithm

```
candidates = pool(placement)                       // ads assigned to the placement
for ad in candidates:
    reject if ad.status != active
    reject if campaign exists and campaign.status != active
    reject if now outside [start,end] of ad or campaign
    reject if ad/campaign total or daily impression limit reached
    reject if placement.max_width/height set and ad (non-responsive) larger
    reject if device not allowed by placement or ad targeting
    reject if TargetingRules::matches(ad.targeting, context) is false
    reject if visitor frequency cap reached (cookie) or ad already shown on this page
selected = strategy.select(eligible, k = placement.ads_per_slot)
```

Base weight `w = placement override ?? ad.weight`.
If pacing is enabled and the ad (or campaign) has a total limit and an end date,
`w *= clamp(expected_delivered / actual_delivered, 0.5, 1.5)`, which slows ads that are ahead of schedule
and speeds up ads that are behind.

| Strategy | Rule |
|---|---|
| `priority` | Keep the highest-priority tier, then choose by weighted random within that tier. |
| `weighted` | P(ad) = w / Σw. Sampled without replacement for k > 1. |
| `even` | Choose the ad with the fewest impressions in this placement today. Ties are broken randomly. |
| `random` | Uniform. |
| `performance` | Auction-inspired: score = w × (smoothed CTR / placement CTR) × priority/5. With probability ε (exploration, default 0.1), pick uniformly instead. |

Smoothed CTR uses a Bayesian prior: `(clicks + m·p) / (impressions + m)`, where `p` is the placement's average CTR
over 30 days and `m = 100`. New ads therefore start at the average instead of 0 or 100%.

Every decision can be explained: `Engine::explain()` returns each candidate with its rejection reason or
its score and probability. The admin *Delivery simulator* uses it. The `yoursiteads_candidate_weight`,
`yoursiteads_eligible_ads` and `yoursiteads_selected_ads` filters allow customisation.

This is an original, documented algorithm. It does not reproduce any proprietary ad-network system.

## 5. Tracking integrity
- Tokens: `base64url(ad.placement.issued.nonce) . "." . first 22 hex chars of hmac_sha256(secret)`. Forged or modified tokens are rejected.
- Impression tokens are valid for 2 hours in client mode and 7 days in server mode, because the page may be cached.
- Duplicates: the UNIQUE `dedupe_key` index, plus a per-visitor/ad/placement repeat window (default 30 s) that
  stops refresh-spamming from inflating counts.
- Rate limits: impressions/min and clicks/hour per visitor hash.
- Bot filtering: user-agent patterns, empty UA, `navigator.webdriver`, plus a click-to-impression sanity check:
  a click with no prior impression for that token is stored as invalid and excluded.
- Users who can manage ads are excluded by default.

## 6. Security
- Custom capabilities `yoursiteads_manage_ads` and `yoursiteads_view_reports` are granted to administrators on activation.
- All admin REST routes require them in `permission_callback`. WordPress REST nonces handle CSRF for cookie auth.
- Input is validated in the services (`sanitize_*`, `esc_url_raw`, enums, ranges). HTML creatives require
  `unfiltered_html`, otherwise they are filtered with `wp_kses_post`.
- All SQL goes through `Database\Db`, which binds every table name, column name and value with `$wpdb->prepare()` placeholders (`%i`, `%s`, `%d`). Column names additionally come from whitelists.
- Reads are cached in the object cache group `yoursiteads`. Each cache key includes `wp_cache_get_last_changed( 'yoursiteads' )`, and every write through `Db` bumps it, so a cached result is never served after a change. Raw events (tracking, rate limits, duplicate checks) bypass the cache.
- Share tokens are 32 random bytes. Only a SHA-256 hash is stored, and comparison uses `hash_equals`.

## 7. Performance
- `DeliveryIndex` caches active ads, campaigns and placement pools in the object cache or a transient.
  It is invalidated on any write.
- `DeliveryIndex` also caches counters (today/total per ad, per campaign, per placement-ad, 30-day CTR) and
  refreshes them after each aggregation.
- The front-end script is ~4 KB, with a single serve request per page view and batched beacons.
- Admin bundles load only on plugin screens.

## 8. Extensibility (hooks)
See `docs/HOOKS.md`. Key extension points are strategies (`yoursiteads_delivery_strategies`), targeting
dimensions (`yoursiteads_targeting_match`), ad types (`yoursiteads_ad_types`, `yoursiteads_render_ad`), report sections
(`yoursiteads_report_data`) and event listeners (`yoursiteads_event_recorded`).

## 8b. Optimization
`Optimizer` compares each ad's CTR with the rest of its placement (two-proportion z-test, last 30 days, minimum impressions configurable). At |z| ≥ 1.96 it proposes a **placement-scoped** weight override (± step %). It also proposes pausing ads with zero clicks after 4× the minimum, and switching strategy when a placement has a clear winner but ignores weights. Applying a recommendation recomputes it on the server, changes the value and writes `yoursiteads_optimization_log` (old/new value, reason, user). Reverting restores the old value, but only if nobody changed it since.

## 9. Future roadmap fit
| Future feature | Where it plugs in |
|---|---|
| Advertiser self-service | `yoursiteads_advertisers.user_id` plus a new permission callback in `Rest\BaseController` that scopes reads to the linked advertiser. |
| CPC/CPM billing and budgets | `yoursiteads_event_recorded` listener + `meta` JSON on campaigns + a pricing table. |
| AI recommendations | A new provider registered via `yoursiteads_optimization_rules`. |
| Cloud analytics / multi-site | Mirror `yoursiteads_event_recorded` to a remote sink. Stats tables are already per-site. |
| External integrations | Register an ad type via `yoursiteads_ad_types` with its own renderer. |
