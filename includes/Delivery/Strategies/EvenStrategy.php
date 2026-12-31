<?php
/**
 * Even distribution.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Delivery\Strategies;

use YourWordpressAd\Delivery\RandomSource;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the least-served ad in this placement today, so impressions even out.
 */
class EvenStrategy extends AbstractStrategy {

	public function id(): string {
		return 'even';
	}

	public function label(): string {
		return __( 'Even distribution', 'yourwordpressad' );
	}

	public function description(): string {
		return __( 'Always shows the ad with the fewest impressions in this placement today, so every ad receives a similar share.', 'yourwordpressad' );
	}

	protected function score( array $candidate ): float {
		return 1.0;
	}

	public function select( array $candidates, int $k, RandomSource $random ): array {
		$groups = array();
		foreach ( $candidates as $id => $c ) {
			$groups[ (int) $c['served_today'] ][] = (int) $id;
		}
		ksort( $groups );
		$picked = array();
		foreach ( $groups as $ids ) {
			// Shuffle ties with the injected random source (Fisher–Yates).
			for ( $i = count( $ids ) - 1; $i > 0; $i-- ) {
				$j         = (int) floor( $random->next() * ( $i + 1 ) );
				$tmp       = $ids[ $i ];
				$ids[ $i ] = $ids[ $j ];
				$ids[ $j ] = $tmp;
			}
			foreach ( $ids as $id ) {
				if ( count( $picked ) >= $k ) {
					return $picked;
				}
				$picked[] = $id;
			}
		}
		return $picked;
	}

	public function probabilities( array $candidates ): array {
		$out = array_fill_keys( array_keys( $candidates ), 0.0 );
		if ( ! $candidates ) {
			return $out;
		}
		$min = min( array_map( static fn ( $c ) => (int) $c['served_today'], $candidates ) );
		$ids = array_keys( array_filter( $candidates, static fn ( $c ) => (int) $c['served_today'] === $min ) );
		foreach ( $ids as $id ) {
			$out[ $id ] = 1 / count( $ids );
		}
		return $out;
	}
}
