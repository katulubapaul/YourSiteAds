# YourWordpressAd: Product Requirements Document

**Positioning:** Your Website. Your Advertisements. Your Analytics.

## 1. Problem

WordPress site owners who sell or run their own advertising (sponsors, house ads,
affiliate banners, local businesses) usually choose between third-party ad
networks, which take control and revenue share, and simple "banner widget"
plugins, which have no delivery logic or trustworthy analytics. YourWordpressAd
fills the gap: a self-hosted ad server for WordPress with transparent delivery,
targeting, privacy-respecting tracking, and reporting.

## 2. Users

| Persona | Needs |
|---|---|
| Beginner site owner | Upload a banner, pick "after content", see clicks. No jargon. |
| Experienced administrator | Campaigns, limits, targeting, strategies, optimization, exports. |
| Advertiser (indirect, v1) | Receives a shareable or PDF report. A self-service portal comes later. |
| Developer | Hooks, filters, REST API, template functions, WP-CLI. |

## 3. Scope of v1.0

### 3.1 Advertisements
- Types: **image**, **text**, **HTML**, **responsive** (separate desktop, tablet and mobile creatives).
- Lifecycle: draft → active ⇄ paused → archived, plus duplicate and permanent delete.
- Fields: title, advertiser, campaign, destination URL, description, headline/body/CTA (text ads),
  creatives, size, priority (1–10), weight (1–100), start/end date, daily and total impression limits,
  per-visitor daily frequency cap, targeting rules, notes.
- A live preview in the editor and a per-ad performance dashboard and report.

### 3.2 Campaigns and advertisers
- A campaign groups ads and has its own status, schedule, objective (clicks / impressions / balanced)
  and daily/total impression limits that apply to all of its ads combined.
- An advertiser groups campaigns and ads and has contact details. `user_id` is reserved for a future
  advertiser-facing dashboard.

### 3.3 Placements
- Automatic locations: header (`wp_body_open`), footer (`wp_footer`), sidebar (before/after a chosen sidebar),
  before content, after content, between content (after paragraph *N*).
- Manual locations: shortcode, Gutenberg block, classic widget, PHP template function.
- Each placement has a delivery strategy, number of ads to show, optional maximum size,
  device visibility and an ad pool with optional per-placement weight overrides.

### 3.4 Delivery engine
Strategies: highest priority, weighted rotation, even distribution, random, performance-based.
Filters: status, schedules, limits, targeting, device, dimensions, frequency cap, de-duplication
across slots on the same page. Pacing is optional. A delivery simulator explains every decision.

### 3.5 Targeting
Content (home page, posts/pages, post types, categories, tags; include and exclude lists),
devices, logged-in state, days of week and hours, and countries (only when the hosting stack supplies a
country header). Dimensions combine with AND; content inclusion rules combine with OR.

### 3.6 Analytics
Impressions, unique impressions (per day, using a salted hash that rotates daily), clicks, CTR,
by ad, campaign, advertiser, placement, device and day/week/month. Charts, top and underperforming
ads, comparison, date-range filters.

### 3.7 Reports
Per-ad (and per-campaign and per-advertiser) reports as HTML (print-friendly), PDF and CSV.
Shareable links use random tokens. Only a hash of each token is stored, and links have an
expiry date and can be revoked.

### 3.8 Optimization
Recommendations derived from statistically tested CTR comparisons within each placement. One-click
apply and revert, with a full audit log. Optional automatic optimization, off by default.

## 4. Non-functional requirements
- PHP 8.1+, WordPress 6.5+, MySQL 5.7+/MariaDB 10.3+.
- No admin assets on the front end. The front-end script is under 5 KB gzipped, has no dependencies,
  and is enqueued only when a slot renders.
- Works with full-page caching (client-side delivery mode, the default).
- Raw events go to an append-only table. Background aggregation into a daily table
  feeds all dashboards. Retention is configurable.
- No PII is stored. IP addresses are never stored, and no precise location is collected.
- Security: capabilities, nonces, sanitization, escaping, prepared statements, signed tracking tokens,
  rate limits, bot filtering.

## 5. Out of scope for v1 (but the architecture allows it)
Advertiser self-service, billing and budgets, CPC/CPM pricing, multi-site management, marketplace,
external ad network integrations, AI recommendations, cloud analytics. See `ARCHITECTURE.md` §9.

## 6. Success criteria
- Every admin screen performs real work against the REST API.
- The automated test suite passes.
- The ZIP built by `bin/build-zip.sh` installs through *Plugins → Add New → Upload*.
