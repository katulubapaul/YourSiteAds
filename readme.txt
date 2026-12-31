=== YourSiteAds ===
Contributors: katulubapaul
Tags: ads, advertising, banner, ad manager, ad rotation
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your Website. Your Advertisements. Your Analytics. Sell and run your own banner, text and HTML ads with smart rotation, targeting and reports.

== Description ==

YourSiteAds lets you run your own advertising without an ad network. Sell space to local businesses, show sponsors and house ads, or manage affiliate banners. The plugin picks the right ad for each visitor, counts impressions and clicks without collecting personal data, and creates reports you can send to advertisers.

= Advertisements =
* Image banners, text ads, HTML/script ads and responsive ads with separate desktop, tablet and mobile images.
* Draft, activate, pause, archive, duplicate and delete ads, one at a time or in bulk, with a live preview.
* Schedules, daily and total impression limits, and a per-visitor frequency cap.

= Smart delivery =
* Five strategies: highest priority, weighted rotation, even distribution, random, and performance optimized.
* Pacing spreads impression goals evenly over a campaign. The same ad is never shown twice on one page.
* A delivery simulator shows why each ad would or would not be shown.

= Placements =
* Header, before, between or after content, sidebar and footer, added automatically.
* A shortcode, a block, a widget and PHP template tags for manual placement.

= Targeting =
* Posts, pages, post types, categories, tags and the home page.
* Devices, logged-in or logged-out visitors, days and hours, and countries (when your host or CDN provides them).

= Analytics and reports =
* Impressions, unique impressions, clicks and CTR by ad, campaign, advertiser, placement and device, with period comparisons.
* Branded PDF, CSV and printable reports, plus secure share links for advertisers that expire.

= Optimization =
* Recommendations backed by a statistical test that you can apply and undo, with optional automatic optimization.

= Works everywhere =
* Compatible with page caching and CDNs, with a fallback when the REST API is blocked.
* Lightweight front-end script, classic and block themes, multisite, RTL languages, translation-ready, accessible.
* No personal data stored. Integrates with WordPress privacy tools and Site Health.

== Installation ==

1. Go to Plugins → Add New Plugin → Upload Plugin and upload yoursiteads.zip, then activate it.
2. Go to YourSiteAds → Advertisements → Create advertisement. Upload a banner or write a text ad, enter the destination URL, then click Save & activate.
3. Go to YourSiteAds → Placements → New placement, choose a location such as "After content", and add your ad.
4. Visit your site in a private window. Administrators are not counted in statistics.

Manual placement: `[yoursiteads placement="your-slug"]`, `[yoursiteads ad="12"]`, the YourSiteAds block, the YourSiteAds Placement widget, or `<?php yoursiteads_placement( 'your-slug' ); ?>`.

== Frequently Asked Questions ==

= Does it work with caching plugins? =
Yes. Ads are chosen for each visitor after the page loads, so cached pages still show correctly targeted ads. If your cache plugin delays JavaScript, exclude yoursiteads/assets/js/front.js.

= Does it store IP addresses or personal data? =
No. Unique visitors are counted with an anonymous code that changes every day. Suggested privacy-policy text is provided in Settings → Privacy.

= Can advertisers see their results? =
Yes. Create a share link from any ad, campaign or advertiser. It opens a read-only report with PDF and CSV downloads, and it can expire or be revoked.

= My security plugin blocks the REST API. Will ads still load? =
Yes. YourSiteAds switches to admin-ajax.php automatically. You can also force this under Settings → Delivery → Front-end endpoint.

== Screenshots ==

1. Overview dashboard with 30-day results, chart, devices and recommendations.
2. Advertisement editor with live preview for desktop, tablet and mobile.
3. Placement editor with the delivery simulator.
4. Analytics with filters, CTR trend and top and underperforming ads.
5. Branded PDF report for advertisers.
6. Ads on the front end.

== Credits and licences ==

YourSiteAds is © 2026 Katuluba Paul and licensed under the GPLv2 or later.

* Logo, icons, banners and demo ad images: created by Katuluba Paul for this project, GPLv2 or later.
* The admin screens use React and @wordpress/* packages that WordPress itself provides (MIT and GPLv2 or later). No third-party code is bundled.
* PDF reports use the standard Helvetica fonts built into PDF readers. No font files are included.

== Changelog ==

= 1.0.2 =
* All database access now goes through one prepared, cached gateway. Reports and dashboards are faster on sites with a persistent object cache (Redis, Memcached).
* Passes the WordPress.org Plugin Check with no errors or warnings.

= 1.0.1 =
* Links in the plugin header, Documentation page and docs now point to the new repository address, github.com/katulubapaul/YourSiteAds.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.2 =
Faster dashboards with object caching and a cleaner database layer. No settings or data change.

= 1.0.1 =
Updates links to the new repository address. No functional changes.

= 1.0.0 =
First release.
