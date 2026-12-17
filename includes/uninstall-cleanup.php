<?php
/**
 * Removes every trace of the plugin: products, brands, categories and
 * options. Called from the Freemius "after_uninstall" hook (regular
 * package) or from uninstall.php (demo package without Freemius).
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'svpcx_uninstall_cleanup' ) ) {
	function svpcx_uninstall_cleanup() {
		$ids = get_posts(
			array(
				'post_type'      => 'svpcx_product',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( array( 'svpcx_brand', 'svpcx_category' ) as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				register_taxonomy( $tax, 'svpcx_product' );
			}
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term_id ) {
					wp_delete_term( $term_id, $tax );
				}
			}
		}
		// Includes the options written by earlier versions (glossary, manual
		// order) so an installation upgraded to the Lite edition leaves nothing behind.
		foreach ( array( 'svpcx_settings', 'svpcx_schema', 'svpcx_version', 'svpcx_seed_requested', 'svpcx_activated_once', 'svpcx_demo_last_reset', 'svpcx_glossary_terms', 'svpcx_manual_product_order', 'svpcx_manual_brand_order' ) as $option ) {
			delete_option( $option );
		}
	}
}
