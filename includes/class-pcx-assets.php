<?php
/**
 * Front-end CSS/JS, loaded only where needed, plus the data passed to the
 * script (AJAX URL, nonce, strings). No external request: system fonts only.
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
			foreach ( array( 'svpcx_catalog', 'svpcx_product' ) as $shortcode ) {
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

		wp_enqueue_style( 'svpcx-public', SVPCX_PLUGIN_URL . 'public/css/public.css', array(), SVPCX_VERSION );
		wp_add_inline_style( 'svpcx-public', SVPCX_Admin::theme_inline_css( $settings ) );
		wp_enqueue_script( 'svpcx-public', SVPCX_PLUGIN_URL . 'public/js/public.js', array(), SVPCX_VERSION, true );

		wp_localize_script(
			'svpcx-public',
			'svpcxData',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'svpcx_public_nonce' ),
				'maxCompare' => (int) $settings['max_compare'],
				'i18n'       => array(
					/* translators: %d: maximum number of products that can be compared at once. */
					'compareLimit'   => __( 'You can compare up to %d products at a time.', 'svetix-product-compare-hub' ),
					'noResults'      => __( 'No product matches the selected filters.', 'svetix-product-compare-hub' ),
					'loading'        => __( 'Loading…', 'svetix-product-compare-hub' ),
					'selected'       => __( 'selected', 'svetix-product-compare-hub' ),
					'resultSingular' => __( 'result', 'svetix-product-compare-hub' ),
					'resultPlural'   => __( 'results', 'svetix-product-compare-hub' ),
				),
			)
		);
	}
}
