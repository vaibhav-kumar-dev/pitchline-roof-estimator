<?php
/**
 * Tests for the price engine. Run: php tests/test-pricing.php
 */

define( 'PITCHLINE_TESTS', true );
require __DIR__ . '/../pitchline-estimator/includes/class-pricing.php';

use Pitchline\Pricing;

$passed = 0;
function check( $name, $ok ) {
	global $passed;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: $name\n" );
		exit( 1 );
	}
	$passed++;
	echo "ok  $name\n";
}

$rates = Pricing::rates( null );

// A plain 2,000 sq ft architectural roof, medium pitch, one story, one old layer.
$in  = Pricing::clean( array( 'area' => 2000, 'pitch' => 'medium', 'material' => 'architectural', 'stories' => 1, 'tear_off' => 1 ), $rates );
$est = Pricing::estimate( $in, $rates );
// 2000 * 5.10 * 1.12 = 11424; tear-off 2000 * 1.15 = 2300; permit 350 => 14074
check( 'mid price adds the lines', abs( $est['mid'] - 14074 ) < 0.01 );
check( 'low end rounds down to $50', 12900 === $est['low'] );   // 14074 * 0.92 = 12948.08
check( 'high end rounds up to $50', 15800 === $est['high'] );   // 14074 * 1.12 = 15762.88
check( 'squares are area / 100', 20.0 === $est['squares'] );

// Steeper, taller and metal costs more.
$steep = Pricing::estimate( Pricing::clean( array( 'area' => 2000, 'pitch' => 'steep', 'material' => 'metal', 'stories' => 2, 'tear_off' => 1 ), $rates ), $rates );
check( 'steep metal two-story costs more', $steep['mid'] > $est['mid'] * 2 );

// Extras appear as their own lines.
$extras = Pricing::estimate( Pricing::clean( array( 'area' => 1500, 'material' => 'asphalt', 'gutters' => 120, 'skylights' => 2, 'ridge_vent' => '1', 'tear_off' => 2 ), $rates ), $rates );
$labels = array_column( $extras['lines'], 'label' );
check( 'gutters line', in_array( 'Gutters, 120 ft', $labels, true ) );
check( 'skylights line', in_array( '2 skylights', $labels, true ) );
check( 'ridge vent line', in_array( 'Ridge vent', $labels, true ) );
check( 'two layers removed', in_array( 'Remove 2 old layers', $labels, true ) );

// Bad input is clamped, never trusted.
$bad = Pricing::clean( array( 'area' => 999999, 'pitch' => 'vertical', 'material' => 'gold', 'stories' => 9, 'tear_off' => -3, 'gutters' => -5, 'skylights' => 40 ), $rates );
check( 'area capped at 12,000', 12000 === $bad['area'] );
check( 'unknown pitch falls back to medium', 'medium' === $bad['pitch'] );
check( 'unknown material falls back to architectural', 'architectural' === $bad['material'] );
check( 'stories capped at 3', '3' === $bad['stories'] );
check( 'tear-off at least 0', '0' === $bad['tear_off'] );
check( 'gutters at least 0', 0 === $bad['gutters'] );
check( 'skylights capped at 6', 6 === $bad['skylights'] );

// Saved rates override defaults, but junk values are ignored.
$custom = Pricing::rates( array( 'materials' => array( 'metal' => array( 'rate' => '11.5' ), 'tile' => array( 'rate' => '-4' ) ), 'permit' => '500', 'unknown' => 9 ) );
check( 'saved metal rate used', 11.5 === $custom['materials']['metal']['rate'] );
check( 'negative tile rate ignored', 12.40 === $custom['materials']['tile']['rate'] );
check( 'saved permit used', 500.0 === $custom['permit'] );
check( 'unknown keys dropped', ! isset( $custom['unknown'] ) );

echo "\n$passed checks passed\n";
