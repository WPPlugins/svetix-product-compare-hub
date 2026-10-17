<?php
/**
 * Plugin Name:       Product Compare Hub
 * Plugin URI:        https://svetix.ch/spacetool/
 * Description:       Catalog, live search, filters and side-by-side comparison for any kind of product: define your own attribute groups, add products with descriptions, colors and image galleries, and let visitors compare them with a glossary of technical terms. Interface in 5 languages (English, Italian, French, German, Serbian).
 * Version:           1.2.5
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            SvetiX
 * Author URI:        https://svetix.ch
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       svetix-product-compare-hub
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SVPCX_VERSION', '1.2.5' );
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
 * resets the sample data every few minutes. The regular (sold) package
 * does not contain that file.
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
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-i18n.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-capabilities.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-license.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-schema.php';
		require_once SVPCX_PLUGIN_DIR . 'includes/class-pcx-glossary.php';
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
		// Pro edition files (absent from the free edition).
		foreach ( array( 'includes/class-pcx-pro.php', 'includes/class-pcx-pwa.php' ) as $pro_file ) {
			if ( file_exists( SVPCX_PLUGIN_DIR . $pro_file ) ) {
				require_once SVPCX_PLUGIN_DIR . $pro_file;
			}
		}
	}

	private function init_hooks() {
		register_activation_hook( SVPCX_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( SVPCX_PLUGIN_FILE, array( $this, 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'init_components' ) );
	}

	public function load_textdomain() {
		SVPCX_I18n::load_textdomain();
	}

	public function init_components() {
		SVPCX_Capabilities::instance();
		SVPCX_License::instance();
		SVPCX_Post_Type::instance();
		SVPCX_Glossary::instance();
		SVPCX_Meta_Boxes::instance();
		SVPCX_Admin::instance();
		SVPCX_Assets::instance();
		SVPCX_Shortcodes::instance();
		SVPCX_Ajax::instance();
		SVPCX_Template_Loader::instance();
		SVPCX_Limits::instance();
		if ( class_exists( 'SVPCX_PWA' ) ) {
			SVPCX_PWA::instance();
		}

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

		SVPCX_I18n::with_source(
			function () {
				SVPCX_Schema::instance()->maybe_seed_defaults();
				SVPCX_Glossary::instance()->maybe_seed_defaults();
			}
		);
		self::upgrade_labels();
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
		self::upgrade_labels();
		SVPCX_Capabilities::grant_to_admins();
		update_option( 'svpcx_version', SVPCX_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Installations made before 1.1.0 stored the default attribute and
	 * glossary names translated in the site language; they are turned back
	 * into English so every visitor sees them in the language they choose.
	 */
	public static function upgrade_labels() {
		$schema = get_option( SVPCX_Schema::OPTION_KEY, array() );
		if ( is_array( $schema ) && ! empty( $schema ) ) {
			foreach ( $schema as &$group ) {
				if ( isset( $group['title'] ) ) {
					$group['title'] = SVPCX_I18n::to_source( $group['title'] );
				}
				if ( ! empty( $group['attributes'] ) && is_array( $group['attributes'] ) ) {
					foreach ( $group['attributes'] as &$attr ) {
						if ( isset( $attr['label'] ) ) {
							$attr['label'] = SVPCX_I18n::to_source( $attr['label'] );
						}
					}
					unset( $attr );
				}
			}
			unset( $group );
			update_option( SVPCX_Schema::OPTION_KEY, $schema );
		}
		$terms = get_option( SVPCX_Glossary::OPTION_KEY, array() );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as &$term ) {
				if ( isset( $term['label'] ) ) {
					$term['label'] = SVPCX_I18n::to_source( $term['label'] );
				}
				if ( isset( $term['text'] ) ) {
					$term['text'] = SVPCX_I18n::to_source( $term['text'] );
				}
			}
			unset( $term );
			update_option( SVPCX_Glossary::OPTION_KEY, $terms );
		}
	}
}

function svpcx_run() {
	return SVPCX_Plugin::instance();
}
svpcx_run();
