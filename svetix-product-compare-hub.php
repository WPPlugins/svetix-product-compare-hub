<?php
/**
 * Plugin Name:       Product Compare Hub – Product Comparison Table & Catalog
 * Plugin URI:        https://svetix.ch/spacetool/
 * Description:       Product catalog with search, filters and side-by-side comparison for any kind of product: define your own attribute groups, add products and let visitors filter and compare them. Lite edition.
 * Version:           1.3.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            SvetiX
 * Author URI:        https://svetix.ch
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       svetix-product-compare-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SVPCX_VERSION', '1.3.0' );
define( 'SVPCX_PLUGIN_FILE', __FILE__ );
define( 'SVPCX_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SVPCX_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SVPCX_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SVPCX_TEXTDOMAIN', 'svetix-product-compare-hub' );
define( 'SVPCX_POST_TYPE', 'svpcx_product' );
define( 'SVPCX_TAXONOMY_BRAND', 'svpcx_brand' );
define( 'SVPCX_TAXONOMY_CATEGORY', 'svpcx_category' );

/*
 * Demo build: the file includes/demo-mode.php exists only in the DEMO
 * package installed on the showcase site. It defines SVPCX_DEMO_MODE and
 * resets the sample data every few minutes. The regular package does not
 * contain that file.
 */
if ( file_exists( SVPCX_PLUGIN_DIR . 'includes/demo-mode.php' ) ) {
	require_once SVPCX_PLUGIN_DIR . 'includes/demo-mode.php';
}
if ( ! defined( 'SVPCX_DEMO_MODE' ) ) {
	define( 'SVPCX_DEMO_MODE', false );
}

/*
 * Optional Freemius SDK. Not loaded in the demo build.
 */
if ( ! SVPCX_DEMO_MODE && file_exists( SVPCX_PLUGIN_DIR . 'includes/freemius-init.php' ) ) {
	require_once SVPCX_PLUGIN_DIR . 'includes/freemius-init.php';
}

final class SVPCX_Plugin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}

	private function includes() {
		require_once SVPCX_PLUGIN_DIR . 'includes/kses.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-capabilities.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-license.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-schema.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-post-type.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-render.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-meta-boxes.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-admin.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-assets.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-shortcodes.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-ajax.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-template-loader.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-demo-data.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-limits.php';
	}

	private function init_hooks() {
		register_activation_hook( SVPCX_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( SVPCX_PLUGIN_FILE, array( $this, 'deactivate' ) );

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'init_components' ) );
	}

	/**
	 * Standard WordPress i18n: translations come from translate.wordpress.org
	 * language packs (wp-content/languages/plugins) for the site language.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( SVPCX_TEXTDOMAIN );
	}

	public function init_components() {
		SVPCX_Capabilities::instance();
		SVPCX_License::instance();
		SVPCX_Post_Type::instance();
		SVPCX_Meta_Boxes::instance();
		SVPCX_Admin::instance();
		SVPCX_Assets::instance();
		SVPCX_Shortcodes::instance();
		SVPCX_Ajax::instance();
		SVPCX_Template_Loader::instance();
		SVPCX_Limits::instance();

		if ( SVPCX_DEMO_MODE && class_exists( 'SVPCX_Demo_Mode' ) ) {
			SVPCX_Demo_Mode::instance();
		}

		// Sample data requested from the Settings page is inserted on 'init'
		// (taxonomies must already be registered).
		add_action( 'init', array( 'SVPCX_Demo_Data', 'maybe_seed_on_init' ), 20 );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 21 );
	}

	public function activate() {
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-post-type.php';
		SVPCX_Post_Type::instance()->register_post_type();
		SVPCX_Post_Type::instance()->register_taxonomies();
		SVPCX_Capabilities::grant_to_admins();

		if ( false === get_option( 'svpcx_settings' ) ) {
			update_option( 'svpcx_settings', SVPCX_Admin::get_settings() );
		}

		SVPCX_Schema::instance()->maybe_seed_defaults();
		self::upgrade_data();
		update_option( 'svpcx_version', SVPCX_VERSION );

		// A fresh installation gets the sample catalog so the site owner can
		// see the plugin working right away (removable with one click from
		// Settings > Tools).
		if ( ! get_option( 'svpcx_activated_once' ) ) {
			update_option( 'svpcx_seed_requested', 1 );
			update_option( 'svpcx_activated_once', 1 );
		}

		flush_rewrite_rules();
	}

	public function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Runs once after an update (the plugin files are replaced without the
	 * activation hook firing).
	 */
	public function maybe_upgrade() {
		if ( get_option( 'svpcx_version' ) === SVPCX_VERSION ) {
			return;
		}
		self::upgrade_data();
		SVPCX_Capabilities::grant_to_admins();
		update_option( 'svpcx_version', SVPCX_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Brings data written by earlier editions in line with the Lite edition.
	 * Nothing is deleted from the database: settings that no longer exist are
	 * mapped to the closest Lite value, and products whose only picture lived
	 * in a colour variant get it copied into the single "main image" field so
	 * they stay visible in the catalog.
	 */
	public static function upgrade_data() {
		$saved = get_option( 'svpcx_settings', array() );
		if ( is_array( $saved ) && ! empty( $saved ) ) {
			update_option( 'svpcx_settings', SVPCX_Admin::sanitize_settings( $saved ) );
			SVPCX_Admin::flush_cache();
		}

		$ids = get_posts(
			array(
				'post_type'      => SVPCX_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			if ( '' !== SVPCX_Render::get_main_image( $id ) || has_post_thumbnail( $id ) ) {
				continue;
			}
			$legacy = get_post_meta( $id, '_svpcx_colors', true );
			if ( is_array( $legacy ) ) {
				foreach ( $legacy as $variant ) {
					if ( ! empty( $variant['images'][0] ) && is_string( $variant['images'][0] ) ) {
						update_post_meta( $id, '_svpcx_cover_image', SVPCX_Render::sanitize_image_url( $variant['images'][0] ) );
						break;
					}
				}
			}
		}
	}
}

function svpcx_run() {
	return SVPCX_Plugin::instance();
}
svpcx_run();
