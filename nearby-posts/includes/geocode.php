<?php
/**
 * Address lookup through a Nominatim-compatible service.
 *
 * Follows https://operations.osmfoundation.org/policies/nominatim/ for the
 * public server: identified requests, cached results, one request per second.
 *
 * @package Nearby_Posts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reserve the next one-per-second request slot, shared by all visitors.
 *
 * The update only succeeds if nobody else changed the value in between, so two
 * simultaneous searches cannot take the same slot.
 *
 * @return bool False when the queue is already more than a few seconds long.
 */
function wpgc_wait_for_lookup_slot() {
	global $wpdb;

	add_option( 'wpgc_next_lookup', '0', '', false );

	for ( $attempt = 0; $attempt < 5; $attempt++ ) {
		// Read past the object cache.
		$old = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wpgc_next_lookup'" );
		$now = microtime( true );

		if ( (float) $old > $now + 3 ) {
			return false;
		}

		$slot  = max( $now, (float) $old );
		$taken = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => sprintf( '%.4F', $slot + 1 ) ),
			array(
				'option_name'  => 'wpgc_next_lookup',
				'option_value' => $old,
			)
		);

		if ( 1 === $taken ) {
			wp_cache_delete( 'wpgc_next_lookup', 'options' );
			usleep( (int) ( ( $slot - $now ) * 1000000 ) );
			return true;
		}
	}

	return false;
}

/**
 * Count a visitor's new lookups, so one visitor or bot cannot use up the shared
 * lookup service or run up a Google bill. Cached answers are not counted.
 *
 * Only a keyed hash of the address is stored, for one minute.
 *
 * @return true|WP_Error
 */
function wpgc_check_lookup_limit() {
	$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key     = 'wpgc_rate_' . wp_hash( $address . '|' . floor( time() / MINUTE_IN_SECONDS ) );
	$used    = (int) get_transient( $key );

	/**
	 * New address lookups allowed per visitor per minute. Raise it if the site
	 * is behind a proxy that makes every visitor look the same.
	 */
	if ( $used >= (int) apply_filters( 'wpgc_lookup_limit', 20 ) ) {
		return new WP_Error( 'wpgc_busy', __( 'Too many searches. Try again in a minute.', 'nearby-posts' ) );
	}

	set_transient( $key, $used + 1, MINUTE_IN_SECONDS );

	return true;
}

/**
 * Look up an address.
 *
 * @param string $query   Address or place name.
 * @param bool   $limited Whether to apply the per-visitor limit.
 * @return array|WP_Error Keys lat, lng, label.
 */
function wpgc_geocode( $query, $limited = false ) {
	$query = trim( sanitize_text_field( $query ) );

	if ( '' === $query ) {
		return new WP_Error( 'wpgc_empty', __( 'Enter an address.', 'nearby-posts' ) );
	}

	$not_found = new WP_Error( 'wpgc_not_found', __( 'Address not found.', 'nearby-posts' ) );
	$settings  = wpgc_get_settings();
	$cache_key = 'wpgc_geo_' . md5( $settings['nominatim_url'] . '|' . strtolower( $query ) );
	$cached    = get_transient( $cache_key );

	if ( is_array( $cached ) ) {
		return $cached ? $cached : $not_found;
	}

	if ( $limited ) {
		$allowed = wpgc_check_lookup_limit();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
	}

	if ( ! wpgc_wait_for_lookup_slot() ) {
		return new WP_Error( 'wpgc_busy', __( 'Address lookup is busy. Try again in a few seconds.', 'nearby-posts' ) );
	}

	$response = wp_remote_get(
		add_query_arg(
			array(
				'q'      => rawurlencode( $query ),
				'format' => 'jsonv2',
				'limit'  => 1,
			),
			$settings['nominatim_url']
		),
		array(
			'timeout'    => 10,
			'user-agent' => 'Nearby-Posts/' . WPGC_VERSION . ' (+' . home_url( '/' ) . ')',
			'headers'    => array( 'Accept-Language' => get_bloginfo( 'language' ) ),
		)
	);

	$body = null;
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
	}

	if ( ! is_array( $body ) ) {
		// Not cached, so the next attempt asks again.
		return new WP_Error( 'wpgc_unavailable', __( 'The address lookup service did not answer. Try again, or enter GPS coordinates.', 'nearby-posts' ) );
	}

	if ( ! isset( $body[0]['lat'], $body[0]['lon'] ) ) {
		set_transient( $cache_key, array(), DAY_IN_SECONDS );
		return $not_found;
	}

	$result = array(
		'lat'   => (float) $body[0]['lat'],
		'lng'   => (float) $body[0]['lon'],
		'label' => isset( $body[0]['display_name'] ) ? sanitize_text_field( $body[0]['display_name'] ) : $query,
	);
	set_transient( $cache_key, $result, 30 * DAY_IN_SECONDS );

	return $result;
}

/**
 * The map service in use. Google needs both keys; without them everything stays
 * on OpenStreetMap, because Google's lookups may only be shown on a Google map.
 *
 * @return string 'google' or 'osm'.
 */
function wpgc_map_provider() {
	$s = wpgc_get_settings();

	return 'google' === $s['map_provider'] && $s['google_browser_key'] && $s['google_server_key'] ? 'google' : 'osm';
}

/**
 * Look up an address typed by a visitor, using the same service as the map.
 * Post locations are saved with wpgc_geocode() instead, never with Google.
 *
 * @param string $query Address or place name.
 * @return array|WP_Error Keys lat, lng.
 */
function wpgc_geocode_visitor( $query ) {
	return 'google' === wpgc_map_provider() ? wpgc_geocode_google( $query ) : wpgc_geocode( $query, true );
}

/**
 * Google Geocoding API lookup.
 *
 * Only coordinates are cached, for one day. Google allows up to 30.
 *
 * @param string $query Address or place name.
 * @return array|WP_Error Keys lat, lng.
 */
function wpgc_geocode_google( $query ) {
	$query = trim( sanitize_text_field( $query ) );

	if ( '' === $query ) {
		return new WP_Error( 'wpgc_empty', __( 'Enter an address.', 'nearby-posts' ) );
	}

	$cache_key = 'wpgc_ggl_' . md5( strtolower( $query ) );
	$cached    = get_transient( $cache_key );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$allowed = wpgc_check_lookup_limit();
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}

	$response = wp_remote_get(
		add_query_arg(
			array(
				'address' => rawurlencode( $query ),
				'key'     => rawurlencode( wpgc_get_settings()['google_server_key'] ),
			),
			'https://maps.googleapis.com/maps/api/geocode/json'
		),
		array( 'timeout' => 10 )
	);

	$body   = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	$status = isset( $body['status'] ) ? $body['status'] : '';

	if ( 'ZERO_RESULTS' === $status ) {
		return new WP_Error( 'wpgc_not_found', __( 'Address not found.', 'nearby-posts' ) );
	}

	if ( 'OK' !== $status || ! isset( $body['results'][0]['geometry']['location'] ) ) {
		$message = __( 'The address lookup service did not answer. Try again later.', 'nearby-posts' );

		// Only administrators see Google's reason, such as a key restriction.
		if ( current_user_can( 'manage_options' ) && ! empty( $body['error_message'] ) ) {
			$message .= ' ' . sanitize_text_field( $body['error_message'] );
		}

		return new WP_Error( 'wpgc_unavailable', $message );
	}

	$location = $body['results'][0]['geometry']['location'];
	$result   = array(
		'lat' => (float) $location['lat'],
		'lng' => (float) $location['lng'],
	);
	set_transient( $cache_key, $result, DAY_IN_SECONDS );

	return $result;
}
