<?php
/**
 * Random number source (injectable for deterministic tests).
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery;

defined( 'ABSPATH' ) || exit;

/**
 * Uniform random floats in [0, 1).
 */
class RandomSource {

	/**
	 * Optional seeded sequence state.
	 *
	 * @var int|null
	 */
	private ?int $state;

	/**
	 * Constructor.
	 *
	 * @param int|null $seed Seed for a deterministic sequence; null uses random_int().
	 */
	public function __construct( ?int $seed = null ) {
		$this->state = $seed;
	}

	/**
	 * Next float in [0, 1).
	 */
	public function next(): float {
		if ( null === $this->state ) {
			return random_int( 0, PHP_INT_MAX - 1 ) / PHP_INT_MAX;
		}
		// 32-bit xorshift for reproducible sequences.
		$x           = $this->state & 0xFFFFFFFF;
		$x          ^= ( $x << 13 ) & 0xFFFFFFFF;
		$x          ^= ( $x >> 17 );
		$x          ^= ( $x << 5 ) & 0xFFFFFFFF;
		$this->state = $x ?: 2463534242;
		return ( $this->state & 0xFFFFFFFF ) / 4294967296;
	}

	/**
	 * Pick a key from weights (weights need not be normalized).
	 *
	 * @param array<int|string,float> $weights Key => weight.
	 * @return int|string|null
	 */
	public function pick_weighted( array $weights ) {
		$total = 0.0;
		foreach ( $weights as $w ) {
			$total += max( 0.0, (float) $w );
		}
		if ( $total <= 0 ) {
			if ( ! $weights ) {
				return null;
			}
			$keys = array_keys( $weights );
			return $keys[ (int) floor( $this->next() * count( $keys ) ) ];
		}
		$r = $this->next() * $total;
		foreach ( $weights as $key => $w ) {
			$r -= max( 0.0, (float) $w );
			if ( $r < 0 ) {
				return $key;
			}
		}
		$keys = array_keys( $weights );
		return end( $keys );
	}
}
