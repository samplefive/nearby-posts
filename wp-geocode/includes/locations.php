<?php
/**
 * Location storage. One location per post.
 *
 * @package WP_Geocode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name of the locations table for the current site.
 */
function wpgc_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpgc_locations';
}

/**
 * Create or update the locations table.
 */
function wpgc_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = wpgc_table();
	$collate = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE $table (
			post_id bigint(20) unsigned NOT NULL,
			lat decimal(10,7) NOT NULL,
			lng decimal(10,7) NOT NULL,
			address varchar(255) NOT NULL DEFAULT '',
			updated datetime NOT NULL,
			PRIMARY KEY  (post_id),
			KEY lat_lng (lat,lng)
		) $collate;"
	);

	update_option( 'wpgc_db_version', WPGC_DB_VERSION );
}

/**
 * Activation hooks do not run on plugin updates, so check the schema version.
 */
function wpgc_maybe_upgrade() {
	if ( get_option( 'wpgc_db_version' ) !== WPGC_DB_VERSION ) {
		wpgc_install();
	}
}

/**
 * Save a post's location. This is the public entry point for other code,
 * such as an importer.
 *
 * Callers are responsible for permission checks.
 *
 * @param int    $post_id Post ID.
 * @param float  $lat     Latitude, -90 to 90.
 * @param float  $lng     Longitude, -180 to 180.
 * @param string $address Optional address or label shown to visitors.
 * @return bool True when saved.
 */
function wpgc_set_location( $post_id, $lat, $lng, $address = '' ) {
	global $wpdb;

	$post_id = absint( $post_id );

	if ( ! $post_id || ! get_post( $post_id ) || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
		return false;
	}

	$lat = (float) $lat;
	$lng = (float) $lng;

	if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
		return false;
	}

	$address = sanitize_text_field( $address );
	$address = function_exists( 'mb_substr' ) ? mb_substr( $address, 0, 255 ) : substr( $address, 0, 255 );

	$saved = $wpdb->replace(
		wpgc_table(),
		array(
			'post_id' => $post_id,
			// Strings, because %f would round to six decimals.
			'lat'     => number_format( $lat, 7, '.', '' ),
			'lng'     => number_format( $lng, 7, '.', '' ),
			'address' => $address,
			'updated' => current_time( 'mysql', true ),
		),
		array( '%d', '%s', '%s', '%s', '%s' )
	);

	return false !== $saved;
}

/**
 * Get a post's location.
 *
 * @param int $post_id Post ID.
 * @return array|null Keys lat, lng, address; null when the post has none.
 */
function wpgc_get_location( $post_id ) {
	global $wpdb;

	$row = $wpdb->get_row(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the site prefix.
			'SELECT lat, lng, address FROM ' . wpgc_table() . ' WHERE post_id = %d',
			absint( $post_id )
		),
		ARRAY_A
	);

	if ( ! $row ) {
		return null;
	}

	return array(
		'lat'     => (float) $row['lat'],
		'lng'     => (float) $row['lng'],
		'address' => $row['address'],
	);
}

/**
 * Remove a post's location.
 *
 * @param int $post_id Post ID.
 */
function wpgc_delete_location( $post_id ) {
	global $wpdb;
	$wpdb->delete( wpgc_table(), array( 'post_id' => absint( $post_id ) ), array( '%d' ) );
}
add_action( 'deleted_post', 'wpgc_delete_location' );
