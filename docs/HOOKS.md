# Hooks and filters

All hooks use the `yoursiteads_` prefix.

## Delivery

| Filter | Arguments | Purpose |
|---|---|---|
| `yoursiteads_delivery_strategies` | `StrategyInterface[] $list` | Register custom strategies. |
| `yoursiteads_candidate_weight` | `array $candidate, array $ad, array $placement, Context $ctx` | Adjust a candidate (e.g. `weight`) before selection. |
| `yoursiteads_eligible_ads` | `array $eligible, array $placement, Context $ctx` | Add or remove eligible candidates. |
| `yoursiteads_selected_ads` | `array $ads, array $placement, Context $ctx` | Change the final selection. |
| `yoursiteads_targeting_match` | `?string $reason, array $rules, Context $ctx` | Custom targeting: return a reason string to reject. |
| `yoursiteads_page_context` | `array $page` | Change the cache-safe page context embedded in slots. |
| `yoursiteads_visitor_country` | `?string $country` | Provide a country code from your own geolocation source. |
| `yoursiteads_can_render` | `bool $can` | Disable slots on specific requests (e.g. AMP, landing pages). |

### Example: a custom strategy

```php
use YourSiteAds\Delivery\Strategies\AbstractStrategy;

class Newest_First extends AbstractStrategy {
	public function id(): string { return 'newest'; }
	public function label(): string { return 'Newest first'; }
	public function description(): string { return 'Prefers recently created ads.'; }
	protected function score( array $c ): float { return (float) $c['ad_id']; }
}
add_filter( 'yoursiteads_delivery_strategies', function ( $list ) {
	$list[] = new Newest_First();
	return $list;
} );
```

### Example: custom targeting dimension

```php
add_filter( 'yoursiteads_targeting_match', function ( $reason, $rules, $ctx ) {
	if ( ! empty( $rules['members_only'] ) && ! $ctx->logged_in ) {
		return 'members_only';
	}
	return $reason;
}, 10, 3 );
```

## Rendering

| Filter | Arguments | Purpose |
|---|---|---|
| `yoursiteads_ad_types` | `array $types` | Register ad types (`type => label`). |
| `yoursiteads_render_ad_type_{type}` | `string $html, array $ad, string $href, ?string $token` | Render a custom ad type. |
| `yoursiteads_render_ad` | `string $html, array $ad, ?string $token` | Change the final markup of an ad. |
| `yoursiteads_click_destination` | `string $url, string $token` | Change the redirect target, e.g. to append UTM parameters. |

```php
add_filter( 'yoursiteads_click_destination', fn ( $url ) => add_query_arg( 'utm_source', 'mysite', $url ) );
```

## Tracking and analytics

| Hook | Arguments | Purpose |
|---|---|---|
| `yoursiteads_event_recorded` (action) | `int $type, array $token, array $ad` | Fires for every valid impression (1) or click (2). Use it for billing (CPM/CPC) or external analytics. |
| `yoursiteads_is_bot` (filter) | `bool $is_bot, string $ua` | Extend bot detection. |
| `yoursiteads_visitor_ip` (filter) | `string $ip` | IP used only for the anonymous daily hash. |
| `yoursiteads_aggregated` (action) | `int $count` | After new events are aggregated. |
| `yoursiteads_aggregation_settle_seconds` (filter) | `int $seconds` (10) | Minimum event age before aggregation. |
| `yoursiteads_aggregation_use_transaction` (filter) | `bool` | Wrap aggregation batches in a transaction. |
| `yoursiteads_retention_completed` (action) | `array $pruned` | After the retention job. |

## Reports and optimization

| Hook | Arguments | Purpose |
|---|---|---|
| `yoursiteads_report_data` (filter) | `array $data, string $scope, int $id` | Add or change report sections. |
| `yoursiteads_optimization_rules` (filter) | `array $recommendations` | Add recommendations, for example from an AI provider. Recommendations with an `action` can be applied. |
| `yoursiteads_optimization_applied` (action) | `array $log_entry` | After an optimization is applied or reverted. |

## Lifecycle

| Action | Arguments |
|---|---|
| `yoursiteads_loaded` | `Plugin $plugin` |
| `yoursiteads_upgraded` | `string $db_version` |
| `yoursiteads_grant_capabilities` | (none). Grant `yoursiteads_manage_ads` / `yoursiteads_view_reports` to other roles here. |
| `yoursiteads_ad_saved` | `array $ad, bool $created` |
| `yoursiteads_ad_deleted` | `int $id, array $ad` |
| `yoursiteads_campaign_saved` / `yoursiteads_campaign_deleted` | `array $campaign, bool $created` / `int $id` |
| `yoursiteads_advertiser_saved` / `yoursiteads_advertiser_deleted` | `array $advertiser, bool $created` / `int $id` |
| `yoursiteads_placement_saved` / `yoursiteads_placement_deleted` | `array $placement, bool $created` / `int $id` |
| `yoursiteads_settings_updated` | `array $settings` |
| `yoursiteads_validate_ad` (filter) | `array $data, ?array $existing`. Change sanitized ad data before it is saved. |

### Example: let editors view reports

```php
add_action( 'yoursiteads_grant_capabilities', function () {
	get_role( 'editor' )?->add_cap( 'yoursiteads_view_reports' );
} );
```

Capabilities are granted on activation. Deactivate and reactivate the plugin, or call `add_cap()` once, to apply the change.
