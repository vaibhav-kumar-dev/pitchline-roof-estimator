<?php
/**
 * Public REST endpoints for the estimator.
 *
 * POST /wp-json/pitchline/v1/estimate  price only, nothing saved
 * POST /wp-json/pitchline/v1/leads     saves a lead and notifies the roofer
 *
 * @package Pitchline
 */

namespace Pitchline;

defined( 'ABSPATH' ) || exit;

final class Rest {

	const PER_HOUR = 5;

	public static function register() {
		register_rest_route( 'pitchline/v1', '/estimate', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'estimate' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'pitchline/v1', '/leads', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'lead' ),
			'permission_callback' => '__return_true',
		) );
	}

	public static function estimate( \WP_REST_Request $request ) {
		$rates = pitchline_rates();
		$input = Pricing::clean( (array) $request->get_json_params(), $rates );
		return rest_ensure_response( Pricing::estimate( $input, $rates ) );
	}

	public static function lead( \WP_REST_Request $request ) {
		$p = (array) $request->get_json_params();

		// Hidden field that people never see. Bots fill it; pretend all went well.
		if ( ! empty( $p['website'] ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		$contact = array(
			'name'      => sanitize_text_field( $p['name'] ?? '' ),
			'email'     => sanitize_email( $p['email'] ?? '' ),
			'phone'     => preg_replace( '/[^0-9+()\-\s]/', '', (string) ( $p['phone'] ?? '' ) ),
			'zip'       => sanitize_text_field( $p['zip'] ?? '' ),
			'timeframe' => isset( Leads::TIMEFRAMES[ $p['timeframe'] ?? '' ] ) ? $p['timeframe'] : 'research',
			'notes'     => sanitize_textarea_field( mb_substr( (string) ( $p['notes'] ?? '' ), 0, 1000 ) ),
		);

		$errors = array();
		if ( mb_strlen( $contact['name'] ) < 2 ) {
			$errors['name'] = 'Please add your name.';
		}
		if ( ! is_email( $contact['email'] ) ) {
			$errors['email'] = 'Please add an email we can send the estimate to.';
		}
		if ( ! preg_match( '/^\d{5}$/', $contact['zip'] ) ) {
			$errors['zip'] = 'Please add your 5-digit ZIP code.';
		}
		if ( $errors ) {
			return new \WP_Error( 'pitchline_invalid', 'Please check the highlighted fields.', array( 'status' => 422, 'fields' => $errors ) );
		}

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'pitchline_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= self::PER_HOUR ) {
			return new \WP_Error( 'pitchline_slow_down', 'We already have your request. Please call us if anything changed.', array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		// The price is worked out again here from clean input. What the browser showed is never stored.
		$rates    = pitchline_rates();
		$input    = Pricing::clean( (array) ( $p['roof'] ?? array() ), $rates );
		$estimate = Pricing::estimate( $input, $rates );
		$source   = esc_url_raw( (string) ( $p['source'] ?? '' ) );

		$id = Leads::create( $contact, $input, $estimate, $source );
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'pitchline_not_saved', 'Sorry, we could not save that. Please call us.', array( 'status' => 500 ) );
		}
		self::notify( $id, $contact, $input, $estimate );

		$first = strtok( $contact['name'], ' ' );
		return rest_ensure_response( array( 'ok' => true, 'first_name' => $first, 'estimate' => $estimate ) );
	}

	private static function notify( $id, array $contact, array $input, array $estimate ) {
		$settings = pitchline_settings();
		$range    = Leads::range( $estimate );
		$rates    = pitchline_rates();
		$material = $rates['materials'][ $input['material'] ]['label'];

		if ( is_email( $settings['notify_email'] ) ) {
			$body = implode( "\n", array(
				'New roof estimate request',
				'',
				'Name: ' . $contact['name'],
				'Email: ' . $contact['email'],
				'Phone: ' . $contact['phone'],
				'ZIP: ' . $contact['zip'],
				'When: ' . Leads::TIMEFRAMES[ $contact['timeframe'] ],
				'Roof: ' . number_format( $input['area'] ) . ' sq ft, ' . Leads::PITCHES[ $input['pitch'] ] . ', ' . $input['stories'] . ' story',
				'Material: ' . $material,
				'Estimate shown: ' . $range,
				'',
				'Open the lead: ' . admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
			) );
			wp_mail( $settings['notify_email'], 'New roof estimate: ' . $contact['name'] . ', ' . $range, $body );
		}

		// A copy for the homeowner, with the same lines they saw.
		$lines = array();
		foreach ( $estimate['lines'] as $line ) {
			$lines[] = $line['label'] . ': ' . Leads::money( $line['amount'] );
		}
		$company = get_bloginfo( 'name' );
		wp_mail(
			$contact['email'],
			'Your roof estimate from ' . $company . ': ' . $range,
			implode( "\n", array_merge(
				array( 'Hi ' . strtok( $contact['name'], ' ' ) . ',', '', 'Thanks for using our estimator. Here is the ballpark you saw:', '', $range, '' ),
				$lines,
				array( '', 'This is an estimate, not a quote. We will call you to book a free inspection and confirm the final price.', '', $company ),
			) )
		);

		$url = $settings['webhook_url'];
		if ( $url && 0 === strpos( $url, 'https://' ) ) {
			wp_remote_post( $url, array(
				'blocking' => false,
				'timeout'  => 3,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array(
					'event'    => 'lead.created',
					'lead_id'  => (int) $id,
					'contact'  => $contact,
					'roof'     => $input,
					'estimate' => array( 'low' => $estimate['low'], 'high' => $estimate['high'] ),
					'edit_url' => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
				) ),
			) );
		}
	}
}
