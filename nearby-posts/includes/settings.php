<?php
/**
 * Settings page under Settings > Nearby Posts.
 *
 * @package Nearby_Posts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 */
function wpgc_default_settings() {
	return array(
		'default_radius'     => 10,
		'radius_choices'     => array( 5, 10, 25, 50, 100 ),
		'units'              => 'mi',
		'post_types'         => array( 'post' ),
		'map_provider'       => 'osm',
		'tile_url'           => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'nominatim_url'      => 'https://nominatim.openstreetmap.org/search',
		'google_browser_key' => '',
		'google_server_key'  => '',
		'google_map_id'      => '',
		'delete_data'        => 0,
		'results_page'       => 0,
		'show_on_posts'      => 1,
		'layout'             => 'list',
		'columns'            => 3,
		'card_style'         => 'compact',
	);
}

/**
 * Saved settings merged over the defaults.
 */
function wpgc_get_settings() {
	return wp_parse_args( get_option( 'wpgc_settings', array() ), wpgc_default_settings() );
}

/**
 * Clean submitted settings. Safe to run more than once on the same input.
 *
 * @param mixed $input Submitted values.
 * @return array
 */
function wpgc_sanitize_settings( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$defaults = wpgc_default_settings();
	$current  = wpgc_get_settings();
	$clean    = array();

	$radius                  = isset( $input['default_radius'] ) ? absint( $input['default_radius'] ) : 0;
	$clean['default_radius'] = $radius ? $radius : $defaults['default_radius'];

	$choices = isset( $input['radius_choices'] ) ? $input['radius_choices'] : array();
	$choices = is_array( $choices ) ? $choices : explode( ',', $choices );
	$choices = array_filter( array_map( 'absint', $choices ) );
	$choices = $choices ? $choices : $defaults['radius_choices'];

	// The default must be one of the choices visitors can pick.
	$choices[] = $clean['default_radius'];
	$choices   = array_unique( $choices );
	sort( $choices );
	$clean['radius_choices'] = $choices;

	$clean['units'] = isset( $input['units'] ) && 'km' === $input['units'] ? 'km' : 'mi';

	$types               = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();
	$types               = array_values( array_intersect( $types, get_post_types( array( 'public' => true ) ) ) );
	$clean['post_types'] = $types ? $types : $defaults['post_types'];

	$clean['map_provider'] = isset( $input['map_provider'] ) && 'google' === $input['map_provider'] ? 'google' : 'osm';

	// The tile URL holds {z}/{x}/{y} placeholders, which URL escaping would strip.
	$tile_url          = isset( $input['tile_url'] ) ? sanitize_text_field( $input['tile_url'] ) : '';
	$clean['tile_url'] = 0 === strpos( $tile_url, 'https://' ) ? $tile_url : $defaults['tile_url'];

	$nominatim              = isset( $input['nominatim_url'] ) ? esc_url_raw( $input['nominatim_url'], array( 'https' ) ) : '';
	$clean['nominatim_url'] = $nominatim ? $nominatim : $defaults['nominatim_url'];

	$clean['google_browser_key'] = isset( $input['google_browser_key'] ) ? sanitize_text_field( $input['google_browser_key'] ) : '';

	$clean['google_map_id'] = isset( $input['google_map_id'] ) ? sanitize_text_field( $input['google_map_id'] ) : '';

	// The server key is never printed back to the page, so blank means "keep it".
	$server_key = isset( $input['google_server_key'] ) ? sanitize_text_field( $input['google_server_key'] ) : '';
	if ( ! empty( $input['remove_server_key'] ) ) {
		$server_key = '';
	} elseif ( '' === $server_key ) {
		$server_key = $current['google_server_key'];
	}
	$clean['google_server_key'] = $server_key;

	$clean['delete_data']   = empty( $input['delete_data'] ) ? 0 : 1;
	$clean['show_on_posts'] = empty( $input['show_on_posts'] ) ? 0 : 1;
	$clean['results_page'] = isset( $input['results_page'] ) ? absint( $input['results_page'] ) : 0;
	$clean['layout']       = isset( $input['layout'] ) && 'grid' === $input['layout'] ? 'grid' : 'list';
	$columns               = isset( $input['columns'] ) ? absint( $input['columns'] ) : 0;
	$clean['columns']      = in_array( $columns, array( 2, 3, 4 ), true ) ? $columns : 3;
	$clean['card_style']   = isset( $input['card_style'] ) && 'large' === $input['card_style'] ? 'large' : 'compact';

	return $clean;
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'wpgc',
			'wpgc_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'wpgc_sanitize_settings',
				'default'           => wpgc_default_settings(),
			)
		);
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'Nearby Posts', 'nearby-posts' ),
			__( 'Nearby Posts', 'nearby-posts' ),
			'manage_options',
			'wpgc-settings',
			'wpgc_render_settings_page'
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( WPGC_FILE ),
	function ( $links ) {
		$url = admin_url( 'options-general.php?page=wpgc-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'nearby-posts' ) . '</a>' );
		return $links;
	}
);

/**
 * Output the settings form.
 */
function wpgc_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$s     = wpgc_get_settings();
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'] );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Nearby Posts', 'nearby-posts' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'wpgc' ); ?>

			<h2><?php esc_html_e( 'Posts', 'nearby-posts' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Location on posts', 'nearby-posts' ); ?></th>
					<td>
						<label><input type="checkbox" name="wpgc_settings[show_on_posts]" value="1" <?php checked( $s['show_on_posts'] ); ?>> <?php esc_html_e( 'Show a map and directions link under each post that has a location', 'nearby-posts' ); ?></label>
						<p class="description"><?php esc_html_e( 'To choose the spot yourself, put the [wpgc_map] shortcode in the post. It adds no heading.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Search', 'nearby-posts' ); ?></h2>
			<p><?php esc_html_e( 'Add the search form to any page with the "Nearby search" block or the [wpgc_search] shortcode.', 'nearby-posts' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpgc-results-page"><?php esc_html_e( 'Results page', 'nearby-posts' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'id'                => 'wpgc-results-page',
								'name'              => 'wpgc_settings[results_page]',
								'selected'          => (int) $s['results_page'],
								'show_option_none'  => esc_html__( 'The page the form is on', 'nearby-posts' ),
								'option_none_value' => '0',
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'A page chosen here must contain the search block or shortcode.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-layout"><?php esc_html_e( 'Results layout', 'nearby-posts' ); ?></label></th>
					<td>
						<select id="wpgc-layout" name="wpgc_settings[layout]">
							<option value="list" <?php selected( $s['layout'], 'list' ); ?>><?php esc_html_e( 'List', 'nearby-posts' ); ?></option>
							<option value="grid" <?php selected( $s['layout'], 'grid' ); ?>><?php esc_html_e( 'Grid of cards with photos', 'nearby-posts' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Cards show each post\'s featured image.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-columns"><?php esc_html_e( 'Cards per row', 'nearby-posts' ); ?></label></th>
					<td>
						<select id="wpgc-columns" name="wpgc_settings[columns]">
							<?php foreach ( array( 2, 3, 4 ) as $count ) : ?>
								<option value="<?php echo esc_attr( $count ); ?>" <?php selected( (int) $s['columns'], $count ); ?>><?php echo esc_html( $count ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'The most across. Narrow screens and narrow page layouts show fewer.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-card-style"><?php esc_html_e( 'Card style', 'nearby-posts' ); ?></label></th>
					<td>
						<select id="wpgc-card-style" name="wpgc_settings[card_style]">
							<option value="compact" <?php selected( $s['card_style'], 'compact' ); ?>><?php esc_html_e( 'Compact, small photo beside the name', 'nearby-posts' ); ?></option>
							<option value="large" <?php selected( $s['card_style'], 'large' ); ?>><?php esc_html_e( 'Large photo on top', 'nearby-posts' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-default-radius"><?php esc_html_e( 'Default radius', 'nearby-posts' ); ?></label></th>
					<td><input type="number" min="1" step="1" class="small-text" id="wpgc-default-radius" name="wpgc_settings[default_radius]" value="<?php echo esc_attr( $s['default_radius'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-radius-choices"><?php esc_html_e( 'Radius choices', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="wpgc-radius-choices" name="wpgc_settings[radius_choices]" value="<?php echo esc_attr( implode( ', ', $s['radius_choices'] ) ); ?>">
						<p class="description"><?php esc_html_e( 'Whole numbers separated by commas.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-units"><?php esc_html_e( 'Distance units', 'nearby-posts' ); ?></label></th>
					<td>
						<select id="wpgc-units" name="wpgc_settings[units]">
							<option value="mi" <?php selected( $s['units'], 'mi' ); ?>><?php esc_html_e( 'Miles', 'nearby-posts' ); ?></option>
							<option value="km" <?php selected( $s['units'], 'km' ); ?>><?php esc_html_e( 'Kilometres', 'nearby-posts' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Post types with locations', 'nearby-posts' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( $types as $type ) : ?>
								<label>
									<input type="checkbox" name="wpgc_settings[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $s['post_types'], true ) ); ?>>
									<?php echo esc_html( $type->labels->name ); ?>
								</label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Maps', 'nearby-posts' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpgc-provider"><?php esc_html_e( 'Map service', 'nearby-posts' ); ?></label></th>
					<td>
						<select id="wpgc-provider" name="wpgc_settings[map_provider]">
							<option value="osm" <?php selected( $s['map_provider'], 'osm' ); ?>><?php esc_html_e( 'OpenStreetMap (no key needed)', 'nearby-posts' ); ?></option>
							<option value="google" <?php selected( $s['map_provider'], 'google' ); ?>><?php esc_html_e( 'Google Maps (your own keys)', 'nearby-posts' ); ?></option>
						</select>
						<?php if ( 'google' === $s['map_provider'] && 'google' !== wpgc_map_provider() ) : ?>
							<p class="description"><strong><?php esc_html_e( 'Visitors still see OpenStreetMap until both Google keys are saved.', 'nearby-posts' ); ?></strong></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Google needs both keys below. The post editor always uses OpenStreetMap.', 'nearby-posts' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-tile-url"><?php esc_html_e( 'Map tile URL', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="text" class="large-text code" id="wpgc-tile-url" name="wpgc_settings[tile_url]" value="<?php echo esc_attr( $s['tile_url'] ); ?>">
						<p class="description">
							<a href="https://operations.osmfoundation.org/policies/tiles/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'OpenStreetMap tile usage policy', 'nearby-posts' ); ?></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-nominatim"><?php esc_html_e( 'Address lookup URL', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="url" class="large-text code" id="wpgc-nominatim" name="wpgc_settings[nominatim_url]" value="<?php echo esc_attr( $s['nominatim_url'] ); ?>">
						<p class="description">
							<?php esc_html_e( 'The public OpenStreetMap service has limited capacity: at most one request per second, no autocomplete, and access can be withdrawn. You are responsible for following its rules.', 'nearby-posts' ); ?>
							<a href="https://operations.osmfoundation.org/policies/nominatim/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the usage policy', 'nearby-posts' ); ?></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-browser-key"><?php esc_html_e( 'Google browser key', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="wpgc-browser-key" name="wpgc_settings[google_browser_key]" value="<?php echo esc_attr( $s['google_browser_key'] ); ?>" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Draws the map. Visitors can see this key, so restrict it to your site address.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-map-id"><?php esc_html_e( 'Google map ID', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="wpgc-map-id" name="wpgc_settings[google_map_id]" value="<?php echo esc_attr( $s['google_map_id'] ); ?>">
						<p class="description"><?php esc_html_e( 'From Google Cloud, under Map Management. Left blank, a Google test ID is used, which is not meant for a live site.', 'nearby-posts' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpgc-server-key"><?php esc_html_e( 'Google server key', 'nearby-posts' ); ?></label></th>
					<td>
						<input type="password" class="regular-text code" id="wpgc-server-key" name="wpgc_settings[google_server_key]" value="" autocomplete="new-password">
						<p class="description">
							<?php
							echo esc_html(
								$s['google_server_key']
									? __( 'A key is saved. Leave blank to keep it.', 'nearby-posts' )
									: __( 'Looks up visitor addresses with the Geocoding API. Restrict it to your server, and set a daily quota in Google Cloud.', 'nearby-posts' )
							);
							?>
						</p>
						<?php if ( $s['google_server_key'] ) : ?>
							<label><input type="checkbox" name="wpgc_settings[remove_server_key]" value="1"> <?php esc_html_e( 'Remove the saved key', 'nearby-posts' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Data', 'nearby-posts' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'When uninstalling', 'nearby-posts' ); ?></th>
					<td><label><input type="checkbox" name="wpgc_settings[delete_data]" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete all saved locations and settings', 'nearby-posts' ); ?></label></td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
