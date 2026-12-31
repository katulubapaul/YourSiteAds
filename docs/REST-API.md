# REST API (`/wp-json/yoursiteads/v1`)

Admin endpoints use standard WordPress authentication. In the browser that means a cookie plus the `X-WP-Nonce` header (`wp_rest` nonce). From other systems, use [Application Passwords](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/).

- **Read** endpoints require `yoursiteads_view_reports`. **Write** endpoints require `yoursiteads_manage_ads`. Administrators have both.
- Errors use the WordPress format. Validation errors return `400` with `data.fields` mapping each field to its message.
- Lists accept `page`, `per_page` (0–500, 0 = all), `search`, `orderby`, `order`, and return `X-WP-Total` / `X-WP-TotalPages` headers.
- Dates are site-local `Y-m-d H:i:s` (schedules) or `Y-m-d` (reports).

## Advertisements

| Method & route | Description |
|---|---|
| `GET /ads` | List. Filters: `status` (comma list), `type`, `campaign_id`, `advertiser_id`. |
| `POST /ads` | Create. |
| `GET /ads/{id}` | Read, including `placement_ids` and lifetime `ctr`. |
| `PUT/PATCH /ads/{id}` | Partial update. |
| `DELETE /ads/{id}` | Permanently delete the ad, its statistics and its share links. |
| `POST /ads/{id}/duplicate` | Copy as a draft, including placement assignments. |
| `POST /ads/{id}/status` | `{ "status": "active" \| "paused" \| "draft" \| "archived" }` |
| `POST /ads/bulk` | `{ "ids": [1,2], "action": "activate" \| "pause" \| "archive" \| "delete" \| "duplicate" }` |
| `POST /ads/preview` | Render unsaved ad data as HTML, without tracking. |

Ad fields: `title`, `type` (`image|text|html|responsive`), `status`, `campaign_id`, `advertiser_id`, `description`, `destination_url`, `open_new_tab`, `headline`, `body`, `cta_text`, `display_url`, `html`, `image_id`, `image_url`, `image_tablet_url`, `image_mobile_url`, `alt_text`, `width`, `height`, `priority` (1–10), `weight` (1–100), `start_at`, `end_at`, `daily_impression_limit`, `total_impression_limit`, `frequency_cap`, `targeting`, `notes`, `placement_ids`.

`targeting`:

```json
{
  "devices": ["mobile", "tablet"],
  "visitor": "all | logged_in | logged_out",
  "include": { "home": true, "post_ids": [12], "post_types": ["post"], "categories": [3], "tags": [] },
  "exclude": { "home": false, "post_ids": [], "post_types": [], "categories": [], "tags": [7] },
  "days": [1, 2, 3, 4, 5],
  "hours": { "from": 8, "to": 18 },
  "countries": { "mode": "include | exclude | off", "codes": ["US", "CA"] }
}
```

Example:

```bash
curl -u admin:APP_PASSWORD -X POST https://example.com/wp-json/yoursiteads/v1/ads \
  -H 'Content-Type: application/json' \
  -d '{"title":"Spring sale","type":"text","headline":"40% off","destination_url":"https://shop.example","status":"active","placement_ids":[3]}'
```

## Campaigns and advertisers

`GET|POST /campaigns`, `GET|PUT|DELETE /campaigns/{id}`; and the same routes under `/advertisers`. List items include `ads`, `active_ads`, `impressions`, `clicks` and `ctr`. Advertisers also include `campaigns`. Deleting either detaches its ads; it does not delete them.

Campaign fields: `name`, `advertiser_id`, `status` (`active|paused|archived`), `objective` (`balanced|clicks|impressions`), `start_at`, `end_at`, `daily_impression_limit`, `total_impression_limit`, `notes`.
Advertiser fields: `name`, `contact_name`, `email`, `phone`, `website`, `status` (`active|inactive`), `notes`, `user_id` (reserved for a future self-service portal).

## Placements

| Route | Description |
|---|---|
| `GET|POST /placements`, `GET|PUT|DELETE /placements/{id}` | CRUD. Responses include the pool `ads[]`, `shortcode` and `php` snippets. |
| `POST /placements/{id}/simulate` | Explain delivery for a context `{ device, logged_in, is_home, post_id, post_type, term_ids, country, datetime }`. Returns candidates with `probability` or a `reason`. |

Fields: `name`, `slug`, `location` (`header|before_content|between_content|after_content|sidebar|footer|manual`), `status`, `strategy` (`priority|weighted|even|random|performance`), `ads_per_slot`, `paragraph`, `max_width`, `max_height`, `devices`, `alignment`, `settings` (`post_types`, `singular`, `sidebar_id`, `sidebar_pos`, `css_class`), `pool` (`[{ "ad_id": 1, "weight_override": null }]`).

## Analytics

| Route | Description |
|---|---|
| `GET /analytics` | `from`, `to`, `interval` (`day|week|month`), `ad_id`, `placement_id`, `campaign_id`, `advertiser_id`, `device`. Returns `totals`, `prev_totals`, `changes`, `series`, `ads`, `ranking`, `placements`, `devices`, `campaigns`, `advertisers`. |
| `GET /analytics/compare?ids=1,2,3` | Daily series and totals for up to 6 ads. |
| `GET /dashboard` | Overview payload: counts, today, 30-day totals, series, top ads, recommendations. |

CTR is always `round(clicks / impressions × 100, 2)`. It is `0` when there are no impressions.

## Reports and share links

| Route | Description |
|---|---|
| `GET /reports/{ad|campaign|advertiser}/{id}?from&to` | Report data, plus signed `downloads.html/pdf/csv` URLs that go through `admin-post.php`. |
| `GET /share-links?scope&scope_id` | List links. Tokens are never returned, only a `token_hint`. |
| `POST /share-links` | `{ scope, scope_id, expires_days (0 = never), range_days \| date_from+date_to, label }`. Returns `url` **once**. |
| `POST /share-links/{id}/revoke`, `DELETE /share-links/{id}` | Revoke or delete. |

Public share URL: `https://example.com/?yoursiteads_report=TOKEN` (`&format=pdf` or `&format=csv`).

## Optimization

| Route | Description |
|---|---|
| `GET /optimization` | `recommendations[]` (with `evidence` and optional `action`) and `log[]`. |
| `POST /optimization/apply` | `{ "id": "<recommendation id>" }`. The recommendation is recomputed on the server before it is applied. |
| `POST /optimization/revert/{log_id}` | Revert an applied change. Returns `409` if the value was changed since. |

## Settings and tools

`GET|PUT /settings` (manage capability), `GET /meta` (strategies, locations, sidebars, post types, status), `POST /tools/aggregate`, `POST /tools/retention`, `POST /tools/flush-cache`.

## Public endpoints (no authentication)

| Route | Description |
|---|---|
| `POST /serve` | `{ "slots": [{ "key": "s0", "placement": 3, "ctx": {page context} }, { "key": "s1", "ad": 12 }], "width": 1280, "shown": [ids] }`. Returns `{ device, slots: { s0: { html, ads } } }`. Maximum 20 slots. Responses are `no-store`. |
| `POST /track` | `{ "events": [{ "type": "impression" \| "click", "token": "…" }], "width": 1280, "webdriver": false }`. Returns per-event results: `recorded`, `duplicate`, `bot`, `rate_limited`, `invalid_token`, `expired`, `invalid_click`, … Maximum 50 events. |
| `GET /click/{token}` | Records a click and issues a `302` to the ad's stored destination. Invalid tokens redirect to the home page. |
