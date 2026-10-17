<?php
/**
 * Public AJAX endpoints: catalog filtering and comparison table.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Ajax {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_svpcx_filter_catalog', array( $this, 'filter_catalog' ) );
		add_action( 'wp_ajax_nopriv_svpcx_filter_catalog', array( $this, 'filter_catalog' ) );
		add_action( 'wp_ajax_svpcx_get_compare', array( $this, 'get_compare' ) );
		add_action( 'wp_ajax_nopriv_svpcx_get_compare', array( $this, 'get_compare' ) );
	}

	public function filter_catalog() {
		check_ajax_referer( 'svpcx_public_nonce', 'nonce' );

		$brand    = isset( $_POST['brand'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['brand'] ) ) : array();
		$category = isset( $_POST['category'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['category'] ) ) : array();
		$model    = isset( $_POST['model'] ) ? absint( wp_unslash( $_POST['model'] ) ) : 0;
		$search   = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$paged    = isset( $_POST['paged'] ) ? max( 1, intval( $_POST['paged'] ) ) : 1;
		$per_page = isset( $_POST['per_page'] ) ? max( 0, intval( $_POST['per_page'] ) ) : (int) SVPCX_Admin::get_settings()['items_per_page'];

		$attrs = array();
		if ( isset( $_POST['attrs'] ) && is_array( $_POST['attrs'] ) ) {
			foreach ( map_deep( wp_unslash( $_POST['attrs'] ), 'sanitize_text_field' ) as $key => $values ) {
				$attrs[ sanitize_key( $key ) ] = array_map( 'sanitize_text_field', (array) $values );
			}
		}

		$query = SVPCX_Shortcodes::query_products(
			array(
				'brand'    => $brand,
				'category' => $category,
				'model'    => $model,
				'attrs'    => $attrs,
				'search'   => $search,
				'paged'    => $paged,
				'per_page' => $per_page,
			)
		);

		$html = '';
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$html .= SVPCX_Render::product_card( get_the_ID() );
			}
			wp_reset_postdata();
		}

		wp_send_json_success(
			array(
				'html'     => $html,
				'found'    => (int) $query->found_posts,
				'maxPages' => (int) $query->max_num_pages,
				'page'     => $paged,
			)
		);
	}

	public function get_compare() {
		check_ajax_referer( 'svpcx_public_nonce', 'nonce' );

		$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$ids = array_filter( $ids );
		$max = (int) SVPCX_Admin::get_settings()['max_compare'];
		if ( $max > 0 ) {
			$ids = array_slice( $ids, 0, $max );
		}
		$ids = array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return SVPCX_POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id );
				}
			)
		);

		wp_send_json_success(
			array(
				'html'  => SVPCX_Render::compare_table( $ids ),
				'count' => count( $ids ),
			)
		);
	}
}
