<?php
/**
 * Database schema definitions (dbDelta compatible).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and drops plugin tables.
 */
final class Schema {

	/**
	 * Create or upgrade all tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		foreach ( self::definitions() as $sql ) {
			dbDelta( str_replace( '{charset}', $charset, $sql ) );
		}
	}

	/**
	 * Drop all tables. Used by uninstall only.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( Tables::all() as $table ) {
			$name = Tables::name( $table );
			$wpdb->query( "DROP TABLE IF EXISTS `{$name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * CREATE TABLE statements. dbDelta requires two spaces after PRIMARY KEY
	 * and one field per line.
	 *
	 * @return string[]
	 */
	public static function definitions(): array {
		$ads           = Tables::ads();
		$campaigns     = Tables::campaigns();
		$advertisers   = Tables::advertisers();
		$placements    = Tables::placements();
		$placement_ads = Tables::placement_ads();
		$events        = Tables::events();
		$stats         = Tables::stats_daily();
		$share         = Tables::share_links();
		$opt           = Tables::opt_log();

		return array(
			"CREATE TABLE {$ads} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
title varchar(255) NOT NULL DEFAULT '',
type varchar(20) NOT NULL DEFAULT 'image',
status varchar(20) NOT NULL DEFAULT 'draft',
campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
advertiser_id bigint(20) unsigned NOT NULL DEFAULT 0,
description text NULL,
destination_url varchar(2048) NOT NULL DEFAULT '',
open_new_tab tinyint(1) NOT NULL DEFAULT 1,
headline varchar(255) NOT NULL DEFAULT '',
body text NULL,
cta_text varchar(100) NOT NULL DEFAULT '',
display_url varchar(255) NOT NULL DEFAULT '',
html longtext NULL,
image_id bigint(20) unsigned NOT NULL DEFAULT 0,
image_url varchar(2048) NOT NULL DEFAULT '',
image_tablet_url varchar(2048) NOT NULL DEFAULT '',
image_mobile_url varchar(2048) NOT NULL DEFAULT '',
alt_text varchar(255) NOT NULL DEFAULT '',
width smallint(5) unsigned NOT NULL DEFAULT 0,
height smallint(5) unsigned NOT NULL DEFAULT 0,
priority tinyint(3) unsigned NOT NULL DEFAULT 5,
weight smallint(5) unsigned NOT NULL DEFAULT 10,
start_at datetime NULL DEFAULT NULL,
end_at datetime NULL DEFAULT NULL,
daily_impression_limit bigint(20) unsigned NOT NULL DEFAULT 0,
total_impression_limit bigint(20) unsigned NOT NULL DEFAULT 0,
frequency_cap smallint(5) unsigned NOT NULL DEFAULT 0,
targeting longtext NULL,
notes text NULL,
total_impressions bigint(20) unsigned NOT NULL DEFAULT 0,
total_clicks bigint(20) unsigned NOT NULL DEFAULT 0,
is_demo tinyint(1) NOT NULL DEFAULT 0,
meta longtext NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status (status),
KEY campaign_id (campaign_id),
KEY advertiser_id (advertiser_id)
) {charset};",

			"CREATE TABLE {$campaigns} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(255) NOT NULL DEFAULT '',
advertiser_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
objective varchar(20) NOT NULL DEFAULT 'balanced',
start_at datetime NULL DEFAULT NULL,
end_at datetime NULL DEFAULT NULL,
daily_impression_limit bigint(20) unsigned NOT NULL DEFAULT 0,
total_impression_limit bigint(20) unsigned NOT NULL DEFAULT 0,
notes text NULL,
is_demo tinyint(1) NOT NULL DEFAULT 0,
meta longtext NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status (status),
KEY advertiser_id (advertiser_id)
) {charset};",

			"CREATE TABLE {$advertisers} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(255) NOT NULL DEFAULT '',
contact_name varchar(255) NOT NULL DEFAULT '',
email varchar(255) NOT NULL DEFAULT '',
phone varchar(50) NOT NULL DEFAULT '',
website varchar(2048) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'active',
notes text NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
is_demo tinyint(1) NOT NULL DEFAULT 0,
meta longtext NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status (status),
KEY user_id (user_id)
) {charset};",

			"CREATE TABLE {$placements} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(255) NOT NULL DEFAULT '',
slug varchar(100) NOT NULL DEFAULT '',
location varchar(30) NOT NULL DEFAULT 'manual',
status varchar(20) NOT NULL DEFAULT 'active',
strategy varchar(30) NOT NULL DEFAULT 'weighted',
ads_per_slot tinyint(3) unsigned NOT NULL DEFAULT 1,
paragraph smallint(5) unsigned NOT NULL DEFAULT 3,
max_width smallint(5) unsigned NOT NULL DEFAULT 0,
max_height smallint(5) unsigned NOT NULL DEFAULT 0,
devices varchar(50) NOT NULL DEFAULT '',
alignment varchar(10) NOT NULL DEFAULT 'center',
settings longtext NULL,
is_demo tinyint(1) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY location (location)
) {charset};",

			"CREATE TABLE {$placement_ads} (
placement_id bigint(20) unsigned NOT NULL,
ad_id bigint(20) unsigned NOT NULL,
weight_override smallint(5) unsigned NULL DEFAULT NULL,
PRIMARY KEY  (placement_id,ad_id),
KEY ad_id (ad_id)
) {charset};",

			"CREATE TABLE {$events} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
type tinyint(3) unsigned NOT NULL,
ad_id bigint(20) unsigned NOT NULL,
placement_id bigint(20) unsigned NOT NULL DEFAULT 0,
campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
device tinyint(3) unsigned NOT NULL DEFAULT 0,
visitor_hash char(32) NOT NULL DEFAULT '',
dedupe_key char(32) NOT NULL,
is_unique tinyint(1) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY dedupe_key (dedupe_key),
KEY visitor_ad (visitor_hash,ad_id,created_at),
KEY created_at (created_at)
) {charset};",

			"CREATE TABLE {$stats} (
stat_date date NOT NULL,
ad_id bigint(20) unsigned NOT NULL,
placement_id bigint(20) unsigned NOT NULL DEFAULT 0,
device tinyint(3) unsigned NOT NULL DEFAULT 0,
impressions bigint(20) unsigned NOT NULL DEFAULT 0,
unique_impressions bigint(20) unsigned NOT NULL DEFAULT 0,
clicks bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (stat_date,ad_id,placement_id,device),
KEY ad_date (ad_id,stat_date),
KEY placement_date (placement_id,stat_date)
) {charset};",

			"CREATE TABLE {$share} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
token_hash char(64) NOT NULL,
token_hint varchar(12) NOT NULL DEFAULT '',
scope varchar(20) NOT NULL DEFAULT 'ad',
scope_id bigint(20) unsigned NOT NULL,
range_days smallint(5) unsigned NOT NULL DEFAULT 30,
date_from date NULL DEFAULT NULL,
date_to date NULL DEFAULT NULL,
label varchar(255) NOT NULL DEFAULT '',
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
expires_at datetime NULL DEFAULT NULL,
revoked_at datetime NULL DEFAULT NULL,
last_viewed_at datetime NULL DEFAULT NULL,
views bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY scope (scope,scope_id)
) {charset};",

			"CREATE TABLE {$opt} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ad_id bigint(20) unsigned NOT NULL,
placement_id bigint(20) unsigned NOT NULL DEFAULT 0,
field varchar(30) NOT NULL,
old_value varchar(100) NOT NULL DEFAULT '',
new_value varchar(100) NOT NULL DEFAULT '',
reason text NULL,
rule varchar(50) NOT NULL DEFAULT '',
applied_by bigint(20) unsigned NOT NULL DEFAULT 0,
is_automatic tinyint(1) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
reverted_at datetime NULL DEFAULT NULL,
reverted_by bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY ad_id (ad_id),
KEY created_at (created_at)
) {charset};",
		);
	}
}
