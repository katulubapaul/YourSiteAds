# Compatibility

YourSiteAds is built to work on any standard WordPress site. This page lists what was tested and what to know for unusual setups.

## Tested

| Area | Tested with | How |
|---|---|---|
| PHP | 8.2, 8.3, 8.4 (8.1 in CI and by PHPCompatibility) | Full PHPUnit suite |
| WordPress | 6.5 (minimum) and 7.2 | Full PHPUnit suite |
| Multisite | Network activation, per-site tables, new sites | PHPUnit multisite run |
| Block theme | Twenty Twenty-Five | Browser: header, content, footer placements, clicks |
| Classic theme | Twenty Twenty-One | Browser: header (`wp_body_open`), content, sidebar, widget, footer |
| Permalinks | Plain (`?p=4`) and pretty (`/%postname%/`) | Browser |
| REST API blocked for visitors | `rest_authentication_errors` returning 401 | Browser: ads load and track via admin-ajax fallback |
| Full-page cache | Static copy of the rendered HTML | Browser: ads filled per visitor, impressions recorded |
| Mobile | 390 px viewport | Browser |
| Languages | German, Arabic (RTL) admin | Browser: RTL stylesheet loads; no translation notices |
| Accessibility | axe-core WCAG 2.1 AA | All admin screens and rendered ads: no violations |
| Uninstall | Plugins → Delete with "delete data" on | All tables, options and capabilities removed |
| Coding standards | WordPress Coding Standards, Plugin Check | No errors |

## Themes

- **Header placements** need a theme that calls `wp_body_open()`. All default themes since 2019 do. For older themes, use a *Manual* placement with `yoursiteads_placement()` in `header.php`.
- **Sidebar placements** use classic widget areas. Block themes have none, so use the YourSiteAds block in a template part instead.
- **Content placements** use `the_content` on the main query only, so they never appear in excerpts, feeds, widgets or nested queries.

## Caching and performance plugins

- No exclusions are needed for page caches (WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, Cloudflare, Varnish) in the default client-side mode.
- If a plugin delays JavaScript until user interaction, exclude `yoursiteads/assets/js/front.js`, otherwise ads appear only after the first scroll or tap.
- Never cache `/wp-json/yoursiteads/v1/*` or `admin-ajax.php`. Both send `no-store` headers.

## Security plugins

If the REST API is blocked for logged-out visitors (Wordfence, iThemes/Solid Security, "Disable REST API" and similar), ads switch to `admin-ajax.php` automatically. To make click links independent of the REST API too, set **Settings → Delivery → Front-end endpoint** to *admin-ajax.php*.

## Not supported

- **AMP pages**: AMP does not allow custom JavaScript, so no slots are output on AMP requests.
- **PHP below 8.1**: the plugin shows an admin notice and does not load.
- **Visitors without JavaScript**: in client-side mode they see no ads. Server-side mode works without JavaScript, but then impressions are not tracked.
