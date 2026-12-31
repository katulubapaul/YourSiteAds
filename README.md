# YourWordpressAd

**Your Website. Your Advertisements. Your Analytics.**

YourWordpressAd is an open-source advertising management plugin for WordPress. It lets site owners run their own ads (sponsors, house ads, affiliates, local businesses) with automatic selection, targeting, privacy-respecting tracking, analytics, and reports, without a third-party ad network.

- **Ads**: image, text, HTML/script and responsive (separate desktop/tablet/mobile creatives). Draft, activate, pause, archive, duplicate, delete, and preview live.
- **Delivery engine**: five strategies (highest priority, weighted, even, random, performance-optimized), plus schedules, daily/total impression limits, frequency caps, pacing, size fitting and no repeats on a page. A *delivery simulator* shows the probability of each ad and the reason any ad was rejected.
- **Placements**: header, footer, sidebar, before/after/between content, shortcode, Gutenberg block, widget and PHP template tags.
- **Targeting**: posts/pages, post types, categories, tags, home page, device, logged-in state, days and hours, and country (when your host or CDN provides it).
- **Analytics**: impressions, unique impressions, clicks and CTR by ad, campaign, advertiser, placement, device and day/week/month, with comparisons and rankings.
- **Reports**: branded PDF, CSV and print-friendly HTML for every ad, campaign and advertiser. Share links are secure and expire.
- **Optimization**: recommendations backed by statistical tests, which you can apply with one click and revert later. Automatic optimization is optional.
- **Advertisers and campaigns**: optional grouping, shared schedules and limits.
- **Built for real sites**: compatible with page caching, a ~4 KB front-end script, background aggregation, retention policies, bot filtering and rate limits. No PII is stored.

## Requirements

- WordPress 6.5 or newer (tested up to 7.2)
- PHP 8.1 or newer
- MySQL 5.7+ or MariaDB 10.3+

## Installation

1. Download `yourwordpressad-<version>.zip` from the [releases](https://github.com/katulubapaul/YourWordpressAds/releases) page or build it yourself (see below).
2. In WordPress go to **Plugins → Add New → Upload Plugin**, choose the ZIP and click **Install Now**.
3. Activate **YourWordpressAd**. A new **YourWordpressAd** menu appears in the admin.

### Quick start

1. **YourWordpressAd → Advertisements → Create advertisement.** Pick a type, upload a banner or write a text ad, and enter the destination URL.
2. **Placements → New placement.** Choose *After content* (or any other location) and add your ad.
3. Click **Save & activate** on the ad, then visit a post in a private window. Ad managers are excluded from statistics by default.
4. Watch the numbers arrive on **Overview** and **Analytics**. Statistics are aggregated every 5 minutes, and dashboards refresh them when opened.

To display ads manually:

```text
[yourwordpressad placement="sidebar-banner"]
[yourwordpressad ad="12"]
```

```php
<?php if ( function_exists( 'ywa_placement' ) ) { ywa_placement( 'sidebar-banner' ); } ?>
```

Or insert the **YourWordpressAd** block or the **YourWordpressAd Placement** widget.

## Documentation

| Topic | File |
|---|---|
| Product requirements | [docs/PRD.md](docs/PRD.md) |
| Architecture, database schema, delivery algorithm | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Configuration and settings | [docs/CONFIGURATION.md](docs/CONFIGURATION.md) |
| Shortcodes, block, widget, template tags | [docs/SHORTCODES.md](docs/SHORTCODES.md) |
| Hooks and filters | [docs/HOOKS.md](docs/HOOKS.md) |
| REST API | [docs/REST-API.md](docs/REST-API.md) |
| Compatibility (themes, caching, hosts, multisite, languages) | [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md) |
| Development, testing, packaging | [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) |
| Roadmap and milestones | [docs/ROADMAP.md](docs/ROADMAP.md) |

## Privacy

YourWordpressAd does not store IP addresses, user agents, precise locations, or personal data about visitors. To count unique visitors it uses a salted hash that rotates daily, and the previous day's salt is discarded. The optional frequency-cap cookie `ywa_fc` contains only ad IDs and counts for the current day. Country targeting reads a country code that your CDN or host already supplies and never looks up IP addresses. See [docs/CONFIGURATION.md](docs/CONFIGURATION.md#privacy) for retention settings and text you can add to your privacy policy.

## Development

```bash
composer install && npm install
npm run build                  # builds build/ (admin app + block)
bin/install-wp-tests.sh wp_tests root root 127.0.0.1 latest
composer test                  # PHPUnit integration suite
npm run package                # creates dist/yourwordpressad-<version>.zip
```

Full instructions are in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md). Contributions are welcome; please read [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## License

YourWordpressAd is free software, licensed under the [GNU General Public License v2.0 or later](LICENSE).

The delivery engine is an original, documented algorithm. It is inspired by public descriptions of how ad auctions combine bids and quality, and it does not implement or claim to implement any proprietary Google algorithm.
