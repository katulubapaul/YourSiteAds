# Configuration

All settings are under **YourSiteAds → Settings** and stored in the `yoursiteads_settings` option. They can also be changed with `PUT /wp-json/yoursiteads/v1/settings`.

## Delivery

| Setting | Default | Notes |
|---|---|---|
| Delivery mode | Client-side | **Client-side**: the HTML contains empty slots, and one request after page load selects ads per visitor. Works with every page cache and CDN. **Server-side**: ads are chosen while the page is generated. Use it only without full-page caching, because device detection relies on the user agent and cached pages would show the same ads to everyone. |
| Front-end endpoint | REST API | The front-end script and click links use the REST API. If a request fails (for example because a security plugin blocks the REST API for visitors) the script switches to `admin-ajax.php` automatically. Choose **admin-ajax.php (compatibility mode)** to always use it, which also changes click links to `admin-ajax.php?action=yoursiteads_click`. |
| Default strategy | Weighted | Preselected when you create a placement. |
| Pacing | On | For ads or campaigns with a total impression limit **and** start and end dates, delivery speeds up or slows down (×0.5–×1.5) to spread the goal evenly. |
| Frequency capping | On | Enables the per-ad "Frequency cap (per visitor per day)". It uses the `yoursiteads_fc` cookie, which contains only ad IDs and counts. |
| Label | "Advertisement" | Shown above filled slots. Disclosure labels are recommended and in some places legally required. |
| Breakpoints | 768 / 1024 px | Mobile below 768 px, tablet below 1024 px, otherwise desktop. Used for device targeting and responsive creatives. |
| Content post types | post, page | Default for before/between/after content placements. |

## Tracking and fraud protection

| Setting | Default | Notes |
|---|---|---|
| Viewable impressions | On | An impression is counted when ≥ 50% of the ad is visible. When off, an impression is counted as soon as the ad renders. |
| Bot filtering | On | Known crawlers, monitors, headless browsers, HTTP libraries, empty user agents and `navigator.webdriver`. |
| Exclude ad managers | On | Users with `yoursiteads_manage_ads` are not counted. |
| Repeat window | 30 s | The same visitor seeing the same ad in the same placement again within this window is ignored. This stops refresh-spam. |
| Rate limits | 120 impressions/min, 20 clicks/h | Per anonymous visitor hash. |
| Visitor IP source | REMOTE_ADDR | Behind Cloudflare or a reverse proxy, choose the matching header, otherwise all visitors look like one. Only feeds the anonymous hash. |

Other protections that are always on: HMAC-signed tokens, database-level duplicate rejection, and clicks counted only after a matching impression.

## Privacy

| Setting | Default | Notes |
|---|---|---|
| Respect DNT / GPC | Off | When on, visitors who send `DNT: 1` or `Sec-GPC: 1` are not tracked at all. |
| Geographic targeting | Off | Reads `CF-IPCountry`, `CloudFront-Viewer-Country`, `X-Country-Code` or `GEOIP_COUNTRY_CODE`. No IP lookup is made, and the country is never stored. Geo-targeted ads are **not** shown when the country is unknown. |
| Raw event retention | 90 days | Raw events are used for duplicate checks and auditing. Only events that have been aggregated are deleted. |
| Daily statistics retention | 0 (forever) | |
| Delete data on uninstall | Off | When on, deleting the plugin drops all tables and options. |

### What is stored

- `yoursiteads_events`: event type, ad, placement, campaign, device class, a 32-character daily-rotating hash, a duplicate key, a uniqueness flag and a timestamp. No IP address, user agent, URL, referrer, or location.
- `yoursiteads_stats_daily`: aggregated counts.
- Advertiser contact details that you enter yourself.

### Suggested privacy policy text

> This site displays its own advertisements using the YourSiteAds plugin. To count how often ads are seen and clicked, and to filter automated traffic, the plugin computes a temporary anonymous code from your IP address and browser. The code changes every day and cannot be used to identify you, and your IP address is not stored. A cookie named `yoursiteads_fc` may store how many times you have seen each ad today, so the same ad is not shown too often. It expires at midnight.

### WordPress privacy tools

- **Settings → Privacy → Policy Guide** contains suggested text from YourSiteAds.
- **Tools → Export Personal Data / Erase Personal Data** find advertiser records by email address. Erasing clears the contact person, email, phone and notes. The advertiser name and its statistics stay, because they are business records, not visitor data.

## Optimization

| Setting | Default | Notes |
|---|---|---|
| Automatic optimization | Off | Once a day, applies weight recommendations. Each placement/ad pair changes at most once per 7 days. Every change is logged and can be reverted. Pausing ads and switching strategies always need a person to approve them. |
| Minimum impressions | 500 | Per ad and placement, within the 30-day window, before the ad is judged. |
| Adjustment step | 25% | Size of each weight change. |
| Exploration | 10% | Share of views in the performance strategy that is spread evenly across eligible ads. |

## Capabilities

| Capability | Granted to | Allows |
|---|---|---|
| `yoursiteads_manage_ads` | Administrator | Everything, including settings. It implies `yoursiteads_view_reports`. |
| `yoursiteads_view_reports` | Administrator | Read-only access to dashboards, analytics and reports, and creating share links. |

To grant either capability to other roles, use a role editor plugin or the `yoursiteads_grant_capabilities` action (see [HOOKS.md](HOOKS.md)).

## Caching

- **Page caches** (WP Rocket, LiteSpeed, W3TC, WP Super Cache, Cloudflare APO, Varnish): no configuration is needed in client-side mode. Do not cache `/wp-json/yoursiteads/v1/*`. These responses already send `Cache-Control: no-store`.
- **"Delay JavaScript" features**: exclude `yoursiteads/assets/js/front.js` so ads load without waiting for user interaction.
- **Object cache** (Redis/Memcached): used automatically for the delivery index and counters.

## Cron

Aggregation runs every 5 minutes and maintenance (retention plus automatic optimization) daily through WP-Cron. If `DISABLE_WP_CRON` is set, schedule a system cron job:

```cron
*/5 * * * * wp --path=/var/www/html cron event run --due-now >/dev/null 2>&1
```

or call `wp yoursiteads aggregate` directly.
