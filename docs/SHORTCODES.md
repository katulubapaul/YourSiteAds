# Displaying ads: shortcode, block, widget and template tags

Every method below outputs a *slot*. In client-side mode (the default) the slot is an empty `<div>`, and the front-end script fills it with ads chosen for the current visitor. Because of this, you can use the methods on cached pages.

## Shortcode

```text
[yoursiteads placement="sidebar-banner"]
[yoursiteads placement="12" align="left" class="my-ad"]
[yoursiteads ad="34"]
```

| Attribute | Description |
|---|---|
| `placement` | Placement slug or ID. Ads rotate according to the placement's strategy. |
| `ad` | A single ad ID. Status, schedule, limits and targeting still apply. |
| `align` | `left`, `center`, `right` or `none` (defaults to the placement setting). |
| `class` | Extra CSS classes for the slot. |

## Gutenberg block

Insert **YourSiteAds** (category *Widgets*) and choose a placement or a single ad in the sidebar. The block supports left/center/right/wide/full alignment and custom CSS classes. It is rendered on the server.

## Classic widget

**Appearance → Widgets → YourSiteAds Placement.** Choose a placement and an optional title.

## Template tags (themes)

```php
<?php
// Echo a placement (by slug or ID).
if ( function_exists( 'yoursiteads_placement' ) ) {
	yoursiteads_placement( 'header-banner', array( 'align' => 'center' ) );
}

// Get markup instead of echoing it.
$html = yoursiteads_get_placement( 12 );

// A single ad.
yoursiteads_ad( 34 );
$html = yoursiteads_get_ad( 34, array( 'class' => 'my-ad' ) );

// CTR helper: (clicks / impressions) × 100.
echo yoursiteads_ctr( 25, 1000 ); // 2.5
```

Always wrap calls in `function_exists()` so the theme keeps working if the plugin is deactivated.

## Automatic locations

| Location | Hook used | Notes |
|---|---|---|
| Header | `wp_body_open` | Requires a theme that calls `wp_body_open()` (all default themes do). |
| Before content | `the_content` | Main query and loop only; singular by default; post types configurable. |
| Between content | `the_content` | After paragraph *N*. Not shown if the post has fewer paragraphs. |
| After content | `the_content` | As above. |
| Sidebar | `dynamic_sidebar_before/after` | Classic widget areas. With block themes, use the block. |
| Footer | `wp_footer` | |
| Manual | none | Only via shortcode, block, widget or template tag. |

## Markup and CSS

```html
<div class="ysa-slot ysa-slot--after_content ysa-align-center ysa-slot--filled" data-ysa-placement="3">
  <div class="ysa-label">Advertisement</div>
  <div class="ysa-ad ysa-ad--image" data-ysa-ad="12" data-ysa-token="…">
    <a class="ysa-ad__link" href="…/wp-json/yoursiteads/v1/click/…" rel="sponsored noopener noreferrer" target="_blank">
      <img class="ysa-ad__img" src="…" alt="…" width="728" height="90">
    </a>
  </div>
</div>
```

Useful classes: `.ysa-slot--empty` (no eligible ad, hidden), `.ysa-ad--text` with `__headline`, `__body`, `__url`, `__cta`, and `.ysa-ad--html`.

## HTML ads

In HTML creatives, use `{{click_url}}` for links that should go through click tracking:

```html
<a href="{{click_url}}"><img src="https://cdn.example.com/banner.gif" alt="Sale"></a>
```

Other links inside an HTML ad are tracked with a click beacon. Scripts inside HTML ads run (the front-end script re-creates them) only when the ad was saved by a user with the `unfiltered_html` capability.

## JavaScript API

```js
window.YourSiteAds.refresh(); // fill slots that were added to the DOM after page load (infinite scroll, AJAX)
```
