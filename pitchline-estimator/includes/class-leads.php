<?php
/**
 * Leads are stored as a private post type, so they get the normal WordPress
 * list screen, search, trash and user permissions for free.
 *
 * @package Pitchline
 */

namespace Pitchline;

defined( 'ABSPATH' ) || exit;

final class Leads {

	const TYPE = 'pitchline_lead';

	const STATUSES = array(
		'new'       => 'New',
		'contacted' => 'Contacted',
		'booked'    => 'Inspection booked',
		'won'       => 'Won',
		'lost'      => 'Lost',
	);

	const OPEN = array( 'new', 'contacted', 'booked' );

	const TIMEFRAMES = array(
		'asap'     => 'As soon as possible',
		'soon'     => 'In 1 to 3 months',
		'research' => 'Just researching',
	);

	const PITCHES = array(
		'low'    => 'Low slope',
		'medium' => 'Medium slope',
		'steep'  => 'Steep slope',
	);

	public static function register() {
		register_post_type( self::TYPE, array(
			'labels'          => array(
				'name'          => 'Leads',
				'singular_name' => 'Lead',
				'all_items'     => 'Leads',
				'edit_item'     => 'Lead',
				'search_items'  => 'Search leads',
				'not_found'     => 'No leads yet. Add the [pitchline_estimator] shortcode to a page.',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'pitchline',
			'show_in_rest'    => false,
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
		) );
	}

	/**
	 * Saves a lead. $contact is already cleaned by the caller; $input and
	 * $estimate come from Pricing, never from the visitor directly.
	 */
	public static function create( array $contact, array $input, array $estimate, $source = '', $status = 'new', $date = '' ) {
		$post = array(
			'post_type'   => self::TYPE,
			'post_status' => 'publish',
			'post_title'  => $contact['name'],
		);
		if ( $date ) {
			$post['post_date'] = $date;
		}
		$id = wp_insert_post( $post, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$meta = array(
			'email'     => $contact['email'],
			'phone'     => $contact['phone'],
			'zip'       => $contact['zip'],
			'timeframe' => $contact['timeframe'],
			'notes'     => $contact['notes'],
			'input'     => $input,
			'estimate'  => $estimate,
			'status'    => isset( self::STATUSES[ $status ] ) ? $status : 'new',
			'source'    => $source,
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_pl_' . $key, $value );
		}
		return $id;
	}

	public static function get( $id ) {
		$lead = array( 'id' => (int) $id, 'name' => get_the_title( $id ), 'date' => get_post_time( 'U', true, $id ) );
		foreach ( array( 'email', 'phone', 'zip', 'timeframe', 'notes', 'input', 'estimate', 'status', 'source' ) as $key ) {
			$lead[ $key ] = get_post_meta( $id, '_pl_' . $key, true );
		}
		if ( ! isset( self::STATUSES[ $lead['status'] ] ) ) {
			$lead['status'] = 'new';
		}
		return $lead;
	}

	/** All leads, newest first. Fine for the volumes a roofing company sees. */
	public static function all() {
		$ids = get_posts( array(
			'post_type'      => self::TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		return array_map( array( __CLASS__, 'get' ), $ids );
	}

	public static function money( $value ) {
		return '$' . number_format( (float) $value );
	}

	public static function range( $estimate ) {
		if ( ! is_array( $estimate ) || ! isset( $estimate['low'], $estimate['high'] ) ) {
			return '';
		}
		return self::money( $estimate['low'] ) . ' to ' . self::money( $estimate['high'] );
	}
}
