<?php
/**
 * The database gateway: prepared queries, read caching and invalidation.
 *
 * @package YourSiteAds
 */

namespace YourSiteAds\Tests\Integration;

use YourSiteAds\Database\Db;
use YourSiteAds\Database\Tables;
use YourSiteAds\Tests\TestCase;

/**
 * @covers \YourSiteAds\Database\Db
 */
class DbTest extends TestCase {

	public function test_reads_are_cached_until_the_next_write(): void {
		global $wpdb;
		$ad    = $this->ad( array( 'title' => 'Original' ) );
		$query = 'SELECT title FROM %i WHERE id = %d';
		$args  = array( Tables::ads(), $ad['id'] );
		$this->assertSame( 'Original', Db::value( $query, $args ) );

		// A write that bypasses the gateway is not seen: proof that the read is cached.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET title = %s WHERE id = %d', Tables::ads(), 'Sneaky', $ad['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'Original', Db::value( $query, $args ) );
		$this->assertSame( 'Sneaky', Db::value( $query, $args, false ), 'Uncached reads always hit the database.' );

		// Any write through the gateway invalidates every cached read.
		Db::update( Tables::ads(), array( 'title' => 'Renamed' ), array( 'id' => $ad['id'] ) );
		$this->assertSame( 'Renamed', Db::value( $query, $args ) );
		$this->assertSame( 'Renamed', yoursiteads()->ads->find( $ad['id'] )['title'] );
	}

	public function test_repository_writes_invalidate_cached_lists(): void {
		$this->ad( array( 'title' => 'One' ) );
		$this->assertSame( 1, yoursiteads()->ads->count() );
		$this->ad( array( 'title' => 'Two' ) );
		$this->assertSame( 2, yoursiteads()->ads->count() );
		$this->assertSame( 2, yoursiteads()->ads->query()['total'] );
	}

	public function test_values_and_identifiers_are_bound_not_interpolated(): void {
		$this->ad( array( 'title' => "O'Brien \" ; DROP TABLE x; --" ) );
		$found = yoursiteads()->ads->query( array( 'search' => "O'Brien" ) );
		$this->assertSame( 1, $found['total'] );
		$this->assertSame( array(), yoursiteads()->ads->query( array( 'where' => array( 'status' => array() ) ) )['items'], 'Empty IN lists match nothing.' );
		$this->assertStringContainsString( '`' . Tables::ads() . '`', Db::prepare( 'SELECT * FROM %i', array( Tables::ads() ) ) );
		$this->assertSame( '%d,%d,%d', Db::in( array( 1, 2, 3 ) ) );
	}

	public function test_insert_returns_the_new_id_and_transactions_are_whitelisted(): void {
		$id = Db::insert(
			Tables::advertisers(),
			array(
				'name'       => 'Gateway',
				'created_at' => '2030-01-01 00:00:00',
				'updated_at' => '2030-01-01 00:00:00',
			)
		);
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( 'Gateway', yoursiteads()->advertisers->find( $id )['name'] );
		Db::transaction( 'DROP TABLE wp_users' ); // Not a transaction statement: ignored.
		global $wpdb;
		$this->assertSame( $wpdb->users, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->users ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
