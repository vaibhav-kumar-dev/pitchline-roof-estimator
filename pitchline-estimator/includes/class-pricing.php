<?php
/**
 * Roof replacement price engine. Pure PHP, no WordPress calls, so it can be
 * tested on its own. The browser runs the same maths for the live estimate,
 * and the server runs it again when a lead is saved, so a visitor can never
 * change the price that reaches the roofer.
 *
 * @package Pitchline
 */

namespace Pitchline;

defined( 'ABSPATH' ) || defined( 'PITCHLINE_TESTS' ) || exit;

final class Pricing {

	const DEFAULTS = array(
		'materials'     => array(
			'asphalt'       => array( 'label' => 'Asphalt shingles', 'rate' => 4.25, 'life' => '20 to 25 years' ),
			'architectural' => array( 'label' => 'Architectural shingles', 'rate' => 5.10, 'life' => '25 to 30 years' ),
			'metal'         => array( 'label' => 'Standing seam metal', 'rate' => 10.75, 'life' => '40 to 70 years' ),
			'tile'          => array( 'label' => 'Concrete tile', 'rate' => 12.40, 'life' => '50 years or more' ),
		),
		'pitch'         => array( 'low' => 1.0, 'medium' => 1.12, 'steep' => 1.3 ),
		'stories'       => array( '1' => 1.0, '2' => 1.07, '3' => 1.15 ),
		'tear_off'      => array( '0' => 0.0, '1' => 1.15, '2' => 1.85 ),
		'gutter_per_ft' => 11.0,
		'skylight_each' => 850.0,
		'ridge_vent'    => 420.0,
		'permit'        => 350.0,
		'low_factor'    => 0.92,
		'high_factor'   => 1.12,
		'round_to'      => 50,
	);

	/** Clamp and clean visitor input. Unknown choices fall back to safe defaults. */
	public static function clean( array $raw, array $rates ) {
		$material = isset( $raw['material'] ) ? (string) $raw['material'] : 'architectural';
		$pitch    = isset( $raw['pitch'] ) ? (string) $raw['pitch'] : 'medium';
		return array(
			'area'       => (int) max( 500, min( 12000, (int) ( $raw['area'] ?? 2000 ) ) ),
			'pitch'      => isset( $rates['pitch'][ $pitch ] ) ? $pitch : 'medium',
			'material'   => isset( $rates['materials'][ $material ] ) ? $material : 'architectural',
			'stories'    => (string) max( 1, min( 3, (int) ( $raw['stories'] ?? 1 ) ) ),
			'tear_off'   => (string) max( 0, min( 2, (int) ( $raw['tear_off'] ?? 1 ) ) ),
			'gutters'    => (int) max( 0, min( 600, (int) ( $raw['gutters'] ?? 0 ) ) ),
			'skylights'  => (int) max( 0, min( 6, (int) ( $raw['skylights'] ?? 0 ) ) ),
			'ridge_vent' => ! empty( $raw['ridge_vent'] ),
		);
	}

	/** Returns the range plus the lines that make it up. */
	public static function estimate( array $in, array $rates ) {
		$material = $rates['materials'][ $in['material'] ];
		$factor   = $rates['pitch'][ $in['pitch'] ] * $rates['stories'][ $in['stories'] ];
		$roofing  = $in['area'] * $material['rate'] * $factor;
		$lines    = array(
			array( $material['label'] . ', ' . number_format( $in['area'] ) . ' sq ft', $roofing ),
		);
		$tear = $in['area'] * $rates['tear_off'][ $in['tear_off'] ];
		if ( $tear > 0 ) {
			$lines[] = array( 'Remove ' . $in['tear_off'] . ' old ' . ( '1' === $in['tear_off'] ? 'layer' : 'layers' ), $tear );
		}
		if ( $in['gutters'] > 0 ) {
			$lines[] = array( 'Gutters, ' . $in['gutters'] . ' ft', $in['gutters'] * $rates['gutter_per_ft'] );
		}
		if ( $in['skylights'] > 0 ) {
			$lines[] = array( $in['skylights'] . ( 1 === $in['skylights'] ? ' skylight' : ' skylights' ), $in['skylights'] * $rates['skylight_each'] );
		}
		if ( $in['ridge_vent'] ) {
			$lines[] = array( 'Ridge vent', (float) $rates['ridge_vent'] );
		}
		$lines[] = array( 'Permit and disposal', (float) $rates['permit'] );

		$mid   = 0.0;
		$clean = array();
		foreach ( $lines as $line ) {
			$amount  = round( $line[1], 2 );
			$mid    += $amount;
			$clean[] = array( 'label' => $line[0], 'amount' => $amount );
		}
		$step = max( 1, (int) $rates['round_to'] );
		return array(
			'low'     => (int) ( floor( $mid * $rates['low_factor'] / $step ) * $step ),
			'high'    => (int) ( ceil( $mid * $rates['high_factor'] / $step ) * $step ),
			'mid'     => round( $mid, 2 ),
			'squares' => round( $in['area'] / 100, 1 ),
			'lines'   => $clean,
			'life'    => $material['life'],
		);
	}

	/** Merge saved rates over the defaults, keeping only known keys and positive numbers. */
	public static function rates( $saved ) {
		$rates = self::DEFAULTS;
		if ( ! is_array( $saved ) ) {
			return $rates;
		}
		foreach ( $rates['materials'] as $key => $m ) {
			if ( isset( $saved['materials'][ $key ]['rate'] ) && (float) $saved['materials'][ $key ]['rate'] > 0 ) {
				$rates['materials'][ $key ]['rate'] = round( (float) $saved['materials'][ $key ]['rate'], 2 );
			}
		}
		foreach ( array( 'gutter_per_ft', 'skylight_each', 'ridge_vent', 'permit' ) as $key ) {
			if ( isset( $saved[ $key ] ) && (float) $saved[ $key ] >= 0 ) {
				$rates[ $key ] = round( (float) $saved[ $key ], 2 );
			}
		}
		foreach ( array( '1', '2' ) as $layers ) {
			if ( isset( $saved['tear_off'][ $layers ] ) && (float) $saved['tear_off'][ $layers ] >= 0 ) {
				$rates['tear_off'][ $layers ] = round( (float) $saved['tear_off'][ $layers ], 2 );
			}
		}
		return $rates;
	}
}
