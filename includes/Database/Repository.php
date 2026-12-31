<?php
/**
 * Base repository with whitelisted columns and typed hydration.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Database;

use YourWordpressAd\Core\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Generic CRUD over a custom table.
 */
abstract class Repository {

	/**
	 * Column => type map. Types: int, string, bool, json, datetime, nullable_int.
	 *
	 * @return array<string,string>
	 */
	abstract protected function columns(): array;

	/**
	 * Prefixed table name.
	 */
	abstract public function table(): string;

	/**
	 * Columns that can be used for sorting.
	 *
	 * @return string[]
	 */
	protected function sortable(): array {
		return array( 'id', 'created_at', 'updated_at' );
	}

	/**
	 * Columns usable as text search targets.
	 *
	 * @return string[]
	 */
	protected function searchable(): array {
		return array();
	}

	/**
	 * Find by ID.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Find many by IDs.
	 *
	 * @param int[] $ids IDs.
	 * @return array<int,array<string,mixed>> Keyed by ID.
	 */
	public function find_many( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ({$placeholders})", array_merge( array( $this->table() ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders are generated.
		$out          = array();
		foreach ( (array) $rows as $row ) {
			$item               = $this->hydrate( $row );
			$out[ $item['id'] ] = $item;
		}
		return $out;
	}

	/**
	 * Query a list.
	 *
	 * @param array<string,mixed> $args where (col => value|array), search, orderby, order, per_page, page.
	 * @return array{items: array<int,array<string,mixed>>, total: int}
	 */
	public function query( array $args = array() ): array {
		// SQL is composed from the prepared table name, whitelisted column names
		// (build_where(), sortable()) and %s/%d placeholders, then passed through
		// $wpdb->prepare() as a whole.
		global $wpdb;
		[ $where_sql, $params ] = $this->build_where( $args );

		$orderby  = in_array( $args['orderby'] ?? '', $this->sortable(), true ) ? $args['orderby'] : 'id';
		$order    = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$per_page = max( 0, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		$limit = $per_page > 0 ? ' LIMIT %d OFFSET %d' : '';
		$args  = array_merge( array( $this->table() ), $params, array( $orderby ) );
		if ( $per_page > 0 ) {
			$args[] = $per_page;
			$args[] = ( $page - 1 ) * $per_page;
		}
		// $where_sql only contains whitelisted columns and placeholders; $order is ASC or DESC.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i {$where_sql} ORDER BY %i {$order}{$limit}", $args ), ARRAY_A );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$where_sql}", array_merge( array( $this->table() ), $params ) ) );
		// phpcs:enable

		return array(
			'items' => array_map( array( $this, 'hydrate' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Count rows matching a where clause.
	 *
	 * @param array<string,mixed> $where Column filters.
	 */
	public function count( array $where = array() ): int {
		global $wpdb;
		[ $where_sql, $params ] = $this->build_where( array( 'where' => $where ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $where_sql only contains whitelisted columns and placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$where_sql}", array_merge( array( $this->table() ), $params ) ) );
	}

	/**
	 * Insert a row.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return int New ID (0 on failure).
	 */
	public function insert( array $data ): int {
		global $wpdb;
		$now                = Clock::now();
		$data['created_at'] = $data['created_at'] ?? $now;
		if ( array_key_exists( 'updated_at', $this->columns() ) ) {
			$data['updated_at'] = $data['updated_at'] ?? $now;
		}
		[ $row, $formats ] = $this->dehydrate( $data );
		$ok                = $wpdb->insert( $this->table(), $row, $formats );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a row.
	 *
	 * @param int                 $id   ID.
	 * @param array<string,mixed> $data Data.
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;
		unset( $data['id'], $data['created_at'] );
		if ( array_key_exists( 'updated_at', $this->columns() ) ) {
			$data['updated_at'] = Clock::now();
		}
		[ $row, $formats ] = $this->dehydrate( $data );
		if ( ! $row ) {
			return true;
		}
		return false !== $wpdb->update( $this->table(), $row, array( 'id' => $id ), $formats, array( '%d' ) );
	}

	/**
	 * Delete a row.
	 *
	 * @param int $id ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Build a WHERE clause from whitelisted filters.
	 *
	 * @param array<string,mixed> $args Args.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	protected function build_where( array $args ): array {
		global $wpdb;
		$columns = $this->columns();
		$clauses = array();
		$params  = array();

		foreach ( (array) ( $args['where'] ?? array() ) as $col => $value ) {
			if ( ! isset( $columns[ $col ] ) ) {
				continue;
			}
			$format = in_array( $columns[ $col ], array( 'int', 'bool', 'nullable_int' ), true ) ? '%d' : '%s';
			if ( is_array( $value ) ) {
				if ( ! $value ) {
					$clauses[] = '1=0';
					continue;
				}
				$clauses[] = "{$col} IN (" . implode( ',', array_fill( 0, count( $value ), $format ) ) . ')';
				foreach ( $value as $v ) {
					$params[] = $v;
				}
			} else {
				$clauses[] = "{$col} = {$format}";
				$params[]  = $value;
			}
		}

		foreach ( (array) ( $args['where_not'] ?? array() ) as $col => $value ) {
			if ( isset( $columns[ $col ] ) ) {
				$format    = in_array( $columns[ $col ], array( 'int', 'bool' ), true ) ? '%d' : '%s';
				$clauses[] = "{$col} <> {$format}";
				$params[]  = $value;
			}
		}

		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search && $this->searchable() ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$parts = array();
			foreach ( $this->searchable() as $col ) {
				$parts[]  = "{$col} LIKE %s";
				$params[] = $like;
			}
			$clauses[] = '(' . implode( ' OR ', $parts ) . ')';
		}

		return array( $clauses ? 'WHERE ' . implode( ' AND ', $clauses ) : '', $params );
	}

	/**
	 * Convert a DB row into a typed array.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public function hydrate( array $row ): array {
		$out = array();
		foreach ( $this->columns() as $col => $type ) {
			$value = $row[ $col ] ?? null;
			switch ( $type ) {
				case 'int':
					$out[ $col ] = (int) $value;
					break;
				case 'nullable_int':
					$out[ $col ] = null === $value ? null : (int) $value;
					break;
				case 'bool':
					$out[ $col ] = (bool) (int) $value;
					break;
				case 'json':
					$decoded     = is_string( $value ) && '' !== $value ? json_decode( $value, true ) : null;
					$out[ $col ] = is_array( $decoded ) ? $decoded : array();
					break;
				case 'datetime':
					$out[ $col ] = ( null === $value || '0000-00-00 00:00:00' === $value ) ? null : (string) $value;
					break;
				default:
					$out[ $col ] = null === $value ? '' : (string) $value;
			}
		}
		return $out;
	}

	/**
	 * Convert a typed array into a DB row with formats.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return array{0:array<string,mixed>,1:string[]}
	 */
	protected function dehydrate( array $data ): array {
		$row     = array();
		$formats = array();
		foreach ( $this->columns() as $col => $type ) {
			if ( 'id' === $col || ! array_key_exists( $col, $data ) ) {
				continue;
			}
			$value = $data[ $col ];
			switch ( $type ) {
				case 'int':
				case 'bool':
					$row[ $col ] = (int) $value;
					$formats[]   = '%d';
					break;
				case 'nullable_int':
					$row[ $col ] = null === $value ? null : (int) $value;
					$formats[]   = '%d';
					break;
				case 'json':
					$row[ $col ] = wp_json_encode( is_array( $value ) ? $value : array() );
					$formats[]   = '%s';
					break;
				case 'datetime':
					$row[ $col ] = ( null === $value || '' === $value ) ? null : (string) $value;
					$formats[]   = '%s';
					break;
				default:
					$row[ $col ] = (string) $value;
					$formats[]   = '%s';
			}
		}
		return array( $row, $formats );
	}
}
