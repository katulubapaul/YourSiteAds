<p align="center">
  <img src="assets/images/logo.svg" alt="YourSiteAds" width="420">
</p>

<p align="center"><strong>Your Website. Your Advertisements. Your Analytics.</strong></p>

<p align="center">
  <a href="https://github.com/katulubapaul/YourWordpressAds/releases/latest">Download</a> ·
  <a href="#how-to-use-it">How to use it</a> ·
  <a href="docs/">Documentation</a> ·
  <a href="LICENSE">GPL-2.0-or-later</a>
</p>

---

**YourSiteAds** is a free, open-source WordPress plugin for running your own advertising. Sell banner space to local businesses, show sponsors and house ads, or manage affiliate banners. The plugin decides which ad to show to each visitor, counts impressions and clicks without collecting personal data, and produces reports you can send to advertisers. You don't need Google AdSense or any other ad network, and you keep 100% of what you earn.

Created by **Katuluba Paul**.

![YourSiteAds dashboard](.wordpress-org/screenshot-1.png)

## Features

**Advertisements**
- Image banners, text ads, HTML/script ads, and responsive ads with separate desktop, tablet and mobile images.
- Draft, activate, pause, archive, duplicate and delete ads, one at a time or in bulk.
- A live preview while editing, switchable between desktop, tablet and mobile.
- Schedules (start and end date), daily and total impression limits, and a per-visitor daily frequency cap.

**Smart delivery**
- Five strategies per placement: **highest priority**, **weighted rotation**, **even distribution**, **random**, and **performance optimized** (ads with a better click-through rate are shown more often, while weaker ads keep getting a little traffic so they can be tested).
- Pacing spreads an impression goal evenly over a campaign.
- The same ad never appears twice on one page.
- A **delivery simulator** shows the chance of each ad being picked for a given visitor, and the exact reason when an ad is skipped.

**Placements**
- Automatic positions: header, before content, between paragraphs, after content, sidebar and footer.
- Manual positions: the `[yoursiteads]` shortcode, a block for the block editor, a classic widget, or PHP template tags.
- Each placement can have its own maximum size and be limited to certain devices.

**Targeting**
- Specific posts and pages, post types, categories, tags and the home page, with include and exclude lists.
- Desktop, tablet and mobile; logged-in or logged-out visitors; days of the week and hours of the day.
- Countries, when your host or CDN (for example Cloudflare) provides the visitor's country.

**Analytics**
- Impressions, unique impressions, clicks and CTR (clicks ÷ impressions × 100).
- Breakdowns by ad, campaign, advertiser, placement, device, and day, week or month, compared with the previous period.
- Charts, top and underperforming ads, side-by-side comparison of up to six ads, and CSV export.
- Bots, duplicate requests and rapid page refreshes are filtered out, so numbers aren't inflated.

**Reports for advertisers**
- A branded PDF, a CSV file and a print-friendly page for every ad, campaign and advertiser.
- Secure share links that give an advertiser read-only access without a WordPress account. Links can expire and be revoked.

**Optimization**
- Recommendations backed by a statistical test, for example "give this ad more delivery in the sidebar". Apply each one with one click and undo it later.
- Optional automatic optimization, which is off by default. Every change is logged.

**Built for every WordPress site**
- Works with page caching and CDNs without extra configuration.
- Falls back automatically when a security plugin blocks the WordPress REST API.
- The front-end script is about 3 KB with no dependencies, and admin files never load on your public pages.
- Classic and block themes, multisite, right-to-left languages, ready for translation, and accessible (WCAG 2.1 AA).
- Integrates with WordPress's privacy tools and Site Health screen.

## Requirements

- WordPress 6.5 or newer (tested up to 7.2)
- PHP 8.1 or newer
- MySQL 5.7+ or MariaDB 10.3+

## Installation

1. Download **`yoursiteads-1.0.0.zip`** from the [latest release](https://github.com/katulubapaul/YourWordpressAds/releases/latest). Don't unzip it.
2. In your WordPress admin go to **Plugins → Add New Plugin → Upload Plugin**.
3. Choose the ZIP file, click **Install Now**, then **Activate Plugin**.
4. A new **YourSiteAds** menu appears in the admin sidebar.

## How to use it

### 1. Create an advertisement
Go to **YourSiteAds → Advertisements → Create advertisement**.
- Enter a title, then pick a type: **Image / banner**, **Text**, **HTML / script** or **Responsive**.
- Upload the banner from your Media Library (or write the text), and enter the **destination URL** the ad should open.
- Optional: choose an advertiser and campaign, set start and end dates, impression limits and targeting.
- Watch the live preview on the right, then click **Save & activate**.

### 2. Choose where it appears
Go to **YourSiteAds → Placements → New placement**.
- Choose a location, such as **After content**.
- Add your ad (or several ads that should rotate) under **Ads in this placement**.
- Pick a delivery strategy. **Weighted rotation** is a good default.
- Click **Save placement**. Ads now appear on your site.

To place ads somewhere specific instead, choose the **Manual** location and use any of these:

```text
[yoursiteads placement="sidebar-banner"]   ← in a post, page or text widget
[yoursiteads ad="12"]                      ← one specific ad
```

```php
<?php if ( function_exists( 'yoursiteads_placement' ) ) { yoursiteads_placement( 'sidebar-banner' ); } ?>
```

You can also add the **YourSiteAds** block in the block editor, or the **YourSiteAds Placement** widget under **Appearance → Widgets**.

### 3. Watch the results
- **Overview** shows the last 30 days at a glance.
- **Analytics** lets you filter by date, device, placement, campaign or advertiser.
- Statistics update every five minutes, and immediately when you open a dashboard.
- You don't count: by default, administrators are excluded from statistics. Check your ads in a private browser window.

### 4. Send a report to an advertiser
Open an ad, campaign or advertiser (or go to **Reports**), choose a period, then click **Download PDF**, **Download CSV**, or **Create share link** to send a secure read-only link that expires.

### 5. Improve performance
**Optimization** lists changes that the data supports, with the numbers behind each one. Click **Apply** to accept a change and **Revert** to undo it.

### Tips
- Using a caching plugin? Nothing to configure. If it has a "delay JavaScript" feature, exclude `yoursiteads/assets/js/front.js` so ads appear right away.
- Testing locally? `wp yoursiteads seed --yes` creates clearly labelled `[Demo]` data, and `wp yoursiteads unseed` removes it.

## Privacy

YourSiteAds does not store IP addresses, browser details, locations or any other personal data about visitors. To count unique visitors it uses an anonymous code that changes every day. A small cookie, `yoursiteads_fc`, may count how often each ad was seen today, so the same ad isn't shown too often. It contains no identifier and expires at midnight. Suggested privacy-policy text is added to **Settings → Privacy → Policy Guide**. See [docs/CONFIGURATION.md](docs/CONFIGURATION.md#privacy).

## Documentation

| Topic | File |
|---|---|
| Configuration and settings | [docs/CONFIGURATION.md](docs/CONFIGURATION.md) |
| Shortcodes, block, widget, template tags | [docs/SHORTCODES.md](docs/SHORTCODES.md) |
| Compatibility (themes, caching, hosts, multisite, languages) | [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md) |
| Hooks and filters for developers | [docs/HOOKS.md](docs/HOOKS.md) |
| REST API | [docs/REST-API.md](docs/REST-API.md) |
| Architecture, database schema, delivery algorithm | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Development, testing, packaging | [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) |
| Product requirements and roadmap | [docs/PRD.md](docs/PRD.md), [docs/ROADMAP.md](docs/ROADMAP.md) |

## Development

```bash
composer install && npm install
npm run build                 # build the admin app and block into build/
bin/install-wp-tests.sh wp_tests root root 127.0.0.1 latest
composer test                 # PHPUnit integration tests
npm run package               # dist/yoursiteads-<version>.zip
```

Contributions are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md), and report security issues privately as described in [SECURITY.md](SECURITY.md).

## License

Copyright © 2026 Katuluba Paul.

YourSiteAds is free software: you can redistribute it and/or modify it under the terms of the **GNU General Public License, version 2 or (at your option) any later version**, the same licence as WordPress itself. It comes **without any warranty**. See [LICENSE](LICENSE) for the full text and [CREDITS.md](CREDITS.md) for third-party components and artwork.

The YourSiteAds name and logo identify this project. You may use them to refer to the plugin, but forks should use their own name and logo to avoid confusion.

The delivery engine is an original, documented algorithm. It is inspired by public descriptions of how ad auctions combine bids and quality, and it does not implement or claim to implement any proprietary Google algorithm.
