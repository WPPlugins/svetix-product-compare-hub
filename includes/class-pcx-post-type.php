<?php
/**
 * Registers the "Products" post type and the "Brands" / "Categories" taxonomies.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Post_Type {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		add_filter( 'manage_' . SVPCX_POST_TYPE . '_posts_columns', array( $this, 'add_custom_columns' ) );
		add_action( 'manage_' . SVPCX_POST_TYPE . '_posts_custom_column', array( $this, 'render_custom_column' ), 10, 2 );
		add_filter( 'manage_edit-' . SVPCX_POST_TYPE . '_sortable_columns', array( $this, 'add_sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'fetch_all_for_admin_sort' ) );
		add_filter( 'the_posts', array( $this, 'apply_admin_default_sort' ), 10, 2 );
		// Products are edited with the classic editor: the attribute, color and
		// gallery panels are far easier to use as full-width meta boxes than
		// inside the block editor's collapsed "Meta Boxes" drawer.
		add_filter( 'use_block_editor_for_post_type', array( $this, 'use_classic_editor' ), 10, 2 );
	}

	public function use_classic_editor( $use, $post_type ) {
		return SVPCX_POST_TYPE === $post_type ? false : $use;
	}

	public function add_custom_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['svpcx_release_date'] = __( 'Release date', 'svetix-product-compare-hub' );
				$new['svpcx_visible']      = __( 'Visible on site', 'svetix-product-compare-hub' );
			}
		}
		return $new;
	}

	public function add_sortable_columns( $columns ) {
		$columns['svpcx_release_date'] = 'svpcx_release_date';
		return $columns;
	}

	public function render_custom_column( $column, $post_id ) {
		if ( 'svpcx_release_date' === $column ) {
			$formatted = SVPCX_Render::format_release_date( $post_id, get_option( 'date_format' ) );
			echo $formatted ? esc_html( $formatted ) : '<span style="color:#a7aaad;">—</span>';
			return;
		}
		if ( 'svpcx_visible' !== $column ) {
			return;
		}
		if ( 'publish' === get_post_status( $post_id ) ) {
			echo '<span style="color:#1a7f37;font-weight:600;">' . esc_html__( 'Published', 'svetix-product-compare-hub' ) . '</span>';
		} else {
			echo '<span style="color:#9a3412;font-weight:600;">' . esc_html__( 'Hidden', 'svetix-product-compare-hub' ) . '</span>';
		}
	}

	private function is_admin_release_date_sort( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return false;
		}
		if ( SVPCX_POST_TYPE !== $query->get( 'post_type' ) ) {
			return false;
		}
		$orderby = $query->get( 'orderby' );
		return '' === $orderby || 'svpcx_release_date' === $orderby;
	}

	/**
	 * Release-date ordering of the admin list is done in PHP on the full
	 * result set (never through a custom meta_query, which can silently
	 * empty the list): fetch everything, then sort in apply_admin_default_sort().
	 */
	public function fetch_all_for_admin_sort( $query ) {
		if ( $this->is_admin_release_date_sort( $query ) ) {
			$query->set( 'posts_per_page', -1 );
		}
	}

	public function apply_admin_default_sort( $posts, $query ) {
		if ( ! $this->is_admin_release_date_sort( $query ) || ! is_array( $posts ) || count( $posts ) < 2 ) {
			return $posts;
		}
		$order = strtoupper( (string) $query->get( 'order' ) );
		$order = in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';

		usort(
			$posts,
			function ( $a, $b ) use ( $order ) {
				$date_a = SVPCX_Render::get_release_date( $a->ID );
				$date_b = SVPCX_Render::get_release_date( $b->ID );
				if ( '' === $date_a && '' === $date_b ) {
					return $a->ID <=> $b->ID;
				}
				if ( '' === $date_a ) {
					return 1;
				}
				if ( '' === $date_b ) {
					return -1;
				}
				$cmp = strcmp( $date_a, $date_b );
				if ( 0 !== $cmp ) {
					return 'ASC' === $order ? $cmp : -$cmp;
				}
				return $a->ID <=> $b->ID;
			}
		);
		return $posts;
	}

	public function register_post_type() {
		$labels = array(
			'name'                  => __( 'Products', 'svetix-product-compare-hub' ),
			'singular_name'         => __( 'Product', 'svetix-product-compare-hub' ),
			'menu_name'             => __( 'Compare Hub', 'svetix-product-compare-hub' ),
			'name_admin_bar'        => __( 'Product', 'svetix-product-compare-hub' ),
			'add_new'               => __( 'Add new', 'svetix-product-compare-hub' ),
			'add_new_item'          => __( 'Add new product', 'svetix-product-compare-hub' ),
			'new_item'              => __( 'New product', 'svetix-product-compare-hub' ),
			'edit_item'             => __( 'Edit product', 'svetix-product-compare-hub' ),
			'view_item'             => __( 'View product', 'svetix-product-compare-hub' ),
			'all_items'             => __( 'All products', 'svetix-product-compare-hub' ),
			'search_items'          => __( 'Search products', 'svetix-product-compare-hub' ),
			'not_found'             => __( 'No products found', 'svetix-product-compare-hub' ),
			'not_found_in_trash'    => __( 'No products in the trash', 'svetix-product-compare-hub' ),
			'featured_image'        => __( 'Main image', 'svetix-product-compare-hub' ),
			'set_featured_image'    => __( 'Set main image', 'svetix-product-compare-hub' ),
			'remove_featured_image' => __( 'Remove main image', 'svetix-product-compare-hub' ),
			'archives'              => __( 'Product archive', 'svetix-product-compare-hub' ),
		);

		$settings = SVPCX_Admin::get_settings();
		$slug     = ! empty( $settings['archive_slug'] ) ? $settings['archive_slug'] : 'products';

		register_post_type(
			SVPCX_POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'query_var'          => true,
				'rewrite'            => array( 'slug' => $slug, 'with_front' => false ),
				'capability_type'    => array( 'svpcx_product', 'svpcx_products' ),
				'map_meta_cap'       => true,
				'has_archive'        => true,
				'hierarchical'       => false,
				'menu_position'      => 25,
				'menu_icon'          => 'dashicons-screenoptions',
				'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
			)
		);
	}

	private static function taxonomy_caps() {
		return array(
			'manage_terms' => SVPCX_Capabilities::CAP,
			'edit_terms'   => SVPCX_Capabilities::CAP,
			'delete_terms' => SVPCX_Capabilities::CAP,
			'assign_terms' => 'edit_svpcx_products',
		);
	}

	public function register_taxonomies() {
		register_taxonomy(
			SVPCX_TAXONOMY_BRAND,
			array( SVPCX_POST_TYPE ),
			array(
				'hierarchical'      => true,
				'labels'            => array(
					'name'          => __( 'Brands', 'svetix-product-compare-hub' ),
					'singular_name' => __( 'Brand', 'svetix-product-compare-hub' ),
					'search_items'  => __( 'Search brands', 'svetix-product-compare-hub' ),
					'all_items'     => __( 'All brands', 'svetix-product-compare-hub' ),
					'edit_item'     => __( 'Edit brand', 'svetix-product-compare-hub' ),
					'update_item'   => __( 'Update brand', 'svetix-product-compare-hub' ),
					'add_new_item'  => __( 'Add new brand', 'svetix-product-compare-hub' ),
					'new_item_name' => __( 'New brand name', 'svetix-product-compare-hub' ),
					'menu_name'     => __( 'Brands', 'svetix-product-compare-hub' ),
				),
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'brand', 'with_front' => false ),
				'capabilities'      => self::taxonomy_caps(),
			)
		);

		register_taxonomy(
			SVPCX_TAXONOMY_CATEGORY,
			array( SVPCX_POST_TYPE ),
			array(
				'hierarchical'      => true,
				'labels'            => array(
					'name'          => __( 'Product categories', 'svetix-product-compare-hub' ),
					'singular_name' => __( 'Product category', 'svetix-product-compare-hub' ),
					'search_items'  => __( 'Search categories', 'svetix-product-compare-hub' ),
					'all_items'     => __( 'All categories', 'svetix-product-compare-hub' ),
					'edit_item'     => __( 'Edit category', 'svetix-product-compare-hub' ),
					'update_item'   => __( 'Update category', 'svetix-product-compare-hub' ),
					'add_new_item'  => __( 'Add new category', 'svetix-product-compare-hub' ),
					'new_item_name' => __( 'New category name', 'svetix-product-compare-hub' ),
					'menu_name'     => __( 'Categories', 'svetix-product-compare-hub' ),
				),
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'product-category', 'with_front' => false ),
				'capabilities'      => self::taxonomy_caps(),
			)
		);
	}
}
