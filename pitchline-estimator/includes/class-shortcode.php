<?php
/**
 * [pitchline_estimator] shortcode. Prints an empty container with the rates;
 * assets/estimator.js builds the form inside it.
 *
 * @package Pitchline
 */

namespace Pitchline;

defined( 'ABSPATH' ) || exit;

final class Shortcode {

	public static function register() {
		add_shortcode( 'pitchline_estimator', array( __CLASS__, 'render' ) );
	}

	public static function render( $atts ) {
		$atts = shortcode_atts( array(
			'title'   => 'What will a new roof cost?',
			'company' => get_bloginfo( 'name' ),
			'phone'   => '',
		), $atts, 'pitchline_estimator' );

		wp_enqueue_style( 'pitchline-estimator', PITCHLINE_URL . 'assets/estimator.css', array(), PITCHLINE_VERSION );
		wp_enqueue_script( 'pitchline-estimator', PITCHLINE_URL . 'assets/estimator.js', array(), PITCHLINE_VERSION, true );

		$config = array(
			'rates'    => pitchline_rates(),
			'endpoint' => esc_url_raw( rest_url( 'pitchline/v1/leads' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'title'    => sanitize_text_field( $atts['title'] ),
			'company'  => sanitize_text_field( $atts['company'] ),
			'phone'    => sanitize_text_field( $atts['phone'] ),
			'source'   => esc_url_raw( (string) get_permalink() ),
		);

		return '<div class="pl-estimator" data-config="' . esc_attr( wp_json_encode( $config ) ) . '">'
			. '<noscript>Please turn on JavaScript to get an instant estimate, or call us.</noscript></div>';
	}
}
