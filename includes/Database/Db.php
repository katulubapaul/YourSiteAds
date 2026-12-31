<?php
/**
 * The single gateway for queries on YourSiteAds' own tables.
 *
 * WordPress has no API for a plugin's custom tables, so the plugin must use
 * $wpdb directly. Every such call in the plugin goes through this class, which:
 *
 * - always passes SQL through $wpdb->prepare() with placeholders
 *   (%i for identifiers, %s/%d/%f for values), so callers never interpolate data;
 * - caches read queries in the object cache (group "yoursiteads"). Cache keys
 *   include a "last changed" value that every write bumps, the same pattern
 *   WordPress core uses for posts and terms, so cached results are never stale;
 * - lets callers opt out of caching for data that changes on every request
 *   (raw tracking events, rate limits, duplicate checks).
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Database gateway.
 *
 * Direct database calls in this class are intentional: they only ever target the
 * plugin's own tables (see Tables), are always prepared, and reads are cached.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $sql is a placeholder template; values are bound by $wpdb->prepare().
 * phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- same reason: only prepared templates reach $wpdb.
 */
final class Db {

	public const CACHE_GROUP = 'yoursiteads';

	/**
	 * Bind values to a placeholder template.
	 *
	 * @param string           $sql  SQL with %i, %s, %d or %f placeholders.
	 * @param array<int,mixed> $args Values, in order.
	 */
	public static function prepare( string $sql, array $args = array() ): string {
		global $wpdb;
		if ( ! $args ) {
			return $sql;
		}
		return (string) $wpdb->prepare( $sql, $args );
	}

	/**
	 * Cache key for a prepared query.
	 *
	 * @param string $kind Result kind.
	 * @param string $sql  Prepared SQL.
	 */
	private static function key( string $kind, string $sql ): string {
		return $kind . ':' . md5( $sql ) . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Run a read through the object cache.
	 *
	 * @param string   $kind  Result kind (row, results, col, var).
	 * @param string   $sql   Prepared SQL.
	 * @param bool     $cache Use the cache.
	 * @param callable $run   Runs the query.
	 * @return mixed
	 */
	private static function read( string $kind, string $sql, bool $cache, callable $run ) {
		if ( ! $cache ) {
			return $run( $sql );
		}
		$key   = self::key( $kind, $sql );
		$found = false;
		$value = wp_cache_get( $key, self::CACHE_GROUP, false, $found );
		if ( $found ) {
			return $value;
		}
		$value = $run( $sql );
		wp_cache_set( $key, $value, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $value;
	}

	/**
	 * One row as an associative array.
	 *
	 * @param string           $sql   Template.
	 * @param array<int,mixed> $args  Values.
	 * @param bool             $cache Use the object cache.
	 * @return array<string,mixed>|null
	 */
	public static function row( string $sql, array $args = array(), bool $cache = true ): ?array {
		global $wpdb;
		$row = self::read( 'row', self::prepare( $sql, $args ), $cache, static fn ( $q ) => $wpdb->get_row( $q, ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by read() unless the caller opts out.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * All rows as associative arrays.
	 *
	 * @param string           $sql   Template.
	 * @param array<int,mixed> $args  Values.
	 * @param bool             $cache Use the object cache.
	 * @return array<int,array<string,mixed>>
	 */
	public static function results( string $sql, array $args = array(), bool $cache = true ): array {
		global $wpdb;
		return (array) self::read( 'results', self::prepare( $sql, $args ), $cache, static fn ( $q ) => (array) $wpdb->get_results( $q, ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by read() unless the caller opts out.
	}

	/**
	 * First column of all rows.
	 *
	 * @param string           $sql   Template.
	 * @param array<int,mixed> $args  Values.
	 * @param bool             $cache Use the object cache.
	 * @return array<int,string>
	 */
	public static function col( string $sql, array $args = array(), bool $cache = true ): array {
		global $wpdb;
		return (array) self::read( 'col', self::prepare( $sql, $args ), $cache, static fn ( $q ) => (array) $wpdb->get_col( $q ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by read() unless the caller opts out.
	}

	/**
	 * A single value.
	 *
	 * @param string           $sql   Template.
	 * @param array<int,mixed> $args  Values.
	 * @param bool             $cache Use the object cache.
	 * @return string|null
	 */
	public static function value( string $sql, array $args = array(), bool $cache = true ): ?string {
		global $wpdb;
		$value = self::read( 'var', self::prepare( $sql, $args ), $cache, static fn ( $q ) => $wpdb->get_var( $q ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by read() unless the caller opts out.
		return null === $value ? null : (string) $value;
	}

	/**
	 * A write statement (INSERT ... SELECT, UPDATE ... JOIN, DELETE ... LIMIT).
	 *
	 * @param string           $sql        Template.
	 * @param array<int,mixed> $args       Values.
	 * @param bool             $invalidate Invalidate cached reads. Pass false for writes to the
	 *                                     raw events table, which is never read through the cache.
	 * @return int|false Affected rows, or false on error.
	 */
	public static function execute( string $sql, array $args = array(), bool $invalidate = true ) {
		global $wpdb;
		$result = $wpdb->query( self::prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- writes invalidate the cache below.
		if ( $invalidate ) {
			self::changed();
		}
		return false === $result ? false : (int) $result;
	}

	/**
	 * Insert a row.
	 *
	 * @param string                 $table   Table name (from Tables).
	 * @param array<string,mixed>    $data    Column => value.
	 * @param array<int,string>|null $formats Formats.
	 * @return int Insert ID, or 0 on failure.
	 */
	public static function insert( string $table, array $data, ?array $formats = null ): int {
		global $wpdb;
		$ok = $wpdb->insert( $table, $data, $formats );
		self::changed();
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update rows.
	 *
	 * @param string                 $table        Table.
	 * @param array<string,mixed>    $data         Data.
	 * @param array<string,mixed>    $where        Where.
	 * @param array<int,string>|null $formats      Data formats.
	 * @param array<int,string>|null $where_format Where formats.
	 * @return int|false
	 */
	public static function update( string $table, array $data, array $where, ?array $formats = null, ?array $where_format = null ) {
		global $wpdb;
		$result = $wpdb->update( $table, $data, $where, $formats, $where_format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- writes invalidate the cache below.
		self::changed();
		return $result;
	}

	/**
	 * Delete rows.
	 *
	 * @param string                 $table        Table.
	 * @param array<string,mixed>    $where        Where.
	 * @param array<int,string>|null $where_format Formats.
	 * @return int|false
	 */
	public static function delete( string $table, array $where, ?array $where_format = null ) {
		global $wpdb;
		$result = $wpdb->delete( $table, $where, $where_format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- writes invalidate the cache below.
		self::changed();
		return $result;
	}

	/**
	 * Transaction control.
	 *
	 * @param string $statement START TRANSACTION, COMMIT or ROLLBACK.
	 */
	public static function transaction( string $statement ): void {
		global $wpdb;
		if ( in_array( $statement, array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), true ) ) {
			$wpdb->query( $statement ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, nothing to cache.
			self::changed();
		}
	}

	/**
	 * Drop a plugin table (uninstall only).
	 *
	 * @param string $table Table name from Tables.
	 */
	public static function drop_table( string $table ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own table when the user deletes the plugin with "delete data" enabled.
		$wpdb->query( self::prepare( 'DROP TABLE IF EXISTS %i', array( $table ) ) );
		self::changed();
	}

	/**
	 * Invalidate cached reads (every write calls this).
	 */
	public static function changed(): void {
		wp_cache_set_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Placeholder list for an IN (...) clause.
	 *
	 * @param array<int,mixed> $values Values.
	 * @param string           $format %d or %s.
	 */
	public static function in( array $values, string $format = '%d' ): string {
		return implode( ',', array_fill( 0, max( 1, count( $values ) ), '%d' === $format ? '%d' : '%s' ) );
	}
}
