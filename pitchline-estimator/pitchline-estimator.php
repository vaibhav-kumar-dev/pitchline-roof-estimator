<?php
/**
 * Plugin Name:       Pitchline Roof Estimates
 * Plugin URI:        https://github.com/vaibhav-kumar-dev/pitchline-roof-estimator
 * Description:       Instant roof replacement estimates on your site. Visitors get a price range in about a minute, you get a lead with every detail of the roof.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Vaibhav Kumar
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pitchline-estimator
 *
 * @package Pitchline
 */

defined( 'ABSPATH' ) || exit;

define( 'PITCHLINE_VERSION', '1.0.0' );
define( 'PITCHLINE_FILE', __FILE__ );
define( 'PITCHLINE_DIR', plugin_dir_path( __FILE__ ) );
define( 'PITCHLINE_URL', plugin_dir_url( __FILE__ ) );

require_once PITCHLINE_DIR . 'includes/class-pricing.php';
require_once PITCHLINE_DIR . 'includes/class-leads.php';
require_once PITCHLINE_DIR . 'includes/class-rest.php';
require_once PITCHLINE_DIR . 'includes/class-shortcode.php';
require_once PITCHLINE_DIR . 'includes/class-admin.php';

/** Current rates: saved settings over the defaults. */
function pitchline_rates() {
	return Pitchline\Pricing::rates( get_option( 'pitchline_rates' ) );
}

/** Notification settings. */
function pitchline_settings() {
	$saved = get_option( 'pitchline_settings' );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), array(
		'notify_email' => get_option( 'admin_email' ),
		'webhook_url'  => '',
	) );
}

add_action( 'init', array( 'Pitchline\\Leads', 'register' ) );
add_action( 'init', array( 'Pitchline\\Shortcode', 'register' ) );
add_action( 'rest_api_init', array( 'Pitchline\\Rest', 'register' ) );

if ( is_admin() ) {
	Pitchline\Admin::boot();
}

register_activation_hook( __FILE__, function () {
	Pitchline\Leads::register();
	flush_rewrite_rules();
} );
