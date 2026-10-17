<?php
/**
 * Admin pages: Settings, Attributes (schema editor), Catalog order, Glossary.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Admin {

	const OPTION_MANUAL_PRODUCT_ORDER = 'svpcx_manual_product_order';
	const OPTION_MANUAL_BRAND_ORDER   = 'svpcx_manual_brand_order';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_forms' ) );
		add_action( 'wp_ajax_svpcx_save_manual_order', array( $this, 'ajax_save_manual_order' ) );
		add_filter( 'plugin_action_links_' . SVPCX_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	public function plugin_action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-settings' ) ) . '">' . esc_html__( 'Settings', 'svetix-product-compare-hub' ) . '</a>' );
		return $links;
	}

	public function register_menus() {
		$parent = 'edit.php?post_type=' . SVPCX_POST_TYPE;
		add_submenu_page( $parent, __( 'Attributes', 'svetix-product-compare-hub' ), __( 'Attributes', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-attributes', array( $this, 'render_attributes_page' ) );
		add_submenu_page( $parent, __( 'Glossary', 'svetix-product-compare-hub' ), __( 'Glossary', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-glossary', array( $this, 'render_glossary_page' ) );
		add_submenu_page( $parent, __( 'Catalog order', 'svetix-product-compare-hub' ), __( 'Catalog order', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-order', array( $this, 'render_order_page' ) );
		add_submenu_page( $parent, __( 'Product Compare Hub settings', 'svetix-product-compare-hub' ), __( 'Settings', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-settings', array( $this, 'render_settings_page' ) );
		add_submenu_page( $parent, __( 'How it works', 'svetix-product-compare-hub' ), __( 'How it works', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-guide', array( $this, 'render_guide_page' ) );
	}

	public function enqueue_admin_assets( $hook ) {
		global $post_type;
		$page           = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_edit_screen = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && SVPCX_POST_TYPE === $post_type;
		$is_plugin_page = in_array( $page, array( 'svpcx-settings', 'svpcx-glossary', 'svpcx-order', 'svpcx-attributes', 'svpcx-guide' ), true );
		if ( ! $is_edit_screen && ! $is_plugin_page ) {
			return;
		}

		wp_enqueue_style( 'svpcx-admin', SVPCX_PLUGIN_URL . 'admin/css/admin.css', array(), SVPCX_VERSION );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		if ( $is_edit_screen || 'svpcx-settings' === $page ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'svpcx-admin-meta', SVPCX_PLUGIN_URL . 'admin/js/admin-meta.js', array( 'jquery', 'wp-color-picker', 'jquery-ui-sortable' ), SVPCX_VERSION, true );
		wp_localize_script(
			'svpcx-admin-meta',
			'svpcxAdminMeta',
			array(
				'mediaTitle'    => __( 'Select or upload the images for this color', 'svetix-product-compare-hub' ),
				'mediaButton'   => __( 'Use these images', 'svetix-product-compare-hub' ),
				'coverTitle'    => __( 'Select an image', 'svetix-product-compare-hub' ),
				'coverButton'   => __( 'Use this image', 'svetix-product-compare-hub' ),
				'confirmRemove' => __( 'Remove this group and all its attributes? Values already entered in products for these attributes will no longer be shown.', 'svetix-product-compare-hub' ),
			)
		);

		if ( 'svpcx-order' === $page ) {
			wp_enqueue_script( 'svpcx-admin-order', SVPCX_PLUGIN_URL . 'admin/js/admin-order.js', array( 'jquery', 'jquery-ui-sortable' ), SVPCX_VERSION, true );
			wp_localize_script(
				'svpcx-admin-order',
				'svpcxAdminOrder',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'svpcx_admin_order_nonce' ),
					'strings' => array(
						'saving'       => __( 'Saving…', 'svetix-product-compare-hub' ),
						'saved'        => __( 'Saved ✓', 'svetix-product-compare-hub' ),
						'saveError'    => __( 'Could not save, please try again.', 'svetix-product-compare-hub' ),
						'confirmReset' => __( 'Reset this order to the default? This cannot be undone.', 'svetix-product-compare-hub' ),
						'noResults'    => __( 'No product matches this name.', 'svetix-product-compare-hub' ),
					),
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Form handling                                                        */
	/* ------------------------------------------------------------------ */

	public function maybe_handle_forms() {
		if ( ! current_user_can( SVPCX_Capabilities::CAP ) ) {
			return;
		}

		// Sample data tools only add or remove the sample catalog.
		if ( isset( $_POST['svpcx_tools_action'] ) && check_admin_referer( 'svpcx_tools', 'svpcx_tools_nonce' ) ) {
			$action = sanitize_key( wp_unslash( $_POST['svpcx_tools_action'] ) );
			if ( 'load_samples' === $action ) {
				update_option( 'svpcx_seed_requested', 1 );
				add_settings_error( 'svpcx_settings', 'svpcx_samples', __( 'Sample products will be added in a moment: reload the products list.', 'svetix-product-compare-hub' ), 'success' );
			} elseif ( 'remove_samples' === $action ) {
				$n = SVPCX_Demo_Data::remove_samples();
				add_settings_error( 'svpcx_settings', 'svpcx_samples', sprintf( /* translators: %d: number */ __( '%d sample products removed.', 'svetix-product-compare-hub' ), $n ), 'success' );
			} elseif ( 'rebuild_index' === $action ) {
				SVPCX_Schema::rebuild_filter_index();
				add_settings_error( 'svpcx_settings', 'svpcx_rebuild', __( 'Filter index rebuilt.', 'svetix-product-compare-hub' ), 'success' );
			}
			return;
		}

		if ( isset( $_POST['svpcx_settings_submit'] ) && check_admin_referer( 'svpcx_save_settings', 'svpcx_settings_nonce' ) ) {
			$this->save_settings();
			add_settings_error( 'svpcx_settings', 'svpcx_settings_saved', __( 'Settings saved.', 'svetix-product-compare-hub' ), 'success' );
		}

		if ( isset( $_POST['svpcx_glossary_submit'] ) && check_admin_referer( 'svpcx_save_glossary', 'svpcx_glossary_nonce' ) ) {
			$terms = array();
			if ( ! empty( $_POST['svpcx_glossary'] ) && is_array( $_POST['svpcx_glossary'] ) ) {
				foreach ( map_deep( wp_unslash( $_POST['svpcx_glossary'] ), 'sanitize_textarea_field' ) as $row ) {
					$key   = isset( $row['key'] ) ? sanitize_key( $row['key'] ) : '';
					$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
					$text  = isset( $row['text'] ) ? sanitize_textarea_field( $row['text'] ) : '';
					if ( '' === $key && '' !== $label ) {
						$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
					}
					if ( '' === $key || '' === $label ) {
						continue;
					}
					$terms[ $key ] = array( 'label' => $label, 'text' => $text );
				}
			}
			SVPCX_Glossary::instance()->save_terms( $terms );
			add_settings_error( 'svpcx_glossary', 'svpcx_glossary_saved', __( 'Glossary updated.', 'svetix-product-compare-hub' ), 'success' );
		}

		if ( isset( $_POST['svpcx_schema_submit'] ) && check_admin_referer( 'svpcx_save_schema', 'svpcx_schema_nonce' ) ) {
			$groups = array();
			if ( ! empty( $_POST['svpcx_groups'] ) && is_array( $_POST['svpcx_groups'] ) ) {
				foreach ( map_deep( wp_unslash( $_POST['svpcx_groups'] ), 'sanitize_text_field' ) as $group ) {
					$attrs = array();
					if ( ! empty( $group['attributes'] ) && is_array( $group['attributes'] ) ) {
						foreach ( $group['attributes'] as $attr ) {
							$attrs[] = $attr;
						}
					}
					$group['attributes'] = $attrs;
					$groups[]            = $group;
				}
			}
			SVPCX_Schema::instance()->save_groups( $groups );
			SVPCX_Schema::rebuild_filter_index();
			add_settings_error( 'svpcx_schema', 'svpcx_schema_saved', __( 'Attributes saved. Product edit screens, spec sheets, filters and the comparison table now follow the new structure.', 'svetix-product-compare-hub' ), 'success' );
		}
	}

	private function save_settings() {
		if ( ! isset( $_POST['svpcx_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['svpcx_settings_nonce'] ) ), 'svpcx_save_settings' ) ) {
			return;
		}
		$p = function ( $key, $default = '' ) {
			return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		};
		$in = function ( $value, $list, $default ) {
			return in_array( $value, $list, true ) ? $value : $default;
		};
		$old      = self::get_settings();
		$settings = array(
			'accent_from'         => sanitize_hex_color( $p( 'accent_from', '#7C3AED' ) ),
			'accent_mid'          => sanitize_hex_color( $p( 'accent_mid', '#4F46E5' ) ),
			'accent_to'           => sanitize_hex_color( $p( 'accent_to', '#22D3EE' ) ),
			'items_per_page'      => max( 0, (int) $p( 'items_per_page', 12 ) ),
			'max_compare'         => max( 0, (int) $p( 'max_compare', 0 ) ),
			'hero_shape'          => $in( $p( 'hero_shape', '1/1' ), array_keys( self::image_shapes() ), '1/1' ),
			'hero_max_height'     => min( 960, max( 220, (int) $p( 'hero_max_height', 520 ) ) ),
			'card_shape'          => $in( $p( 'card_shape', '4/3' ), array_keys( self::image_shapes() ), '4/3' ),
			'color_theme'         => $in( $p( 'color_theme', 'violet' ), array_keys( self::color_themes() ), 'violet' ),
			'show_related'        => isset( $_POST['show_related'] ) ? 1 : 0,
			'catalog_layout'      => $in( $p( 'catalog_layout', 'open' ), array_keys( self::catalog_layouts() ), 'open' ),
			'toolbar_style'       => $in( $p( 'toolbar_style', 'minimal' ), array_keys( self::toolbar_styles() ), 'minimal' ),
			'layout_width_mode'   => $in( $p( 'layout_width_mode', 'standard' ), array_keys( self::layout_width_modes() ), 'standard' ),
			'layout_width_value'  => min( 2400, max( 480, (int) $p( 'layout_width_value', 1240 ) ) ),
			'image_effect'        => $in( $p( 'image_effect', 'none' ), array_keys( self::image_effects() ), 'none' ),
			'open_animation'      => $in( $p( 'open_animation', 'none' ), array_keys( self::open_animations() ), 'none' ),
			'gallery_background'  => $in( $p( 'gallery_background', 'plain' ), array_keys( self::gallery_backgrounds() ), 'plain' ),
			'catalog_sort'        => $in( $p( 'catalog_sort', 'release_desc' ), array_keys( self::catalog_sort_options() ), 'release_desc' ),
			'text_icon_scale'     => $in( $p( 'text_icon_scale', 'md' ), array_keys( self::text_icon_scales() ), 'md' ),
			'compare_show_images' => isset( $_POST['compare_show_images'] ) ? 1 : 0,
			'compare_hide_same'   => isset( $_POST['compare_hide_same'] ) ? 1 : 0,
			'card_badge'          => $in( $p( 'card_badge', 'brand' ), array( 'brand', 'category', 'none' ), 'brand' ),
			'load_google_fonts'   => isset( $_POST['load_google_fonts'] ) ? 1 : 0,
			'search_placeholder'  => $p( 'search_placeholder', '' ),
			'archive_slug'        => sanitize_title( $p( 'archive_slug', 'products' ) ),
			'catalog_page_id'     => absint( $p( 'catalog_page_id', 0 ) ),
			'languages'           => $this->languages_from_post(),
			'pwa'                 => class_exists( 'SVPCX_PWA' ) ? SVPCX_PWA::sanitize_settings( isset( $_POST['svpcx_pwa'] ) && is_array( $_POST['svpcx_pwa'] ) ? map_deep( wp_unslash( $_POST['svpcx_pwa'] ), 'sanitize_text_field' ) : array() ) : ( isset( $old['pwa'] ) ? $old['pwa'] : array() ),
		);
		if ( '' === $settings['search_placeholder'] ) {
			$settings['search_placeholder'] = __( 'Search a product…', 'svetix-product-compare-hub' );
		}
		if ( '' === $settings['archive_slug'] ) {
			$settings['archive_slug'] = 'products';
		}
		update_option( 'svpcx_settings', $settings );
		SVPCX_I18n::flush_cache();
		if ( $old['archive_slug'] !== $settings['archive_slug'] ) {
			// New permalinks for the product pages.
			SVPCX_Post_Type::instance()->register_post_type();
			flush_rewrite_rules();
		}
	}

	/**
	 * Reads the "Languages" part of the settings form.
	 *
	 * @return array
	 */
	private function languages_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$raw     = isset( $_POST['svpcx_lang'] ) && is_array( $_POST['svpcx_lang'] ) ? map_deep( wp_unslash( $_POST['svpcx_lang'] ), 'sanitize_text_field' ) : array();
		$enabled = array();
		$order   = array();
		$labels  = array();
		$icons   = array();
		$rows    = isset( $raw['rows'] ) && is_array( $raw['rows'] ) ? $raw['rows'] : array();
		foreach ( $rows as $code => $row ) {
			$code = sanitize_key( $code );
			if ( ! array_key_exists( $code, SVPCX_I18n::languages() ) ) {
				continue;
			}
			$order[ $code ]  = isset( $row['order'] ) ? (int) $row['order'] : 99;
			$labels[ $code ] = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
			$icons[ $code ]  = isset( $row['icon'] ) ? esc_url_raw( trim( (string) $row['icon'] ) ) : '';
			if ( ! empty( $row['enabled'] ) ) {
				$enabled[] = $code;
			}
		}
		asort( $order, SORT_NUMERIC );
		$settings = array(
			'enabled'        => $enabled,
			'order'          => array_keys( $order ),
			'default'        => isset( $raw['default'] ) ? sanitize_key( $raw['default'] ) : 'auto',
			'labels'         => $labels,
			'icons'          => $icons,
			'show_switcher'  => empty( $raw['show_switcher'] ) ? 0 : 1,
			'switcher_style' => isset( $raw['switcher_style'] ) ? sanitize_key( $raw['switcher_style'] ) : 'flags',
			'switcher_align' => isset( $raw['switcher_align'] ) ? sanitize_key( $raw['switcher_align'] ) : 'right',
			'admin_language' => isset( $raw['admin_language'] ) ? sanitize_key( $raw['admin_language'] ) : 'site',
		);
		// phpcs:enable
		return SVPCX_I18n::sanitize_settings( $settings );
	}

	public static function get_settings() {
		$defaults = array(
			'accent_from'         => '#7C3AED',
			'accent_mid'          => '#4F46E5',
			'accent_to'           => '#22D3EE',
			'items_per_page'      => 12,
			'max_compare'         => 0,
			'hero_shape'          => '1/1',
			'hero_max_height'     => 520,
			'card_shape'          => '4/3',
			'color_theme'         => 'violet',
			'show_related'        => 1,
			'catalog_layout'      => 'open',
			'toolbar_style'       => 'minimal',
			'layout_width_mode'   => 'standard',
			'layout_width_value'  => 1240,
			'image_effect'        => 'none',
			'open_animation'      => 'fade',
			'gallery_background'  => 'plain',
			'catalog_sort'        => 'release_desc',
			'text_icon_scale'     => 'md',
			'compare_show_images' => 1,
			'compare_hide_same'   => 0,
			'card_badge'          => 'brand',
			'load_google_fonts'   => 0,
			'search_placeholder'  => __( 'Search a product…', 'svetix-product-compare-hub' ),
			'archive_slug'        => 'products',
			'catalog_page_id'     => 0,
			'languages'           => SVPCX_I18n::default_settings(),
			'pwa'                 => class_exists( 'SVPCX_PWA' ) ? SVPCX_PWA::default_settings() : array(),
		);
		/**
		 * Lets a build (e.g. the demo package) change the defaults of a fresh installation.
		 *
		 * @param array $defaults Default settings.
		 */
		$defaults = apply_filters( 'svpcx_default_settings', $defaults );
		$saved    = get_option( 'svpcx_settings', array() );
		$saved    = is_array( $saved ) ? $saved : array();
		if ( isset( $saved['languages'] ) && is_array( $saved['languages'] ) ) {
			$saved['languages'] = wp_parse_args( $saved['languages'], $defaults['languages'] );
		}
		if ( isset( $saved['pwa'] ) && is_array( $saved['pwa'] ) ) {
			$saved['pwa'] = wp_parse_args( $saved['pwa'], $defaults['pwa'] );
		}
		return wp_parse_args( $saved, $defaults );
	}

	/* ------------------------------------------------------------------ */
	/* Option lists                                                         */
	/* ------------------------------------------------------------------ */

	public static function image_shapes() {
		return array(
			'1/1'  => __( 'Square (1:1)', 'svetix-product-compare-hub' ),
			'4/3'  => __( 'Landscape (4:3)', 'svetix-product-compare-hub' ),
			'3/4'  => __( 'Portrait (3:4)', 'svetix-product-compare-hub' ),
			'16/9' => __( 'Wide (16:9)', 'svetix-product-compare-hub' ),
		);
	}

	public static function catalog_layouts() {
		return array(
			'open'    => __( 'Toolbar with collapsible filter panel (under the search box)', 'svetix-product-compare-hub' ),
			'sidebar' => __( 'Sidebar (filters on the left, catalog on the right)', 'svetix-product-compare-hub' ),
		);
	}

	public static function layout_width_modes() {
		return array(
			'standard' => __( 'Standard — plugin default (max. 1240 px, centered)', 'svetix-product-compare-hub' ),
			'theme'    => __( 'Fit the theme — no limit, follows the space given by the theme', 'svetix-product-compare-hub' ),
			'full'     => __( 'Full width — edge to edge', 'svetix-product-compare-hub' ),
			'custom'   => __( 'Custom — I set the maximum width', 'svetix-product-compare-hub' ),
		);
	}

	public static function layout_width_class( $settings ) {
		$mode = isset( $settings['layout_width_mode'] ) ? $settings['layout_width_mode'] : 'standard';
		if ( ! array_key_exists( $mode, self::layout_width_modes() ) ) {
			$mode = 'standard';
		}
		return 'pcx-width-' . $mode;
	}

	public static function toolbar_styles() {
		return array(
			'minimal'  => __( 'Minimal — flat background, no gradient borders', 'svetix-product-compare-hub' ),
			'gradient' => __( 'Gradient capsule — filled gradient Filters button', 'svetix-product-compare-hub' ),
			'dark'     => __( 'Dark contrast bar', 'svetix-product-compare-hub' ),
			'soft'     => __( 'Soft card — search and Filters in one block', 'svetix-product-compare-hub' ),
			'glass'    => __( 'Floating glass — blurred effect', 'svetix-product-compare-hub' ),
		);
	}

	public static function image_effects() {
		return array(
			'none'   => __( 'None', 'svetix-product-compare-hub' ),
			'shadow' => __( 'Soft shadow', 'svetix-product-compare-hub' ),
			'border' => __( 'Gradient border', 'svetix-product-compare-hub' ),
			'glow'   => __( 'Glow behind the image', 'svetix-product-compare-hub' ),
			'glass'  => __( 'Glass — blurred background', 'svetix-product-compare-hub' ),
		);
	}

	public static function gallery_backgrounds() {
		return array(
			'plain' => __( 'Clean — neutral background with a thin gradient frame', 'svetix-product-compare-hub' ),
			'glow'  => __( 'Colored glow (classic look)', 'svetix-product-compare-hub' ),
		);
	}

	public static function open_animations() {
		return array(
			'none'  => __( 'None', 'svetix-product-compare-hub' ),
			'fade'  => __( 'Fade in', 'svetix-product-compare-hub' ),
			'zoom'  => __( 'Zoom in', 'svetix-product-compare-hub' ),
			'slide' => __( 'Slide up', 'svetix-product-compare-hub' ),
		);
	}

	public static function catalog_sort_options() {
		return array(
			'release_desc' => __( 'Release date (newest first)', 'svetix-product-compare-hub' ),
			'name_asc'     => __( 'Name (A–Z)', 'svetix-product-compare-hub' ),
			'newest_added' => __( 'Date added (last added first)', 'svetix-product-compare-hub' ),
			'custom'       => __( 'Custom (drag & drop in "Catalog order")', 'svetix-product-compare-hub' ),
		);
	}

	public static function get_manual_product_order() {
		$saved = get_option( self::OPTION_MANUAL_PRODUCT_ORDER, array() );
		return ( is_array( $saved ) && ! empty( $saved ) ) ? array_values( array_unique( array_map( 'absint', $saved ) ) ) : array();
	}

	public static function get_manual_brand_order() {
		$saved = get_option( self::OPTION_MANUAL_BRAND_ORDER, array() );
		return ( is_array( $saved ) && ! empty( $saved ) ) ? array_values( array_unique( array_map( 'absint', $saved ) ) ) : array();
	}

	public static function text_icon_scales() {
		return array(
			'sm' => __( 'Small (90%)', 'svetix-product-compare-hub' ),
			'md' => __( 'Normal (100%) — default', 'svetix-product-compare-hub' ),
			'lg' => __( 'Large (115%)', 'svetix-product-compare-hub' ),
			'xl' => __( 'Extra large (130%)', 'svetix-product-compare-hub' ),
		);
	}

	public static function text_icon_scale_factor( $key ) {
		$factors = array( 'sm' => 0.9, 'md' => 1.0, 'lg' => 1.15, 'xl' => 1.3 );
		return isset( $factors[ $key ] ) ? $factors[ $key ] : 1.0;
	}

	/**
	 * Ready-made color themes (light, dark, neutral) plus "custom" (the three
	 * accent colors chosen by hand on a light background).
	 */
	public static function color_themes() {
		return array(
			'custom'   => array( 'label' => __( 'Custom (accent colors below)', 'svetix-product-compare-hub' ), 'group' => 'custom' ),
			'violet'   => array(
				'label' => __( 'Violet', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#FAFAFD', 'surface' => '#FFFFFF', 'surface_alt' => '#F3F4F9', 'border' => '#E7E8F2',
				'text' => '#14141F', 'text_soft' => '#5B5D70', 'text_faint' => '#9598AB',
				'accent_from' => '#7C3AED', 'accent_mid' => '#4F46E5', 'accent_to' => '#22D3EE',
			),
			'ocean'    => array(
				'label' => __( 'Ocean', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#F5FAFC', 'surface' => '#FFFFFF', 'surface_alt' => '#EAF4F8', 'border' => '#D9E9EF',
				'text' => '#0F2733', 'text_soft' => '#3F6373', 'text_faint' => '#71939F',
				'accent_from' => '#0EA5E9', 'accent_mid' => '#0369A1', 'accent_to' => '#06B6D4',
			),
			'coral'    => array(
				'label' => __( 'Coral', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#FFF8F6', 'surface' => '#FFFFFF', 'surface_alt' => '#FDEEE9', 'border' => '#F5DDD4',
				'text' => '#331B14', 'text_soft' => '#7A4B3D', 'text_faint' => '#AD7E6E',
				'accent_from' => '#FB7185', 'accent_mid' => '#E11D48', 'accent_to' => '#FB923C',
			),
			'emerald'  => array(
				'label' => __( 'Emerald', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#F6FBF7', 'surface' => '#FFFFFF', 'surface_alt' => '#E9F5EC', 'border' => '#D7ECDC',
				'text' => '#0F2417', 'text_soft' => '#3D6B4A', 'text_faint' => '#699C7C',
				'accent_from' => '#10B981', 'accent_mid' => '#047857', 'accent_to' => '#0D9488',
			),
			'sand'     => array(
				'label' => __( 'Sand', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#FDFBF7', 'surface' => '#FFFFFF', 'surface_alt' => '#F6F0E4', 'border' => '#EAE0CC',
				'text' => '#23190C', 'text_soft' => '#6B5B3F', 'text_faint' => '#A39372',
				'accent_from' => '#D97706', 'accent_mid' => '#B45309', 'accent_to' => '#F59E0B',
			),
			'mono'     => array(
				'label' => __( 'Monochrome', 'svetix-product-compare-hub' ), 'group' => 'light', 'dark' => false,
				'bg' => '#F6F6F5', 'surface' => '#FFFFFF', 'surface_alt' => '#ECECE9', 'border' => '#DEDEDA',
				'text' => '#1A1A19', 'text_soft' => '#5C5C58', 'text_faint' => '#8A8985',
				'accent_from' => '#111111', 'accent_mid' => '#333333', 'accent_to' => '#777777',
				'radius_sm' => '6px', 'radius' => '10px', 'radius_lg' => '16px', 'radius_pill' => '6px',
			),
			'night'    => array(
				'label' => __( 'Night', 'svetix-product-compare-hub' ), 'group' => 'dark', 'dark' => true,
				'bg' => '#0F0E17', 'surface' => '#1A1826', 'surface_alt' => '#211F31', 'border' => '#322F45',
				'text' => '#F2F1F7', 'text_soft' => '#B7B3C9', 'text_faint' => '#7C7896',
				'accent_from' => '#8B5CF6', 'accent_mid' => '#6366F1', 'accent_to' => '#22D3EE',
			),
			'abyss'    => array(
				'label' => __( 'Abyss', 'svetix-product-compare-hub' ), 'group' => 'dark', 'dark' => true,
				'bg' => '#0A1420', 'surface' => '#101E2E', 'surface_alt' => '#142838', 'border' => '#1F3A4D',
				'text' => '#EAF4F8', 'text_soft' => '#A9C3CF', 'text_faint' => '#6D8A97',
				'accent_from' => '#0EA5E9', 'accent_mid' => '#0369A1', 'accent_to' => '#22D3EE',
			),
			'volcano'  => array(
				'label' => __( 'Volcano', 'svetix-product-compare-hub' ), 'group' => 'dark', 'dark' => true,
				'bg' => '#180E0E', 'surface' => '#241414', 'surface_alt' => '#2E1A18', 'border' => '#452420',
				'text' => '#FBEFEA', 'text_soft' => '#D2AA9E', 'text_faint' => '#9C7A6E',
				'accent_from' => '#FB7185', 'accent_mid' => '#E11D48', 'accent_to' => '#F97316',
			),
			'forest'   => array(
				'label' => __( 'Forest', 'svetix-product-compare-hub' ), 'group' => 'dark', 'dark' => true,
				'bg' => '#0B1712', 'surface' => '#10201A', 'surface_alt' => '#152B22', 'border' => '#21402F',
				'text' => '#EAF7EF', 'text_soft' => '#A6CAB4', 'text_faint' => '#6C9179',
				'accent_from' => '#10B981', 'accent_mid' => '#047857', 'accent_to' => '#0D9488',
			),
			'graphite' => array(
				'label' => __( 'Graphite', 'svetix-product-compare-hub' ), 'group' => 'dark', 'dark' => true,
				'bg' => '#121214', 'surface' => '#1B1B1E', 'surface_alt' => '#232326', 'border' => '#333336',
				'text' => '#F2F2F3', 'text_soft' => '#B4B4B8', 'text_faint' => '#7C7C82',
				'accent_from' => '#6366F1', 'accent_mid' => '#4F46E5', 'accent_to' => '#38BDF8',
			),
		);
	}

	public static function theme_selector_list() {
		return '.pcx-catalog,.pcx-single,.pcx-compare-static,.pcx-modal-overlay,.pcx-compare-bar,.pcx-archive-header,.pcx-theme-wrap,.pcx-demo-panel';
	}

	public static function theme_css_vars( $settings ) {
		$vars = array(
			'--pcx-accent-from'        => ! empty( $settings['accent_from'] ) ? $settings['accent_from'] : '#7C3AED',
			'--pcx-accent-mid'         => ! empty( $settings['accent_mid'] ) ? $settings['accent_mid'] : '#4F46E5',
			'--pcx-accent-to'          => ! empty( $settings['accent_to'] ) ? $settings['accent_to'] : '#22D3EE',
			'--pcx-gallery-shape'      => $settings['hero_shape'],
			'--pcx-gallery-max-height' => (int) $settings['hero_max_height'] . 'px',
			'--pcx-card-shape'         => $settings['card_shape'],
			'--pcx-scale'              => (string) self::text_icon_scale_factor( $settings['text_icon_scale'] ),
			'--pcx-content-max-width'  => (int) $settings['layout_width_value'] . 'px',
		);
		$themes = self::color_themes();
		$key    = $settings['color_theme'];
		if ( 'custom' !== $key && isset( $themes[ $key ]['bg'] ) ) {
			$t = $themes[ $key ];
			$vars['--pcx-accent-from'] = $t['accent_from'];
			$vars['--pcx-accent-mid']  = $t['accent_mid'];
			$vars['--pcx-accent-to']   = $t['accent_to'];
			$vars['--pcx-bg']          = $t['bg'];
			$vars['--pcx-surface']     = $t['surface'];
			$vars['--pcx-surface-alt'] = $t['surface_alt'];
			$vars['--pcx-border']      = $t['border'];
			$vars['--pcx-text']        = $t['text'];
			$vars['--pcx-text-soft']   = $t['text_soft'];
			$vars['--pcx-text-faint']  = $t['text_faint'];
			if ( ! empty( $t['dark'] ) ) {
				$vars['--pcx-shadow-sm'] = '0 1px 2px rgba(0,0,0,.35), 0 1px 1px rgba(0,0,0,.25)';
				$vars['--pcx-shadow']    = '0 10px 30px -12px rgba(0,0,0,.55)';
				$vars['--pcx-shadow-lg'] = '0 24px 60px -16px rgba(0,0,0,.65)';
			}
			foreach ( array( 'radius_sm', 'radius', 'radius_lg', 'radius_pill' ) as $r ) {
				if ( isset( $t[ $r ] ) ) {
					$vars[ '--pcx-' . str_replace( '_', '-', $r ) ] = $t[ $r ];
				}
			}
		}
		return $vars;
	}

	public static function theme_inline_css( $settings ) {
		$body = '';
		foreach ( self::theme_css_vars( $settings ) as $name => $value ) {
			$body .= esc_html( $name ) . ':' . esc_html( $value ) . ';';
		}
		return self::theme_selector_list() . '{' . $body . '}';
	}

	/* ------------------------------------------------------------------ */
	/* Settings page                                                        */
	/* ------------------------------------------------------------------ */

	private function option_select( $name, $options, $current ) {
		echo '<select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	private function option_radios( $name, $options, $current ) {
		echo '<fieldset>';
		foreach ( $options as $value => $label ) {
			echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . checked( $current, $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset>';
	}

	public function render_settings_page() {
		$s = self::get_settings();
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Product Compare Hub — Settings', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'This free plugin is fully functional: unlimited products, unlimited comparison and the language switcher. Nothing here is locked. A separate Pro plugin can be tried for 7 days. That trial includes plugin updates only. It does not include support.', 'svetix-product-compare-hub' ); ?></p>
			<?php settings_errors( 'svpcx_settings' ); ?>

			<div class="pcx-admin-intro">
				<h2><?php esc_html_e( 'Quick start', 'svetix-product-compare-hub' ); ?> <a class="button button-small" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-guide' ) ); ?>"><?php esc_html_e( 'How it works', 'svetix-product-compare-hub' ); ?></a></h2>
				<ol>
					<li><?php printf( /* translators: %s: link */ esc_html__( 'Define the attributes of your products in %s (groups such as Display, Performance…; each attribute can be filterable and/or shown on the catalog card).', 'svetix-product-compare-hub' ), '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-attributes' ) ) . '">' . esc_html__( 'Attributes', 'svetix-product-compare-hub' ) . '</a>' ); ?></li>
					<li><?php esc_html_e( 'Add products (with brand, category, description, colors and images).', 'svetix-product-compare-hub' ); ?></li>
					<li><?php esc_html_e( 'Put the shortcode on a page:', 'svetix-product-compare-hub' ); ?> <code>[svpcx_catalog]</code> — <?php esc_html_e( 'optional:', 'svetix-product-compare-hub' ); ?> <code>[svpcx_catalog category="laptops"]</code>, <code>[svpcx_product id="123"]</code>, <code>[svpcx_compare ids="12,15"]</code>. <?php printf( /* translators: %s: url */ esc_html__( 'The automatic archive is also available at %s.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( get_post_type_archive_link( SVPCX_POST_TYPE ) ) . '" target="_blank">' . esc_html( get_post_type_archive_link( SVPCX_POST_TYPE ) ) . '</a>' ); ?></li>
				</ol>
			</div>

			<form method="post">
				<?php wp_nonce_field( 'svpcx_save_settings', 'svpcx_settings_nonce' ); ?>

				<h2><?php esc_html_e( 'Look & feel', 'svetix-product-compare-hub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Color theme', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<select id="color_theme" name="color_theme">
								<option value="custom" <?php selected( $s['color_theme'], 'custom' ); ?>><?php echo esc_html( self::color_themes()['custom']['label'] ); ?></option>
								<?php foreach ( array( 'light' => __( 'Light', 'svetix-product-compare-hub' ), 'dark' => __( 'Dark', 'svetix-product-compare-hub' ) ) as $group => $group_label ) : ?>
									<optgroup label="<?php echo esc_attr( $group_label ); ?>">
										<?php foreach ( self::color_themes() as $key => $theme ) : ?>
											<?php if ( $group === $theme['group'] ) : ?>
												<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['color_theme'], $key ); ?>><?php echo esc_html( $theme['label'] ); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</optgroup>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'A ready-made theme sets every color at once (background, text, accent gradient). "Custom" uses the three accent colors below on a light background.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Accent colors (custom theme)', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<input type="text" class="pcx-color-hex-picker" name="accent_from" value="<?php echo esc_attr( $s['accent_from'] ); ?>">
							<input type="text" class="pcx-color-hex-picker" name="accent_mid" value="<?php echo esc_attr( $s['accent_mid'] ); ?>">
							<input type="text" class="pcx-color-hex-picker" name="accent_to" value="<?php echo esc_attr( $s['accent_to'] ); ?>">
							<p class="description"><?php esc_html_e( 'Start, middle and end of the gradient. Only used with the "Custom" theme.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="text_icon_scale"><?php esc_html_e( 'Text and icon size', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'text_icon_scale', self::text_icon_scales(), $s['text_icon_scale'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Google Fonts', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<label><input type="checkbox" name="load_google_fonts" value="1" <?php checked( ! empty( $s['load_google_fonts'] ) ); ?>> <?php esc_html_e( 'Load the Space Grotesk + Manrope fonts from Google Fonts', 'svetix-product-compare-hub' ); ?></label>
							<p class="description"><?php esc_html_e( 'Untick to use the theme fonts only (no external request).', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Catalog', 'svetix-product-compare-hub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="search_placeholder"><?php esc_html_e( 'Search box placeholder', 'svetix-product-compare-hub' ); ?></label></th>
						<td><input type="text" class="regular-text" id="search_placeholder" name="search_placeholder" value="<?php echo esc_attr( $s['search_placeholder'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="items_per_page"><?php esc_html_e( 'Products per page', 'svetix-product-compare-hub' ); ?></label></th>
						<td><input type="number" min="0" id="items_per_page" name="items_per_page" value="<?php echo esc_attr( $s['items_per_page'] ); ?>"> <span class="description"><?php esc_html_e( '0 = show all products on one page.', 'svetix-product-compare-hub' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="catalog_sort"><?php esc_html_e( 'Catalog order', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<?php $this->option_select( 'catalog_sort', self::catalog_sort_options(), $s['catalog_sort'] ); ?>
							<p class="description"><?php printf( /* translators: %s: link */ esc_html__( 'For a custom order (and the order of brands in the filter) go to %s and drag the items.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-order' ) ) . '">' . esc_html__( 'Catalog order', 'svetix-product-compare-hub' ) . '</a>' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="card_badge"><?php esc_html_e( 'Badge on the catalog card', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'card_badge', array( 'brand' => __( 'Brand', 'svetix-product-compare-hub' ), 'category' => __( 'Category', 'svetix-product-compare-hub' ), 'none' => __( 'None', 'svetix-product-compare-hub' ) ), $s['card_badge'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Search and filters layout', 'svetix-product-compare-hub' ); ?></th>
						<td><?php $this->option_radios( 'catalog_layout', self::catalog_layouts(), $s['catalog_layout'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Toolbar style', 'svetix-product-compare-hub' ); ?></th>
						<td><?php $this->option_radios( 'toolbar_style', self::toolbar_styles(), $s['toolbar_style'] ); ?><p class="description"><?php esc_html_e( 'Only for the "Toolbar" layout above.', 'svetix-product-compare-hub' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Layout width', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<?php $this->option_radios( 'layout_width_mode', self::layout_width_modes(), $s['layout_width_mode'] ); ?>
							<p style="margin-top:10px;"><label for="layout_width_value"><?php esc_html_e( 'Custom width (px)', 'svetix-product-compare-hub' ); ?></label> <input type="number" min="480" max="2400" step="10" id="layout_width_value" name="layout_width_value" value="<?php echo esc_attr( $s['layout_width_value'] ); ?>"></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="archive_slug"><?php esc_html_e( 'URL slug of product pages', 'svetix-product-compare-hub' ); ?></label></th>
						<td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" id="archive_slug" name="archive_slug" value="<?php echo esc_attr( $s['archive_slug'] ); ?>"><code>/my-product/</code></td>
					</tr>
					<tr>
						<th scope="row"><label for="catalog_page_id"><?php esc_html_e( '"Back to catalog" page', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'catalog_page_id',
									'id'                => 'catalog_page_id',
									'selected'          => (int) $s['catalog_page_id'],
									'show_option_none'  => esc_html__( '— Automatic archive —', 'svetix-product-compare-hub' ),
									'option_none_value' => 0,
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The page holding [svpcx_catalog]; used by the "Back to catalog" button on product pages.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Images & product page', 'svetix-product-compare-hub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="hero_shape"><?php esc_html_e( 'Main image shape — product page', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'hero_shape', self::image_shapes(), $s['hero_shape'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="hero_max_height"><?php esc_html_e( 'Main image max height (px)', 'svetix-product-compare-hub' ); ?></label></th>
						<td><input type="number" min="220" max="960" step="10" id="hero_max_height" name="hero_max_height" value="<?php echo esc_attr( $s['hero_max_height'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="card_shape"><?php esc_html_e( 'Image shape — catalog card', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'card_shape', self::image_shapes(), $s['card_shape'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="image_effect"><?php esc_html_e( 'Image effect', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'image_effect', self::image_effects(), $s['image_effect'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="gallery_background"><?php esc_html_e( 'Background behind the main image', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'gallery_background', self::gallery_backgrounds(), $s['gallery_background'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="open_animation"><?php esc_html_e( 'Opening animation — product page', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'open_animation', self::open_animations(), $s['open_animation'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Related products', 'svetix-product-compare-hub' ); ?></th>
						<td><label><input type="checkbox" name="show_related" value="1" <?php checked( ! empty( $s['show_related'] ) ); ?>> <?php esc_html_e( 'Show "Related products" (same category, otherwise same brand) at the end of the product page', 'svetix-product-compare-hub' ); ?></label></td>
					</tr>
				</table>

				<h2 id="pcx-languages"><?php esc_html_e( 'Languages', 'svetix-product-compare-hub' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The plugin speaks English, Italian, French, German and Serbian. Visitors change the language with the flag switcher shown on the catalog, product and comparison pages (or wherever you put the shortcode [svpcx_lang_switcher]). Choose here which languages to offer, their order, the default one and the icons.', 'svetix-product-compare-hub' ); ?></p>
				<?php $ls = SVPCX_I18n::settings(); ?>
				<table class="widefat striped pcx-lang-table" style="max-width:900px;margin-bottom:14px;">
					<thead>
						<tr>
							<th style="width:60px;"><?php esc_html_e( 'Active', 'svetix-product-compare-hub' ); ?></th>
							<th style="width:70px;"><?php esc_html_e( 'Order', 'svetix-product-compare-hub' ); ?></th>
							<th><?php esc_html_e( 'Language', 'svetix-product-compare-hub' ); ?></th>
							<th><?php esc_html_e( 'Label shown', 'svetix-product-compare-hub' ); ?></th>
							<th><?php esc_html_e( 'Icon', 'svetix-product-compare-hub' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					$pos = 0;
					foreach ( $ls['order'] as $code ) :
						$lang = SVPCX_I18n::languages()[ $code ];
						$pos++;
						?>
						<tr>
							<td><input type="checkbox" name="svpcx_lang[rows][<?php echo esc_attr( $code ); ?>][enabled]" value="1" <?php checked( in_array( $code, $ls['enabled'], true ) ); ?>></td>
							<td><input type="number" min="1" max="99" style="width:60px;" name="svpcx_lang[rows][<?php echo esc_attr( $code ); ?>][order]" value="<?php echo (int) $pos; ?>"></td>
							<td><strong><?php echo esc_html( $lang['name'] ); ?></strong> <code><?php echo esc_html( $code ); ?></code></td>
							<td><input type="text" class="regular-text" style="max-width:180px;" name="svpcx_lang[rows][<?php echo esc_attr( $code ); ?>][label]" value="<?php echo esc_attr( $ls['labels'][ $code ] ); ?>" placeholder="<?php echo esc_attr( $lang['name'] ); ?>"></td>
							<td class="pcx-lang-icon-cell">
								<span class="pcx-lang-icon-preview"><?php echo wp_kses( SVPCX_I18n::icon_html( $code, $ls['icons'][ $code ], $lang['name'] ), svpcx_allowed_html() ); ?></span>
								<input type="hidden" class="pcx-lang-icon-url" name="svpcx_lang[rows][<?php echo esc_attr( $code ); ?>][icon]" value="<?php echo esc_attr( $ls['icons'][ $code ] ); ?>" data-default-flag="<?php echo esc_attr( SVPCX_I18n::flag_svg( $code ) ); ?>">
								<button type="button" class="button button-small pcx-lang-icon-pick"><?php esc_html_e( 'Choose image', 'svetix-product-compare-hub' ); ?></button>
								<button type="button" class="button button-small pcx-lang-icon-reset" <?php disabled( '' === $ls['icons'][ $code ] ); ?>><?php esc_html_e( 'Default flag', 'svetix-product-compare-hub' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svpcx_lang_default"><?php esc_html_e( 'Default language', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<select id="svpcx_lang_default" name="svpcx_lang[default]">
								<option value="auto" <?php selected( $ls['default'], 'auto' ); ?>><?php esc_html_e( 'Follow the WordPress site language (English if not available)', 'svetix-product-compare-hub' ); ?></option>
								<?php foreach ( SVPCX_I18n::languages() as $code => $lang ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $ls['default'], $code ); ?>><?php echo esc_html( $lang['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Language shown to a visitor who has not chosen one yet. The choice is remembered in a cookie for one year.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Language switcher', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="svpcx_lang[show_switcher]" value="1" <?php checked( ! empty( $ls['show_switcher'] ) ); ?>> <?php esc_html_e( 'Show the flags automatically above the catalog, the product page and the comparison', 'svetix-product-compare-hub' ); ?></label>
							<?php $this->option_radios( 'svpcx_lang[switcher_style]', array( 'flags' => __( 'Flags only', 'svetix-product-compare-hub' ), 'flags_labels' => __( 'Flags + language name', 'svetix-product-compare-hub' ), 'labels' => __( 'Language name only', 'svetix-product-compare-hub' ) ), $ls['switcher_style'] ); ?>
							<p style="margin-top:8px;"><label for="svpcx_lang_align"><?php esc_html_e( 'Alignment', 'svetix-product-compare-hub' ); ?></label> <?php $this->option_select( 'svpcx_lang[switcher_align]', array( 'left' => __( 'Left', 'svetix-product-compare-hub' ), 'center' => __( 'Center', 'svetix-product-compare-hub' ), 'right' => __( 'Right', 'svetix-product-compare-hub' ) ), $ls['switcher_align'] ); ?></p>
							<p class="description"><?php esc_html_e( 'To place the switcher elsewhere use the shortcode [svpcx_lang_switcher] (optional: style="flags", "flags_labels" or "labels").', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svpcx_lang_admin"><?php esc_html_e( 'Language of the plugin in the WordPress admin', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<select id="svpcx_lang_admin" name="svpcx_lang[admin_language]">
								<option value="site" <?php selected( $ls['admin_language'], 'site' ); ?>><?php esc_html_e( 'Same as the WordPress admin language', 'svetix-product-compare-hub' ); ?></option>
								<option value="switcher" <?php selected( $ls['admin_language'], 'switcher' ); ?>><?php esc_html_e( 'Same language chosen with the flags on the site', 'svetix-product-compare-hub' ); ?></option>
								<?php foreach ( SVPCX_I18n::languages() as $code => $lang ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $ls['admin_language'], $code ); ?>><?php echo esc_html( $lang['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'What gets translated', 'svetix-product-compare-hub' ); ?></th>
						<td><p class="description"><?php esc_html_e( 'All plugin texts (buttons, filters, comparison, glossary popups, admin screens) and the names of the default attribute groups, attributes and glossary entries. Names you type yourself and the content of your products are shown as you wrote them.', 'svetix-product-compare-hub' ); ?></p></td>
					</tr>
				</table>

				<h2 id="pcx-webapp"><?php esc_html_e( 'Web app for phones and tablets', 'svetix-product-compare-hub' ); ?></h2>
				<?php if ( ! class_exists( 'SVPCX_PWA' ) ) : ?>
					<p class="description"><?php esc_html_e( 'The installable web app is a separate plugin. It is not part of this one.', 'svetix-product-compare-hub' ); ?></p>
				<?php else : ?>
				<?php $pw = SVPCX_PWA::settings(); ?>
				<p class="description"><?php esc_html_e( 'Visitors can install the catalog on their phone or tablet like an app: icon on the home screen, full-screen window without browser bars, and the pages already visited keep working offline. Nothing to publish on an app store — it works from your site (HTTPS required).', 'svetix-product-compare-hub' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Web app', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="svpcx_pwa[enabled]" value="1" <?php checked( ! empty( $pw['enabled'] ) ); ?>> <?php esc_html_e( 'Enable the installable web app', 'svetix-product-compare-hub' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="svpcx_pwa[show_button]" value="1" <?php checked( ! empty( $pw['show_button'] ) ); ?>> <?php esc_html_e( 'Show the "Install app" button on the catalog (only on devices that can install it)', 'svetix-product-compare-hub' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svpcx_pwa_name"><?php esc_html_e( 'App name', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="svpcx_pwa_name" name="svpcx_pwa[name]" value="<?php echo esc_attr( $pw['name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
							<input type="text" style="width:140px;margin-left:8px;" maxlength="12" name="svpcx_pwa[short_name]" value="<?php echo esc_attr( $pw['short_name'] ); ?>" placeholder="<?php esc_attr_e( 'Short name', 'svetix-product-compare-hub' ); ?>">
							<p class="description"><?php esc_html_e( 'The short name (max. 12 characters) is shown under the icon on the home screen.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'App icon', 'svetix-product-compare-hub' ); ?></th>
						<td class="pcx-lang-icon-cell">
							<span class="pcx-lang-icon-preview pcx-app-icon-preview"><img class="pcx-lang-icon" src="<?php echo esc_url( SVPCX_PWA::icon_url( 192 ) ); ?>" alt="" width="48" height="48"></span>
							<input type="hidden" class="pcx-lang-icon-url" name="svpcx_pwa[icon]" value="<?php echo esc_attr( $pw['icon'] ); ?>" data-default-flag="<?php echo esc_attr( '<img class="pcx-lang-icon" src="' . esc_url( add_query_arg( 'svpcx_icon', 192, home_url( '/' ) ) ) . '" alt="" width="48" height="48">' ); ?>">
							<button type="button" class="button button-small pcx-lang-icon-pick"><?php esc_html_e( 'Choose image', 'svetix-product-compare-hub' ); ?></button>
							<button type="button" class="button button-small pcx-lang-icon-reset" <?php disabled( '' === $pw['icon'] ); ?>><?php esc_html_e( 'Generated icon', 'svetix-product-compare-hub' ); ?></button>
							<p class="description"><?php esc_html_e( 'Square PNG, at least 512×512 px. Without a custom icon the plugin generates one from the theme colours.', 'svetix-product-compare-hub' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svpcx_pwa_start"><?php esc_html_e( 'Page opened by the app', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'svpcx_pwa[start_page]',
									'id'                => 'svpcx_pwa_start',
									'selected'          => (int) $pw['start_page'],
									'show_option_none'  => esc_html__( '— Same as "Back to catalog" page —', 'svetix-product-compare-hub' ),
									'option_none_value' => 0,
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Links', 'svetix-product-compare-hub' ); ?></th>
						<td><code><?php echo esc_html( SVPCX_PWA::manifest_url() ); ?></code> · <code><?php echo esc_html( SVPCX_PWA::sw_url() ); ?></code>
						<p class="description"><?php esc_html_e( 'On iPhone/iPad the app is added from Safari: Share → "Add to Home Screen". On Android and desktop Chrome/Edge the "Install app" button appears automatically.', 'svetix-product-compare-hub' ); ?></p></td>
					</tr>
				</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Comparison', 'svetix-product-compare-hub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="max_compare"><?php esc_html_e( 'Maximum products compared together', 'svetix-product-compare-hub' ); ?></label></th>
						<td><input type="number" min="0" id="max_compare" name="max_compare" value="<?php echo esc_attr( $s['max_compare'] ); ?>">
							<p class="description"><?php esc_html_e( '0 means no limit. Visitors can compare as many products as you allow here.', 'svetix-product-compare-hub' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="compare_show_images" value="1" <?php checked( ! empty( $s['compare_show_images'] ) ); ?>> <?php esc_html_e( 'Show product thumbnails at the top of the comparison table', 'svetix-product-compare-hub' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="compare_hide_same" value="1" <?php checked( ! empty( $s['compare_hide_same'] ) ); ?>> <?php esc_html_e( 'Hide rows where all compared products have the same value (show differences only)', 'svetix-product-compare-hub' ); ?></label>
						</td>
					</tr>
				</table>

				<p class="submit"><button type="submit" name="svpcx_settings_submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'svetix-product-compare-hub' ); ?></button></p>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Tools', 'svetix-product-compare-hub' ); ?></h2>
			<?php $samples = SVPCX_Demo_Data::count_samples(); ?>
			<form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
				<?php wp_nonce_field( 'svpcx_tools', 'svpcx_tools_nonce' ); ?>
				<button type="submit" class="button" name="svpcx_tools_action" value="load_samples" <?php disabled( $samples > 0 ); ?>><?php esc_html_e( 'Load sample products (20 fictional products)', 'svetix-product-compare-hub' ); ?></button>
				<button type="submit" class="button" name="svpcx_tools_action" value="remove_samples" <?php disabled( 0 === $samples ); ?> onclick="return confirm('<?php echo esc_js( __( 'Remove all sample products?', 'svetix-product-compare-hub' ) ); ?>');"><?php printf( /* translators: %d: number */ esc_html__( 'Remove sample products (%d)', 'svetix-product-compare-hub' ), (int) $samples ); ?></button>
				<button type="submit" class="button" name="svpcx_tools_action" value="rebuild_index"><?php esc_html_e( 'Rebuild filter index', 'svetix-product-compare-hub' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'The sample products use fictional brands and invented specifications; they only show how the plugin works. "Rebuild filter index" is useful after importing products from outside the plugin.', 'svetix-product-compare-hub' ); ?></p>
		</div>
		<?php
	}


	/* ------------------------------------------------------------------ */
	/* Guide page                                                           */
	/* ------------------------------------------------------------------ */

	public function render_guide_page() {
		$products_url = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE );
		$new_url      = admin_url( 'post-new.php?post_type=' . SVPCX_POST_TYPE );
		$attr_url     = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-attributes' );
		$gloss_url    = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-glossary' );
		$order_url    = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-order' );
		$settings_url = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-settings' );
		$step         = function ( $n, $title, $html ) {
			echo wp_kses( '<div class="pcx-guide-step"><div class="pcx-guide-n">' . (int) $n . '</div><div><h3>' . esc_html( $title ) . '</h3>' . $html . '</div></div>', svpcx_allowed_html() );
		};
		?>
		<div class="wrap pcx-admin-wrap pcx-guide">
			<h1><?php esc_html_e( 'How Product Compare Hub works', 'svetix-product-compare-hub' ); ?></h1>
			<p class="pcx-guide-intro"><?php esc_html_e( 'Product Compare Hub turns any list of products — laptops, headphones, bikes, coffee machines, services — into a catalog with live search, filters, detailed spec sheets and a side-by-side comparison. You decide which characteristics describe your products; the plugin builds the forms, the filters and the comparison table around them.', 'svetix-product-compare-hub' ); ?></p>
			<?php if ( SVPCX_DEMO_MODE ) : ?>
				<div class="notice notice-info inline"><p><strong><?php esc_html_e( 'DEMO', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'This is a shared test installation: try every step below freely. All data goes back to the sample catalog every 5 minutes.', 'svetix-product-compare-hub' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Quick start in 4 steps', 'svetix-product-compare-hub' ); ?></h2>
			<div class="pcx-guide-steps">
				<?php
				$step( 1, __( 'Define the attributes', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %s: link */ esc_html__( 'Go to %s. Attributes are organised in groups (for example Display, Performance, Battery). For each attribute choose the type — text, number with unit, list of values, yes/no or long text — and tick "Filter" to offer it as a catalog filter and "Card" to show it on the product card. Drag groups and attributes to reorder them. A default set is already there: rename, remove or extend it.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $attr_url ) . '">' . esc_html__( 'Attributes', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				$step( 2, __( 'Add your products', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %1$s: link, %2$s: link */ esc_html__( 'Open %1$s (or %2$s). Each product has a name, a subtitle, a short and a long description, a brand, a category, a release date, a price, a list of highlights, the colours with their image galleries, a main image and one value for every attribute you defined. Save with "Publish".', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $new_url ) . '">' . esc_html__( 'Add new product', 'svetix-product-compare-hub' ) . '</a>', '<a href="' . esc_url( $products_url ) . '">' . esc_html__( 'All products', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				$step( 3, __( 'Put the catalog on a page', 'svetix-product-compare-hub' ), '<p>' . esc_html__( 'Create a page and insert the shortcode', 'svetix-product-compare-hub' ) . ' <code>[svpcx_catalog]</code>. ' . esc_html__( 'Optional variants:', 'svetix-product-compare-hub' ) . ' <code>[svpcx_catalog category="laptops"]</code>, <code>[svpcx_catalog brand="acme" per_page="8"]</code>, <code>[svpcx_product id="123"]</code> ' . esc_html__( '(one product)', 'svetix-product-compare-hub' ) . ', <code>[svpcx_compare ids="12,15"]</code> ' . esc_html__( '(fixed comparison)', 'svetix-product-compare-hub' ) . ', <code>[svpcx_lang_switcher]</code> ' . esc_html__( '(language flags)', 'svetix-product-compare-hub' ) . '. ' . esc_html__( 'Every product also gets its own page automatically.', 'svetix-product-compare-hub' ) . '</p>' );
				$step( 4, __( 'Tune the look', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %s: link */ esc_html__( 'In %s pick one of the 12 colour themes (or your own accent colours), the layout (toolbar or sidebar filters), the width, the image shapes, the number of products per page, the comparison options and the languages offered to visitors.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				?>
			</div>

			<h2><?php esc_html_e( 'Managing products', 'svetix-product-compare-hub' ); ?></h2>
			<ul class="pcx-guide-list">
				<li><strong><?php esc_html_e( 'Edit', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'open the product from "All products", change anything and click "Update". Changes are live immediately.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Delete', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'hover a product in the list and click "Trash" (or select several and use "Bulk actions > Move to Trash"). A trashed product disappears from the site; it can be restored or deleted permanently from the Trash view.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Hide without deleting', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'switch the product to "Draft": it stays in the admin but not on the site.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Brands and categories', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'created directly from the product screen or from the Brands / Categories menus; they feed the filters and the "Related products" block.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Colours and images', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'each colour has a name, a hex code and its own gallery; visitors switch colour on the product page and the images follow. The first image of the first colour is the catalog picture unless you set a main image.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Order', 'svetix-product-compare-hub' ); ?></strong> — <?php printf( /* translators: %s: link */ esc_html__( 'by date, name or price from Settings, or drag products and brands by hand in %s.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $order_url ) . '">' . esc_html__( 'Catalog order', 'svetix-product-compare-hub' ) . '</a>' ); ?></li>
				<li><strong><?php esc_html_e( 'Glossary', 'svetix-product-compare-hub' ); ?></strong> — <?php printf( /* translators: %s: link */ esc_html__( 'in %s write a short explanation of technical terms; link a glossary entry to an attribute and visitors get a small "i" popup next to it.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $gloss_url ) . '">' . esc_html__( 'Glossary', 'svetix-product-compare-hub' ) . '</a>' ); ?></li>
				<li><strong><?php esc_html_e( 'Sample products', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'the 20 fictional products installed at the start can be removed with one click in Settings > Tools.', 'svetix-product-compare-hub' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'What visitors get', 'svetix-product-compare-hub' ); ?></h2>
			<ul class="pcx-guide-list">
				<li><?php esc_html_e( 'Live search and filters by brand, category and every attribute you flagged, with result count and "load more".', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'A product page with gallery, colour switch, lightbox, full spec sheet grouped by attribute group, highlights and related products.', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'A comparison bar: pick any number of products and compare them side by side (optionally showing only the differences).', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'The interface in English, Italian, French, German or Serbian, chosen with the flags — the choice is remembered.', 'svetix-product-compare-hub' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Attributes page (schema editor)                                      */
	/* ------------------------------------------------------------------ */

	public function render_attributes_page() {
		$groups   = SVPCX_Schema::instance()->get_groups();
		$glossary = SVPCX_Glossary::instance()->get_terms();
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Attributes', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'Organize the specifications of your products in groups. Every attribute becomes a field in the product edit screen, a row in the spec sheet and in the comparison table; tick "Filter" to offer it as a catalog filter and "Card" to show it on the catalog card. Drag groups and attributes to reorder them.', 'svetix-product-compare-hub' ); ?></p>
			<?php settings_errors( 'svpcx_schema' ); ?>
			<form method="post" id="pcx-schema-form">
				<?php wp_nonce_field( 'svpcx_save_schema', 'svpcx_schema_nonce' ); ?>
				<div id="pcx-schema-groups" data-index="<?php echo (int) count( $groups ); ?>">
					<?php foreach ( $groups as $gi => $group ) : ?>
						<?php $this->render_schema_group( $gi, $group, $glossary ); ?>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" id="pcx-add-group"><?php esc_html_e( '+ Add group', 'svetix-product-compare-hub' ); ?></button></p>
				<script type="text/html" id="tmpl-pcx-schema-group"><?php $this->render_schema_group( '__G__', array( 'key' => '', 'title' => '', 'icon' => 'info', 'attributes' => array() ), $glossary ); ?></script>
				<script type="text/html" id="tmpl-pcx-schema-attr"><?php $this->render_schema_attr( '__G__', '__A__', array( 'key' => '', 'label' => '', 'type' => 'text', 'unit' => '', 'filter' => 0, 'card' => 0, 'glossary' => '' ), $glossary ); ?></script>
				<p class="submit"><button type="submit" name="svpcx_schema_submit" class="button button-primary"><?php esc_html_e( 'Save attributes', 'svetix-product-compare-hub' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	private function render_schema_group( $gi, $group, $glossary ) {
		?>
		<div class="pcx-schema-group" data-group>
			<div class="pcx-schema-group-head">
				<span class="pcx-order-handle pcx-group-handle" aria-hidden="true">⠿⠿</span>
				<input type="hidden" name="svpcx_groups[<?php echo esc_attr( $gi ); ?>][key]" value="<?php echo esc_attr( $group['key'] ); ?>">
				<input type="text" class="pcx-schema-group-title" name="svpcx_groups[<?php echo esc_attr( $gi ); ?>][title]" value="<?php echo esc_attr( $group['title'] ); ?>" placeholder="<?php esc_attr_e( 'Group name, e.g. Display', 'svetix-product-compare-hub' ); ?>">
				<select name="svpcx_groups[<?php echo esc_attr( $gi ); ?>][icon]">
					<?php foreach ( SVPCX_Schema::group_icons() as $icon => $label ) : ?>
						<option value="<?php echo esc_attr( $icon ); ?>" <?php selected( $group['icon'], $icon ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button-link pcx-remove-group" aria-label="<?php esc_attr_e( 'Remove group', 'svetix-product-compare-hub' ); ?>">&times;</button>
			</div>
			<div class="pcx-schema-attrs-head">
				<span><?php esc_html_e( 'Label', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Type', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Unit', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Glossary term', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Filter', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Card', 'svetix-product-compare-hub' ); ?></span><span></span>
			</div>
			<div class="pcx-schema-attrs" data-attrs data-index="<?php echo (int) count( $group['attributes'] ); ?>">
				<?php foreach ( $group['attributes'] as $ai => $attr ) : ?>
					<?php $this->render_schema_attr( $gi, $ai, $attr, $glossary ); ?>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button button-small pcx-add-attr"><?php esc_html_e( '+ Add attribute', 'svetix-product-compare-hub' ); ?></button></p>
		</div>
		<?php
	}

	private function render_schema_attr( $gi, $ai, $attr, $glossary ) {
		$n = 'svpcx_groups[' . esc_attr( $gi ) . '][attributes][' . esc_attr( $ai ) . ']';
		?>
		<div class="pcx-schema-attr" data-attr>
			<span class="pcx-order-handle" aria-hidden="true">⠿⠿</span>
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[key]" value="<?php echo esc_attr( $attr['key'] ); ?>">
			<input type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $attr['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Screen size', 'svetix-product-compare-hub' ); ?>">
			<select name="<?php echo esc_attr( $n ); ?>[type]">
				<?php foreach ( SVPCX_Schema::type_labels() as $type => $label ) : ?>
					<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $attr['type'], $type ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" name="<?php echo esc_attr( $n ); ?>[unit]" value="<?php echo esc_attr( $attr['unit'] ); ?>" placeholder="GB, mAh, kg…" class="pcx-schema-unit">
			<select name="<?php echo esc_attr( $n ); ?>[glossary]">
				<option value=""><?php esc_html_e( '— none —', 'svetix-product-compare-hub' ); ?></option>
				<?php foreach ( $glossary as $key => $term ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $attr['glossary'], $key ); ?>><?php echo esc_html( SVPCX_I18n::t( $term['label'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="pcx-schema-check"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[filter]" value="1" <?php checked( ! empty( $attr['filter'] ) ); ?>></label>
			<label class="pcx-schema-check"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[card]" value="1" <?php checked( ! empty( $attr['card'] ) ); ?>></label>
			<button type="button" class="button-link pcx-remove-attr" aria-label="<?php esc_attr_e( 'Remove attribute', 'svetix-product-compare-hub' ); ?>">&times;</button>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Catalog order page                                                   */
	/* ------------------------------------------------------------------ */

	public function render_order_page() {
		$options      = SVPCX_Shortcodes::get_filter_options();
		$brands       = $options['brands'];
		$manual_order = self::get_manual_product_order();
		$all_ids      = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		$known_ids    = array_values( array_intersect( $manual_order, $all_ids ) );
		$unknown_ids  = array_values( array_diff( $all_ids, $manual_order ) );
		usort( $unknown_ids, array( 'SVPCX_Shortcodes', 'compare_by_release_date' ) );
		$ordered_ids = array_merge( $known_ids, $unknown_ids );
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Catalog order', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'Drag brands and products to choose their order. Every move is saved immediately.', 'svetix-product-compare-hub' ); ?></p>

			<h2><?php esc_html_e( 'Brand order', 'svetix-product-compare-hub' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Applies to the "Brand" filter and to the grouping of the "Product" dropdown. New brands appear at the end until you move them.', 'svetix-product-compare-hub' ); ?></p>
			<span class="pcx-order-status" id="pcx-order-brands-status" aria-live="polite"></span>
			<ul class="pcx-order-list" id="pcx-order-brands-list" data-order-type="brands">
				<?php foreach ( $brands as $brand ) : ?>
					<li class="pcx-order-item" data-id="<?php echo esc_attr( $brand->term_id ); ?>"><span class="pcx-order-handle" aria-hidden="true">⠿⠿</span><span class="pcx-order-label"><?php echo esc_html( $brand->name ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<p><button type="button" class="button" id="pcx-order-brands-reset"><?php esc_html_e( 'Reset brand order', 'svetix-product-compare-hub' ); ?></button></p>
			<hr>
			<h2><?php esc_html_e( 'Product order', 'svetix-product-compare-hub' ); ?></h2>
			<p class="description"><?php esc_html_e( 'All products in one list. To use this order on the site choose "Custom" under "Catalog order" in Settings.', 'svetix-product-compare-hub' ); ?></p>
			<p><input type="search" id="pcx-order-products-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search a product by name…', 'svetix-product-compare-hub' ); ?>"> <span class="pcx-order-status" id="pcx-order-products-status" aria-live="polite"></span></p>
			<ul class="pcx-order-list pcx-order-list-products" id="pcx-order-products-list" data-order-type="products">
				<?php foreach ( $ordered_ids as $id ) : $brand_name = SVPCX_Render::get_brand_name( $id ); ?>
					<li class="pcx-order-item" data-id="<?php echo esc_attr( $id ); ?>" data-search="<?php echo esc_attr( strtolower( get_the_title( $id ) . ' ' . $brand_name ) ); ?>">
						<span class="pcx-order-handle" aria-hidden="true">⠿⠿</span>
						<?php if ( $brand_name ) : ?><span class="pcx-order-brand-tag"><?php echo esc_html( $brand_name ); ?></span><?php endif; ?>
						<span class="pcx-order-label"><?php echo esc_html( get_the_title( $id ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><button type="button" class="button" id="pcx-order-products-reset"><?php esc_html_e( 'Reset product order', 'svetix-product-compare-hub' ); ?></button></p>
		</div>
		<?php
	}

	public function ajax_save_manual_order() {
		check_ajax_referer( 'svpcx_admin_order_nonce', 'nonce' );
		if ( ! current_user_can( SVPCX_Capabilities::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'svetix-product-compare-hub' ) ), 403 );
		}
		$type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_values( array_unique( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ) : array();

		if ( 'products' === $type ) {
			$valid = get_posts( array( 'post_type' => SVPCX_POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
			update_option( self::OPTION_MANUAL_PRODUCT_ORDER, array_values( array_intersect( $ids, $valid ) ) );
			wp_send_json_success();
		}
		if ( 'brands' === $type ) {
			$valid = get_terms( array( 'taxonomy' => SVPCX_TAXONOMY_BRAND, 'hide_empty' => false, 'fields' => 'ids' ) );
			$valid = is_wp_error( $valid ) ? array() : $valid;
			update_option( self::OPTION_MANUAL_BRAND_ORDER, array_values( array_intersect( $ids, $valid ) ) );
			wp_send_json_success();
		}
		wp_send_json_error( array( 'message' => __( 'Invalid type.', 'svetix-product-compare-hub' ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Glossary page                                                        */
	/* ------------------------------------------------------------------ */

	public function render_glossary_page() {
		$terms = SVPCX_Glossary::instance()->get_terms();
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Glossary', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'These texts appear in the "i" info popups next to attributes (spec sheet, comparison, filters). Link a term to an attribute from Products > Attributes.', 'svetix-product-compare-hub' ); ?></p>
			<?php settings_errors( 'svpcx_glossary' ); ?>
			<form method="post">
				<?php wp_nonce_field( 'svpcx_save_glossary', 'svpcx_glossary_nonce' ); ?>
				<div id="pcx-glossary-repeater" data-index="<?php echo (int) count( $terms ); ?>">
					<div class="pcx-glossary-rows">
						<?php $i = 0; foreach ( $terms as $key => $term ) : ?>
							<?php $this->render_glossary_row( $i, $key, $term ); $i++; ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button" id="pcx-add-glossary"><?php esc_html_e( '+ Add term', 'svetix-product-compare-hub' ); ?></button>
				</div>
				<script type="text/html" id="tmpl-pcx-glossary-row"><?php $this->render_glossary_row( '__INDEX__', '', array( 'label' => '', 'text' => '' ) ); ?></script>
				<p class="submit"><button type="submit" name="svpcx_glossary_submit" class="button button-primary"><?php esc_html_e( 'Save glossary', 'svetix-product-compare-hub' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	private function render_glossary_row( $i, $key, $term ) {
		?>
		<div class="pcx-glossary-row" data-row>
			<input type="text" class="pcx-glossary-key" name="svpcx_glossary[<?php echo esc_attr( $i ); ?>][key]" value="<?php echo esc_attr( $key ); ?>" placeholder="<?php esc_attr_e( 'unique_key (optional)', 'svetix-product-compare-hub' ); ?>">
			<input type="text" class="pcx-glossary-label" name="svpcx_glossary[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo esc_attr( $term['label'] ); ?>" placeholder="<?php esc_attr_e( 'Visible title, e.g. RAM', 'svetix-product-compare-hub' ); ?>">
			<textarea class="pcx-glossary-text" rows="2" name="svpcx_glossary[<?php echo esc_attr( $i ); ?>][text]" placeholder="<?php esc_attr_e( 'Explanation shown in the popup', 'svetix-product-compare-hub' ); ?>"><?php echo esc_textarea( $term['text'] ); ?></textarea>
			<button type="button" class="button-link pcx-remove-glossary" aria-label="<?php esc_attr_e( 'Remove term', 'svetix-product-compare-hub' ); ?>">&times;</button>
		</div>
		<?php
	}
}
