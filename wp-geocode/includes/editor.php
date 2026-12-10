<?php
/**
 * The Location box on the post edit screen (block and classic editors).
 *
 * @package WP_Geocode
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes',
	function ( $post_type ) {
		if ( in_array( $post_type, wpgc_get_settings()['post_types'], true ) ) {
			add_meta_box( 'wpgc-location', __( 'Location', 'wp-geocode' ), 'wpgc_render_location_box', $post_type, 'normal', 'high' );
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		$screen = get_current_screen();

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true )
			|| ! in_array( $screen->post_type, wpgc_get_settings()['post_types'], true ) ) {
			return;
		}

		$url = plugins_url( 'assets/', WPGC_FILE );

		wp_enqueue_style( 'wpgc-leaflet', $url . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'wpgc-leaflet', $url . 'vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_style( 'wpgc-editor', $url . 'editor.css', array(), WPGC_VERSION );
		wp_enqueue_script( 'wpgc-editor', $url . 'editor.js', array( 'wpgc-leaflet' ), WPGC_VERSION, true );
		wp_localize_script(
			'wpgc-editor',
			'wpgcEditor',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'imageUrl' => $url . 'vendor/leaflet/images/',
				'tileUrl' => wpgc_get_settings()['tile_url'],
				'text'    => array(
					'searching'  => __( 'Looking up the address…', 'wp-geocode' ),
					/* translators: %s: the place that was matched. */
					'found'      => __( 'Found: %s. Check the pin, then save the post.', 'wp-geocode' ),
					'placed'     => __( 'Pin placed. Save the post to keep it.', 'wp-geocode' ),
					'removed'    => __( 'Location cleared. Save the post to keep this change.', 'wp-geocode' ),
					'badCoords'  => __( 'Those coordinates are not valid. Latitude is -90 to 90 and longitude is -180 to 180.', 'wp-geocode' ),
					'notFound'   => __( 'Warning: that address could not be found. Check it before publishing, enter GPS coordinates, or click the map to place the pin.', 'wp-geocode' ),
					'pressFind'  => __( 'Press Find to place the pin. Typing alone is not saved.', 'wp-geocode' ),
					'failed'     => __( 'The lookup failed. Reload the page and try again.', 'wp-geocode' ),
				),
			)
		);
	}
);

/**
 * Output the box.
 *
 * @param WP_Post $post Post being edited.
 */
function wpgc_render_location_box( $post ) {
	$location = wpgc_get_location( $post->ID );

	wp_nonce_field( 'wpgc_save_' . $post->ID, 'wpgc_nonce' );
	?>
	<div class="wpgc-box" data-post="<?php echo esc_attr( $post->ID ); ?>" data-lookup="<?php echo esc_attr( wp_create_nonce( 'wpgc_lookup_' . $post->ID ) ); ?>">
		<input type="hidden" name="wpgc_had_location" value="<?php echo $location ? '1' : '0'; ?>">

		<label for="wpgc-query"><?php esc_html_e( 'Address or GPS coordinates', 'wp-geocode' ); ?></label>
		<div class="wpgc-row">
			<input type="text" id="wpgc-query" class="widefat" autocomplete="off" placeholder="45.5021, -122.6444">
			<button type="button" class="button" id="wpgc-find"><?php esc_html_e( 'Find', 'wp-geocode' ); ?></button>
		</div>
		<p id="wpgc-status" role="status" aria-live="polite"></p>

		<div id="wpgc-map"></div>
		<p class="description"><?php esc_html_e( 'Click the map or drag the pin to correct the position.', 'wp-geocode' ); ?></p>

		<div class="wpgc-row">
			<label><?php esc_html_e( 'Latitude', 'wp-geocode' ); ?>
				<input type="text" inputmode="decimal" id="wpgc-lat" name="wpgc_lat" value="<?php echo $location ? esc_attr( $location['lat'] ) : ''; ?>">
			</label>
			<label><?php esc_html_e( 'Longitude', 'wp-geocode' ); ?>
				<input type="text" inputmode="decimal" id="wpgc-lng" name="wpgc_lng" value="<?php echo $location ? esc_attr( $location['lng'] ) : ''; ?>">
			</label>
			<button type="button" class="button-link-delete" id="wpgc-remove"><?php esc_html_e( 'Remove location', 'wp-geocode' ); ?></button>
		</div>

		<label for="wpgc-address"><?php esc_html_e( 'Address or label shown to visitors (optional)', 'wp-geocode' ); ?></label>
		<input type="text" id="wpgc-address" name="wpgc_address" class="widefat" maxlength="255" value="<?php echo $location ? esc_attr( $location['address'] ) : ''; ?>">
	</div>
	<?php
}

/**
 * Save the box's fields.
 *
 * @param int $post_id Post ID.
 */
function wpgc_save_location_box( $post_id ) {
	if ( ! isset( $_POST['wpgc_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpgc_nonce'] ) ), 'wpgc_save_' . $post_id )
		|| ! current_user_can( 'edit_post', $post_id )
		|| wp_is_post_autosave( $post_id )
		|| wp_is_post_revision( $post_id ) ) {
		return;
	}

	$lat     = isset( $_POST['wpgc_lat'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wpgc_lat'] ) ) ) : '';
	$lng     = isset( $_POST['wpgc_lng'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wpgc_lng'] ) ) ) : '';
	$address = isset( $_POST['wpgc_address'] ) ? sanitize_text_field( wp_unslash( $_POST['wpgc_address'] ) ) : '';

	if ( '' === $lat && '' === $lng ) {
		// Only delete what this screen showed, not a location added elsewhere since.
		if ( ! empty( $_POST['wpgc_had_location'] ) ) {
			wpgc_delete_location( $post_id );
		}
		return;
	}

	// Invalid values are rejected and any saved location is left alone.
	wpgc_set_location( $post_id, $lat, $lng, $address );
}
add_action( 'save_post', 'wpgc_save_location_box' );

add_action(
	'wp_ajax_wpgc_geocode',
	function () {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		check_ajax_referer( 'wpgc_lookup_' . $post_id, 'nonce' );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( null, 403 );
		}

		$result = wpgc_geocode( isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '' );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				)
			);
		}

		wp_send_json_success( $result );
	}
);
