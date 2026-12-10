<?php
/**
 * Uninstall. Data is kept unless the site owner opted to delete it.
 *
 * @package WP_Geocode
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wpgc_settings = get_option( 'wpgc_settings', array() );

if ( empty( $wpgc_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from the site prefix.
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wpgc_locations' );

delete_option( 'wpgc_settings' );
delete_option( 'wpgc_db_version' );
delete_option( 'wpgc_next_lookup' );
