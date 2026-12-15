<?php
/* Demo content for WordPress Playground: a page with the estimator and some made-up leads. */
require_once 'wordpress/wp-load.php';

update_option( 'blogname', 'Summit Ridge Roofing' );
update_option( 'blogdescription', 'Roof replacement in Austin, Texas. A demo site with made-up data.' );

wp_insert_post( array(
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Roof replacement estimate',
	'post_name'    => 'roof-estimate',
	'post_content' => '<!-- wp:html --><div class="alignwide">[pitchline_estimator company="Summit Ridge Roofing" phone="(512) 555-0182"]</div><!-- /wp:html -->',
) );

$rates = pitchline_rates();
$now   = current_time( 'timestamp' );
$seed  = array(
	array( 'Maria Delgado', 'maria.d@example.com', '(512) 555-0134', '78704', 'asap', 'Leak over the kitchen after the last storm.', array( 'area' => 2400, 'pitch' => 'medium', 'material' => 'architectural', 'stories' => 2, 'tear_off' => 1, 'gutters' => 140, 'ridge_vent' => 1 ), 'new', 2 ),
	array( 'Kevin Osei', 'kevin.osei@example.com', '(512) 555-0147', '78745', 'soon', '', array( 'area' => 1900, 'pitch' => 'low', 'material' => 'asphalt', 'stories' => 1, 'tear_off' => 1 ), 'new', 7 ),
	array( 'Priya Raman', 'priya.r@example.com', '(512) 555-0109', '78731', 'soon', 'Want metal for the solar panels we plan next year.', array( 'area' => 3100, 'pitch' => 'steep', 'material' => 'metal', 'stories' => 2, 'tear_off' => 2, 'skylights' => 2 ), 'contacted', 26 ),
	array( 'Tom Whitaker', 'tom.w@example.com', '', '78702', 'research', '', array( 'area' => 1600, 'pitch' => 'medium', 'material' => 'architectural', 'stories' => 1, 'tear_off' => 0 ), 'contacted', 49 ),
	array( 'Ana Ribeiro', 'ana.ribeiro@example.com', '(512) 555-0166', '78757', 'asap', 'Insurance adjuster already came out.', array( 'area' => 2700, 'pitch' => 'medium', 'material' => 'architectural', 'stories' => 2, 'tear_off' => 1, 'gutters' => 180, 'ridge_vent' => 1 ), 'booked', 74 ),
	array( 'Daniel Brooks', 'dbrooks@example.com', '(512) 555-0121', '78759', 'soon', 'Spanish style house, tile to match.', array( 'area' => 3600, 'pitch' => 'medium', 'material' => 'tile', 'stories' => 2, 'tear_off' => 1 ), 'won', 140 ),
	array( 'Grace Kim', 'grace.kim@example.com', '(512) 555-0193', '78723', 'asap', '', array( 'area' => 2100, 'pitch' => 'low', 'material' => 'asphalt', 'stories' => 1, 'tear_off' => 2, 'gutters' => 120 ), 'won', 210 ),
	array( 'Luis Herrera', 'luis.h@example.com', '', '78741', 'research', 'Just comparing prices for now.', array( 'area' => 2000, 'pitch' => 'steep', 'material' => 'metal', 'stories' => 1, 'tear_off' => 1 ), 'lost', 300 ),
);
foreach ( $seed as $s ) {
	$in  = Pitchline\Pricing::clean( $s[6], $rates );
	$est = Pitchline\Pricing::estimate( $in, $rates );
	Pitchline\Leads::create(
		array( 'name' => $s[0], 'email' => $s[1], 'phone' => $s[2], 'zip' => $s[3], 'timeframe' => $s[4], 'notes' => $s[5] ),
		$in, $est, home_url( '/roof-estimate/' ), $s[7], gmdate( 'Y-m-d H:i:s', $now - $s[8] * HOUR_IN_SECONDS )
	);
}
