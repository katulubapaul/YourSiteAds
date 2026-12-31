# Credits and licences

**YourSiteAds** © 2026 Katuluba Paul. Licensed under the GNU General Public License v2.0 or later ([LICENSE](LICENSE)).

## Artwork

| Files | Author | Licence |
|---|---|---|
| `assets/images/logo.svg`, `icon.svg`, `menu-icon.svg`, `.wordpress-org/*` (logo, icons, banners) | Katuluba Paul, created for this project | GPL-2.0-or-later |
| `assets/images/demo-*.svg` (demo ad creatives) | Katuluba Paul, created for this project | GPL-2.0-or-later |

## Software shipped in the plugin ZIP

The plugin's PHP and front-end JavaScript have no third-party runtime dependencies. The admin app in `build/` is compiled from `src/`. At runtime it uses React and `@wordpress/*` packages (components, element, i18n, api-fetch, url, blocks, block-editor) that **WordPress itself provides**, so they are not bundled.

| Component | Licence | Notes |
|---|---|---|
| WordPress packages (`@wordpress/*`) | GPL-2.0-or-later | Loaded from WordPress core. |
| React | MIT (GPL-compatible) | Loaded from WordPress core. |

The PDF generator (`includes/Reports/Pdf/PdfDocument.php`) is original code. It uses the PDF standard Helvetica fonts, which PDF readers provide, so no font files are embedded.

## Development tools (not shipped)

PHPUnit (BSD-3-Clause), Yoast PHPUnit Polyfills (BSD-3-Clause), PHP_CodeSniffer (BSD-3-Clause), WordPress Coding Standards (MIT), PHPCompatibility (LGPL-3.0), `@wordpress/scripts` (GPL-2.0-or-later). These are used only to build and test the plugin and are excluded from the release ZIP.
