# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 1.x | ✅ |

## Reporting a vulnerability

Please **do not** open a public issue for security problems.

Report vulnerabilities privately through [GitHub Security Advisories](https://github.com/katulubapaul/YourWordpressAds/security/advisories/new). Include:

- the affected version and component (for example "REST /track" or "share links"),
- steps to reproduce or a proof of concept,
- the impact you expect.

You will receive an acknowledgement within 5 working days. Confirmed issues are fixed in a patch release, and you will be credited in the changelog unless you prefer otherwise.

## Security design

- **Capabilities:** `yoursiteads_manage_ads` (write) and `yoursiteads_view_reports` (read) are granted to administrators. Every admin REST route checks them.
- **CSRF:** admin REST calls use WordPress REST nonces. Report downloads via `admin-post.php` use `check_admin_referer()`.
- **SQL injection:** all queries use `$wpdb->prepare()` or `$wpdb->insert/update`. Sort and filter columns are whitelisted.
- **XSS:** all output is escaped. HTML creatives are stored unfiltered only for users with `unfiltered_html`, otherwise they pass through `wp_kses_post()`.
- **Tracking integrity:** impressions and clicks require HMAC-signed tokens. A unique index rejects duplicates. Rate limits, bot filtering and a click-requires-impression rule also apply.
- **Open redirects:** the click endpoint only redirects to the destination stored for the ad in the signed token.
- **Share links:** 256-bit random tokens. Only SHA-256 hashes are stored. Links can expire and be revoked, and shared pages send `noindex` and `no-referrer`.
- **CSV exports** neutralise spreadsheet formula injection.
- **Privacy:** no IP addresses, user agents or personal data about visitors are stored.
