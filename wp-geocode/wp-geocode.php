<?php
/**
 * Plugin Name:       WP Geocode
 * Description:       Add locations to posts and let visitors find posts near them.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       wp-geocode
 *
 * @package WP_Geocode
 */

defined( 'ABSPATH' ) || exit;

define( 'WPGC_VERSION', '0.4.0' );
define( 'WPGC_DB_VERSION', '1' );
define( 'WPGC_FILE', __FILE__ );
define( 'WPGC_DIR', plugin_dir_path( __FILE__ ) );

require_once WPGC_DIR . 'includes/locations.php';
require_once WPGC_DIR . 'includes/settings.php';
require_once WPGC_DIR . 'includes/geocode.php';
require_once WPGC_DIR . 'includes/editor.php';
require_once WPGC_DIR . 'includes/search.php';
require_once WPGC_DIR . 'includes/display.php';

register_activation_hook( __FILE__, 'wpgc_install' );
add_action( 'plugins_loaded', 'wpgc_maybe_upgrade' );
