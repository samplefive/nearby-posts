<?php
/**
 * Uninstall. Data is kept unless the site owner opted to delete it.
 *
 * @package Nearby_Posts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete one site's data, if that site asked for it.
 */
function wpgc_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'wpgc_settings', array() );

	if ( empty( $settings['delete_data'] ) ) {
		return;
	}

	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wpgc_locations' ) );

	delete_option( 'wpgc_settings' );
	delete_option( 'wpgc_db_version' );
	delete_option( 'wpgc_next_lookup' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpgc_site_id ) {
		switch_to_blog( $wpgc_site_id );
		wpgc_uninstall_site();
		restore_current_blog();
	}
} else {
	wpgc_uninstall_site();
}
