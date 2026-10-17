<?php
/**
 * Front-end CSS/JS, loaded only where needed, plus the data passed to the
 * script (AJAX URL, nonce, glossary, strings).
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Assets {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	private function should_enqueue() {
		if ( is_singular( SVPCX_POST_TYPE ) || is_post_type_archive( SVPCX_POST_TYPE ) || is_tax( SVPCX_TAXONOMY_BRAND ) || is_tax( SVPCX_TAXONOMY_CATEGORY ) ) {
			return true;
		}
		global $post;
		if ( $post instanceof WP_Post ) {
			foreach ( array( 'svpcx_catalog', 'svpcx_product', 'svpcx_compare' ) as $shortcode ) {
				if ( has_shortcode( $post->post_content, $shortcode ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public function enqueue() {
		if ( ! $this->should_enqueue() ) {
			return;
		}

		$settings = SVPCX_Admin::get_settings();

		if ( ! empty( $settings['load_google_fonts'] ) ) {
			wp_enqueue_style(
				'svpcx-google-fonts',
				'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap',
				array(),
				SVPCX_VERSION
			);
		}

		wp_enqueue_style( 'svpcx-public', SVPCX_PLUGIN_URL . 'public/css/public.css', array(), SVPCX_VERSION );
		wp_add_inline_style( 'svpcx-public', SVPCX_Admin::theme_inline_css( $settings ) );
		wp_enqueue_script( 'svpcx-public', SVPCX_PLUGIN_URL . 'public/js/public.js', array(), SVPCX_VERSION, true );

		$glossary = array();
		foreach ( SVPCX_Glossary::instance()->get_terms() as $key => $term ) {
			$glossary[ $key ] = array( 'label' => SVPCX_I18n::t( $term['label'] ), 'text' => SVPCX_I18n::t( $term['text'] ) );
		}

		wp_localize_script(
			'svpcx-public',
			'svpcxData',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'svpcx_public_nonce' ),
				'glossary'   => $glossary,
				'maxCompare' => (int) $settings['max_compare'],
				'lang'       => SVPCX_I18n::current(),
				'pwa'        => class_exists( 'SVPCX_PWA' ) ? SVPCX_PWA::script_data() : array( 'enabled' => 0 ),
				'i18n'       => array(
					/* translators: %d: maximum number of products that can be compared at once. */
					'compareLimit'   => __( 'You can compare up to %d products at a time.', 'svetix-product-compare-hub' ),
					'noResults'      => __( 'No product matches the selected filters.', 'svetix-product-compare-hub' ),
					'loading'        => __( 'Loading…', 'svetix-product-compare-hub' ),
					'selected'       => __( 'selected', 'svetix-product-compare-hub' ),
					'resultSingular' => __( 'result', 'svetix-product-compare-hub' ),
					'resultPlural'   => __( 'results', 'svetix-product-compare-hub' ),
					'installApp'     => __( 'Install app', 'svetix-product-compare-hub' ),
					'installHint'    => __( 'Add this catalog to your home screen: it opens like an app, full screen.', 'svetix-product-compare-hub' ),
					'iosHint'        => __( 'On iPhone/iPad: tap Share, then "Add to Home Screen".', 'svetix-product-compare-hub' ),
					'installed'      => __( 'App installed ✓', 'svetix-product-compare-hub' ),
				),
			)
		);
	}
}
