<?php
/**
 * What visitors see: the search form and results, and each post's own location.
 *
 * @package Nearby_Posts
 */

defined( 'ABSPATH' ) || exit;

const WPGC_PER_PAGE       = 10;
const WPGC_PER_PAGE_CARDS = 12; // Fills rows of two, three or four.

add_action(
	'init',
	function () {
		$url    = plugins_url( 'assets/', WPGC_FILE );
		$vendor = $url . 'vendor/';

		wp_register_style( 'wpgc-leaflet', $vendor . 'leaflet/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'wpgc-leaflet', $vendor . 'leaflet/leaflet.js', array(), '1.9.4', true );
		wp_register_style( 'wpgc-cluster', $vendor . 'markercluster/MarkerCluster.Default.css', array( 'wpgc-leaflet' ), '2.0.0' );
		wp_register_script( 'wpgc-cluster', $vendor . 'markercluster/leaflet.markercluster-global.js', array( 'wpgc-leaflet' ), '2.0.0', true );
		wp_register_style( 'wpgc-search', $url . 'search.css', array(), WPGC_VERSION );
		wp_register_script( 'wpgc-search', $url . 'search.js', array(), WPGC_VERSION, true );
		wp_register_script( 'wpgc-block', $url . 'block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), WPGC_VERSION, true );

		add_shortcode( 'wpgc_search', 'wpgc_render_search' );
		add_shortcode( 'wpgc_map', 'wpgc_map_shortcode' );

		register_block_type(
			'nearby-posts/search',
			array(
				'api_version'     => 3,
				'editor_script'   => 'wpgc-block',
				'render_callback' => 'wpgc_render_search_block',
				'supports'        => array( 'align' => array( 'wide', 'full' ) ),
			)
		);
	}
);

/**
 * The block adds a wrapper so that wide and full alignment work, which gives
 * the cards more room than a theme's text column.
 *
 * @return string
 */
function wpgc_render_search_block() {
	return '<div ' . get_block_wrapper_attributes() . '>' . wpgc_render_search() . '</div>';
}

/**
 * Read the search from the address bar. Searching changes nothing, so there is
 * no nonce; every value is validated.
 *
 * @return array Keys query, lat, lng, radius, page.
 */
function wpgc_read_request() {
	$settings = wpgc_get_settings();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$get = function ( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) ) : '';
	};
	// phpcs:enable

	$lat    = $get( 'wpgc_lat' );
	$lng    = $get( 'wpgc_lng' );
	$valid  = is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180;
	$radius = absint( $get( 'wpgc_radius' ) );

	return array(
		// WordPress provides mb_substr() where PHP does not.
		'query'  => mb_substr( $get( 'wpgc_q' ), 0, 200 ),
		'lat'    => $valid ? (float) $lat : null,
		'lng'    => $valid ? (float) $lng : null,
		'radius' => in_array( $radius, $settings['radius_choices'], true ) ? $radius : $settings['default_radius'],
		'page'   => max( 1, absint( $get( 'wpgc_page' ) ) ),
	);
}

/**
 * Render the form, followed by results when this page should show them.
 *
 * @return string
 */
function wpgc_render_search() {
	wpgc_enqueue_map();

	$settings = wpgc_get_settings();
	$request  = wpgc_read_request();
	$results  = (int) $settings['results_page'];
	$here     = ! $results || get_queried_object_id() === $results;
	$action   = $results ? get_permalink( $results ) : get_permalink();

	$html = wpgc_render_form( $request, (string) $action, $settings );

	if ( $here && ( '' !== $request['query'] || null !== $request['lat'] ) ) {
		$html .= wpgc_render_results( $request, $settings );
	}

	// Keep the automatic paragraph filter from adding tags inside the markup.
	return preg_replace( '/>\s+</', '><', $html );
}

/**
 * The search form.
 *
 * @param array  $request  Current search.
 * @param string $action   Page the form submits to.
 * @param array  $settings Plugin settings.
 * @return string
 */
function wpgc_render_form( $request, $action, $settings ) {
	$id    = wp_unique_id( 'wpgc-' );
	$unit  = 'km' === $settings['units'] ? __( 'km', 'nearby-posts' ) : __( 'miles', 'nearby-posts' );
	$extra = array();

	// A GET form drops the action's own query string, as used by plain permalinks.
	wp_parse_str( (string) wp_parse_url( $action, PHP_URL_QUERY ), $extra );

	ob_start();
	?>
	<form class="wpgc-search" method="get" action="<?php echo esc_url( $action . '#wpgc-results' ); ?>" role="search">
		<?php foreach ( $extra as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endforeach; ?>
		<div class="wpgc-field wpgc-field-address">
			<label for="<?php echo esc_attr( $id ); ?>-q"><?php esc_html_e( 'Address', 'nearby-posts' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>-q" name="wpgc_q" maxlength="200" value="<?php echo esc_attr( $request['query'] ); ?>" placeholder="<?php esc_attr_e( 'Type an address', 'nearby-posts' ); ?>">
		</div>
		<div class="wpgc-field">
			<label for="<?php echo esc_attr( $id ); ?>-radius"><?php esc_html_e( 'Radius', 'nearby-posts' ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>-radius" name="wpgc_radius">
				<?php foreach ( $settings['radius_choices'] as $choice ) : ?>
					<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $choice, $request['radius'] ); ?>><?php echo esc_html( $choice . ' ' . $unit ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<input type="hidden" name="wpgc_lat" value="<?php echo esc_attr( (string) $request['lat'] ); ?>">
		<input type="hidden" name="wpgc_lng" value="<?php echo esc_attr( (string) $request['lng'] ); ?>">
		<button type="submit" class="wp-element-button"><?php esc_html_e( 'Search', 'nearby-posts' ); ?></button>
		<button type="button" class="wp-element-button wpgc-locate" hidden data-working="<?php esc_attr_e( 'Finding you…', 'nearby-posts' ); ?>" data-failed="<?php esc_attr_e( 'Your location is not available. Type an address instead.', 'nearby-posts' ); ?>"><?php esc_html_e( 'Use my location', 'nearby-posts' ); ?></button>
		<p class="wpgc-form-status" role="status" aria-live="polite"></p>
	</form>
	<?php
	return ob_get_clean();
}

/**
 * Map of every match, then a paginated list.
 *
 * @param array $request  Current search.
 * @param array $settings Plugin settings.
 * @return string
 */
function wpgc_render_results( $request, $settings ) {
	if ( '' !== $request['query'] ) {
		$point = wpgc_geocode_visitor( $request['query'] );

		if ( is_wp_error( $point ) ) {
			return '<div id="wpgc-results" class="wpgc-results"><p>' . esc_html( $point->get_error_message() ) . '</p></div>';
		}

		$from = $request['query'];
	} else {
		$point = $request;
		$from  = __( 'your location', 'nearby-posts' );
	}

	$found = wpgc_find_nearby( $point['lat'], $point['lng'], $request['radius'], $settings['units'] );
	$total = count( $found );
	$unit  = 'km' === $settings['units'] ? __( 'km', 'nearby-posts' ) : __( 'miles', 'nearby-posts' );

	_prime_post_caches( wp_list_pluck( $found, 'post_id' ), false, true );

	$pins = array();
	foreach ( $found as $item ) {
		$thumb  = get_the_post_thumbnail_url( $item['post_id'], 'thumbnail' );
		$pins[] = array(
			'lat'        => $item['lat'],
			'lng'        => $item['lng'],
			'title'      => html_entity_decode( get_the_title( $item['post_id'] ), ENT_QUOTES, 'UTF-8' ),
			'url'        => get_permalink( $item['post_id'] ),
			'thumb'      => $thumb ? $thumb : '',
			'distance'   => number_format_i18n( $item['distance'], 1 ) . ' ' . $unit,
			'directions' => wpgc_directions_url( $item['lat'], $item['lng'] ),
		);
	}

	$data = wpgc_map_data( $pins, array( $point['lat'], $point['lng'] ), $settings );

	$grid     = 'grid' === $settings['layout'];
	$per_page = $grid ? WPGC_PER_PAGE_CARDS : WPGC_PER_PAGE;
	$pages    = (int) ceil( $total / $per_page );
	$page     = min( $request['page'], max( 1, $pages ) );
	$start    = ( $page - 1 ) * $per_page;

	ob_start();
	?>
	<div id="wpgc-results" class="wpgc-results">
		<p class="wpgc-summary">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of results, 2: radius, 3: unit, 4: where the search was centred. */
					_n( '%1$s result within %2$s %3$s of %4$s', '%1$s results within %2$s %3$s of %4$s', $total, 'nearby-posts' ),
					number_format_i18n( $total ),
					number_format_i18n( $request['radius'] ),
					$unit,
					$from
				)
			);
			?>
		</p>
		<div class="wpgc-map"></div>
		<script type="application/json" class="wpgc-map-data"><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<?php if ( $total ) : ?>
			<ol class="<?php echo esc_attr( $grid ? 'wpgc-grid wpgc-' . $settings['card_style'] : 'wpgc-list' ); ?>"<?php echo $grid ? ' style="' . esc_attr( '--wpgc-columns:' . (int) $settings['columns'] ) . '"' : ''; ?> start="<?php echo esc_attr( $start + 1 ); ?>">
				<?php foreach ( array_slice( $pins, $start, $per_page ) as $index => $pin ) : ?>
					<?php $item = $found[ $start + $index ]; ?>
					<li>
						<?php if ( $grid && has_post_thumbnail( $item['post_id'] ) ) : ?>
							<a class="wpgc-photo" href="<?php echo esc_url( $pin['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo get_the_post_thumbnail( $item['post_id'], 'medium', array( 'alt' => '' ) ); ?></a>
						<?php endif; ?>
						<a class="wpgc-title" href="<?php echo esc_url( $pin['url'] ); ?>"><?php echo esc_html( $pin['title'] ); ?></a>
						<span class="wpgc-distance"><?php echo esc_html( $pin['distance'] ); ?></span>
						<span class="wpgc-address"><?php echo esc_html( wpgc_location_text( $item ) ); ?></span>
						<a class="wpgc-directions" href="<?php echo esc_url( $pin['directions'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get directions', 'nearby-posts' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="wpgc-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'         => add_query_arg( 'wpgc_page', '%#%' ),
							'format'       => '',
							'current'      => $page,
							'total'        => $pages,
							'add_fragment' => '#wpgc-results',
						)
					)
				);
				?>
			</nav>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/** Load the map scripts and styles. */
function wpgc_enqueue_map() {
	// Leaflet is only needed for OpenStreetMap; Google's script is loaded by search.js.
	if ( 'osm' === wpgc_map_provider() ) {
		wp_enqueue_style( 'wpgc-cluster' );
		wp_enqueue_script( 'wpgc-cluster' );
	}
	wp_enqueue_style( 'wpgc-search' );
	wp_enqueue_script( 'wpgc-search' );
}

/**
 * What search.js needs to draw a map.
 *
 * @param array      $pins     Pins.
 * @param array|null $centre   Searched point, or null for a single post's map.
 * @param array      $settings Plugin settings.
 * @return array
 */
function wpgc_map_data( $pins, $centre, $settings ) {
	$data = array(
		'centre'     => $centre,
		'pins'       => $pins,
		'tileUrl'    => $settings['tile_url'],
		'imageUrl'   => plugins_url( 'assets/vendor/leaflet/images/', WPGC_FILE ),
		'directions' => __( 'Get directions', 'nearby-posts' ),
		'provider'   => wpgc_map_provider(),
	);

	if ( 'google' === $data['provider'] ) {
		$data['googleKey'] = $settings['google_browser_key'];
		// Google's markers need a map ID; this one is Google's own for testing.
		$data['mapId'] = $settings['google_map_id'] ? $settings['google_map_id'] : 'DEMO_MAP_ID';
		/* translators: %s: number of places in a group. */
		$data['group'] = __( '%s places. Click to zoom in.', 'nearby-posts' );
	}

	return $data;
}

/**
 * [wpgc_map]: placed by the author, so no heading is added. details="no" leaves
 * out the address and coordinates, for posts that already list them.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function wpgc_map_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'details' => 'yes' ), $atts, 'wpgc_map' );

	return wpgc_render_post_location( false, 'no' !== $atts['details'] );
}

/**
 * The current post's map and directions link.
 *
 * @param bool $heading Whether to add a "Location" heading.
 * @param bool $details Whether to show the address and coordinates.
 * @return string Empty when the post has no location.
 */
function wpgc_render_post_location( $heading = true, $details = true ) {
	$post_id  = get_the_ID();
	$location = $post_id && ! post_password_required( $post_id ) ? wpgc_get_location( $post_id ) : null;

	if ( ! $location ) {
		return '';
	}

	wpgc_enqueue_map();

	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$pin   = array(
		'lat'   => $location['lat'],
		'lng'   => $location['lng'],
		'title' => $title,
	);
	$data  = wpgc_map_data( array( $pin ), null, wpgc_get_settings() );
	$point = round( $location['lat'], 6 ) . ', ' . round( $location['lng'], 6 );

	ob_start();
	?>
	<div class="wpgc-results wpgc-post-location">
		<?php if ( $heading ) : ?>
			<h2><?php esc_html_e( 'Location', 'nearby-posts' ); ?></h2>
		<?php endif; ?>
		<?php if ( $details ) : ?>
			<div class="wpgc-details">
				<?php if ( '' !== $location['address'] ) : ?>
					<span class="wpgc-address"><?php echo esc_html( $location['address'] ); ?></span>
				<?php endif; ?>
				<span class="wpgc-coords"><?php echo esc_html( $point ); ?></span>
			</div>
		<?php endif; ?>
		<div class="wpgc-map"></div>
		<script type="application/json" class="wpgc-map-data"><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<p><a class="wpgc-directions" href="<?php echo esc_url( wpgc_directions_url( $location['lat'], $location['lng'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get directions', 'nearby-posts' ); ?></a></p>
	</div>
	<?php
	return preg_replace( '/>\s+</', '><', ob_get_clean() );
}

/*
 * Add the location under a post on its own page. Runs after paragraphs and
 * shortcodes are processed.
 */
add_filter(
	'the_content',
	function ( $content ) {
		$settings = wpgc_get_settings();

		if ( ! $settings['show_on_posts']
			|| ! is_singular( $settings['post_types'] )
			|| ! in_the_loop()
			|| ! is_main_query()
			|| get_the_ID() !== get_queried_object_id()
			|| doing_filter( 'get_the_excerpt' )
			// The author placed it by hand.
			|| has_shortcode( (string) get_post_field( 'post_content', get_the_ID() ), 'wpgc_map' )
			/**
			 * Return false to leave the location off a post, for example when
			 * something else already shows it there.
			 */
			|| ! apply_filters( 'wpgc_add_location_to_post', true, get_the_ID() )
		) {
			return $content;
		}

		return $content . wpgc_render_post_location();
	},
	20
);

/**
 * The address or label, or the GPS coordinates when there is neither, so
 * visitors can always copy a location into their own maps app.
 *
 * @param array $location Keys lat, lng, address.
 * @return string
 */
function wpgc_location_text( $location ) {
	return '' !== $location['address'] ? $location['address'] : round( $location['lat'], 6 ) . ', ' . round( $location['lng'], 6 );
}

/**
 * Directions link. Needs no key and opens the maps app on phones.
 *
 * @param float $lat Latitude.
 * @param float $lng Longitude.
 * @return string
 */
function wpgc_directions_url( $lat, $lng ) {
	return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $lat . ',' . $lng );
}
