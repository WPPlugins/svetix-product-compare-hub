<?php
/**
 * Admin pages: Settings, Attributes (schema editor) and the "How it works" guide.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Admin {

	private static $instance = null;

	/** @var array|null Sanitized settings cache (per request). */
	private static $cache = null;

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
		add_filter( 'plugin_action_links_' . SVPCX_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	public function plugin_action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-settings' ) ) . '">' . esc_html__( 'Settings', 'svetix-product-compare-hub' ) . '</a>' );
		return $links;
	}

	public function register_menus() {
		$parent = 'edit.php?post_type=' . SVPCX_POST_TYPE;
		add_submenu_page( $parent, __( 'Attributes', 'svetix-product-compare-hub' ), __( 'Attributes', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-attributes', array( $this, 'render_attributes_page' ) );
		add_submenu_page( $parent, __( 'Product Compare Hub settings', 'svetix-product-compare-hub' ), __( 'Settings', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-settings', array( $this, 'render_settings_page' ) );
		add_submenu_page( $parent, __( 'How it works', 'svetix-product-compare-hub' ), __( 'How it works', 'svetix-product-compare-hub' ), SVPCX_Capabilities::CAP, 'svpcx-guide', array( $this, 'render_guide_page' ) );
	}

	public function enqueue_admin_assets( $hook ) {
		global $post_type;
		$page           = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_edit_screen = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && SVPCX_POST_TYPE === $post_type;
		$is_plugin_page = in_array( $page, array( 'svpcx-settings', 'svpcx-attributes', 'svpcx-guide' ), true );
		if ( ! $is_edit_screen && ! $is_plugin_page ) {
			return;
		}

		wp_enqueue_style( 'svpcx-admin', SVPCX_PLUGIN_URL . 'admin/css/admin.css', array(), SVPCX_VERSION );

		if ( $is_edit_screen ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'svpcx-admin-meta', SVPCX_PLUGIN_URL . 'admin/js/admin-meta.js', array( 'jquery', 'jquery-ui-sortable' ), SVPCX_VERSION, true );
		wp_localize_script(
			'svpcx-admin-meta',
			'svpcxAdminMeta',
			array(
				'imageTitle'    => __( 'Select the product image', 'svetix-product-compare-hub' ),
				'imageButton'   => __( 'Use this image', 'svetix-product-compare-hub' ),
				'confirmRemove' => __( 'Remove this group and all its attributes? Values already entered in products for these attributes will no longer be shown.', 'svetix-product-compare-hub' ),
			)
		);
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
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$raw = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$raw[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		$raw['compare_show_images'] = isset( $_POST['compare_show_images'] ) ? 1 : 0;
		// phpcs:enable
		$old      = self::get_settings();
		$settings = self::sanitize_settings( $raw );
		update_option( 'svpcx_settings', $settings );
		self::$cache = null;
		if ( $old['archive_slug'] !== $settings['archive_slug'] ) {
			// New permalinks for the product pages.
			SVPCX_Post_Type::instance()->register_post_type();
			flush_rewrite_rules();
		}
	}

	/**
	 * Default settings of the Lite edition.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'items_per_page'      => 12,
			'max_compare'         => 0,
			'hero_shape'          => '1/1',
			'hero_max_height'     => 520,
			'card_shape'          => '4/3',
			'color_theme'         => 'violet',
			'toolbar_style'       => 'minimal',
			'image_effect'        => 'none',
			'open_animation'      => 'fade',
			'hero_background'     => 'plain',
			'catalog_sort'        => 'release_desc',
			'text_icon_scale'     => 'md',
			'compare_show_images' => 1,
			'card_badge'          => 'brand',
			'search_placeholder'  => __( 'Search a product…', 'svetix-product-compare-hub' ),
			'archive_slug'        => 'products',
			'catalog_page_id'     => 0,
		);
		/**
		 * Lets a build (e.g. the demo package) change the defaults of a fresh installation.
		 *
		 * @param array $defaults Default settings.
		 */
		$defaults = apply_filters( 'svpcx_default_settings', $defaults );
		return is_array( $defaults ) ? $defaults : array();
	}

	/**
	 * Normalizes a settings array (from the form or the database). Keys of
	 * earlier editions are mapped to their Lite equivalent: a theme that no
	 * longer exists becomes the default one, the former "gallery_background"
	 * key is read as "hero_background" and the manual catalog order falls
	 * back to the release date.
	 *
	 * @param array $raw Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::defaults();
		if ( ! isset( $raw['hero_background'] ) && isset( $raw['gallery_background'] ) ) {
			$raw['hero_background'] = $raw['gallery_background'];
		}
		$s  = wp_parse_args( $raw, $defaults );
		$in = function ( $value, $list, $default ) {
			return in_array( $value, $list, true ) ? $value : $default;
		};
		$settings = array(
			'items_per_page'      => max( 0, (int) $s['items_per_page'] ),
			'max_compare'         => max( 0, (int) $s['max_compare'] ),
			'hero_shape'          => $in( $s['hero_shape'], array_keys( self::image_shapes() ), $defaults['hero_shape'] ),
			'hero_max_height'     => min( 960, max( 220, (int) $s['hero_max_height'] ) ),
			'card_shape'          => $in( $s['card_shape'], array_keys( self::image_shapes() ), $defaults['card_shape'] ),
			'color_theme'         => $in( $s['color_theme'], array_keys( self::color_themes() ), $defaults['color_theme'] ),
			'toolbar_style'       => $in( $s['toolbar_style'], array_keys( self::toolbar_styles() ), $defaults['toolbar_style'] ),
			'image_effect'        => $in( $s['image_effect'], array_keys( self::image_effects() ), $defaults['image_effect'] ),
			'open_animation'      => $in( $s['open_animation'], array_keys( self::open_animations() ), $defaults['open_animation'] ),
			'hero_background'     => $in( $s['hero_background'], array_keys( self::hero_backgrounds() ), $defaults['hero_background'] ),
			'catalog_sort'        => $in( $s['catalog_sort'], array_keys( self::catalog_sort_options() ), $defaults['catalog_sort'] ),
			'text_icon_scale'     => $in( $s['text_icon_scale'], array_keys( self::text_icon_scales() ), $defaults['text_icon_scale'] ),
			'compare_show_images' => empty( $s['compare_show_images'] ) ? 0 : 1,
			'card_badge'          => $in( $s['card_badge'], array( 'brand', 'category', 'none' ), $defaults['card_badge'] ),
			'search_placeholder'  => sanitize_text_field( $s['search_placeholder'] ),
			'archive_slug'        => sanitize_title( $s['archive_slug'] ),
			'catalog_page_id'     => absint( $s['catalog_page_id'] ),
		);
		if ( '' === $settings['search_placeholder'] ) {
			$settings['search_placeholder'] = $defaults['search_placeholder'];
		}
		if ( '' === $settings['archive_slug'] ) {
			$settings['archive_slug'] = 'products';
		}
		return $settings;
	}

	public static function get_settings() {
		if ( null === self::$cache ) {
			$saved       = get_option( 'svpcx_settings', array() );
			self::$cache = self::sanitize_settings( is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/** Clears the settings cache (after the option is written elsewhere). */
	public static function flush_cache() {
		self::$cache = null;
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

	public static function toolbar_styles() {
		return array(
			'minimal'  => __( 'Minimal — flat background, no gradient borders', 'svetix-product-compare-hub' ),
			'gradient' => __( 'Gradient capsule — filled gradient Filters button', 'svetix-product-compare-hub' ),
			'dark'     => __( 'Dark contrast bar', 'svetix-product-compare-hub' ),
			'soft'     => __( 'Soft card — search and Filters in one block', 'svetix-product-compare-hub' ),
			'glass'    => __( 'Floating glass — blurred effect', 'svetix-product-compare-hub' ),
			'inline'   => __( 'Inline — always-visible dropdown filters with on/off switches', 'svetix-product-compare-hub' ),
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

	public static function hero_backgrounds() {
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
			'price_asc'    => __( 'Price (lowest first)', 'svetix-product-compare-hub' ),
			'price_desc'   => __( 'Price (highest first)', 'svetix-product-compare-hub' ),
		);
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
	 * The three ready-made colour themes of the Lite edition: one light, one
	 * dark and one neutral. Every colour (background, surfaces, text, accent
	 * gradient) is set by the theme.
	 */
	public static function color_themes() {
		return array(
			'violet' => array(
				'label' => __( 'Violet (light)', 'svetix-product-compare-hub' ), 'dark' => false,
				'bg' => '#FAFAFD', 'surface' => '#FFFFFF', 'surface_alt' => '#F3F4F9', 'border' => '#E7E8F2',
				'text' => '#14141F', 'text_soft' => '#5B5D70', 'text_faint' => '#9598AB',
				'accent_from' => '#7C3AED', 'accent_mid' => '#4F46E5', 'accent_to' => '#22D3EE',
			),
			'night'  => array(
				'label' => __( 'Night (dark)', 'svetix-product-compare-hub' ), 'dark' => true,
				'bg' => '#0F0E17', 'surface' => '#1A1826', 'surface_alt' => '#211F31', 'border' => '#322F45',
				'text' => '#F2F1F7', 'text_soft' => '#B7B3C9', 'text_faint' => '#7C7896',
				'accent_from' => '#8B5CF6', 'accent_mid' => '#6366F1', 'accent_to' => '#22D3EE',
			),
			'svetx'  => array(
				'label' => __( 'SvetX (white, blue-red line)', 'svetix-product-compare-hub' ), 'dark' => false,
				'bg' => '#FFFFFF', 'surface' => '#FFFFFF', 'surface_alt' => '#F3F4F6', 'border' => '#E5E7EB',
				'text' => '#111827', 'text_soft' => '#4B5563', 'text_faint' => '#9CA3AF',
				'accent_from' => '#1D4E89', 'accent_mid' => '#1D4E89', 'accent_to' => '#1D4E89',
				'filter_accent' => '#E10600', 'line' => 'linear-gradient(90deg,#1D4E89,#E10600)',
			),
			'mono'   => array(
				'label' => __( 'Monochrome (neutral)', 'svetix-product-compare-hub' ), 'dark' => false,
				'bg' => '#F6F6F5', 'surface' => '#FFFFFF', 'surface_alt' => '#ECECE9', 'border' => '#DEDEDA',
				'text' => '#1A1A19', 'text_soft' => '#5C5C58', 'text_faint' => '#8A8985',
				'accent_from' => '#111111', 'accent_mid' => '#333333', 'accent_to' => '#777777',
				'radius_sm' => '6px', 'radius' => '10px', 'radius_lg' => '16px', 'radius_pill' => '6px',
			),
		);
	}

	public static function theme_selector_list() {
		return '.pcx-catalog,.pcx-single,.pcx-modal-overlay,.pcx-compare-bar,.pcx-archive-header,.pcx-theme-wrap,.pcx-demo-panel';
	}

	public static function theme_css_vars( $settings ) {
		$themes = self::color_themes();
		$key    = isset( $themes[ $settings['color_theme'] ] ) ? $settings['color_theme'] : 'violet';
		$t      = $themes[ $key ];
		$vars   = array(
			'--pcx-accent-from'     => $t['accent_from'],
			'--pcx-accent-mid'      => $t['accent_mid'],
			'--pcx-accent-to'       => $t['accent_to'],
			'--pcx-bg'              => $t['bg'],
			'--pcx-surface'         => $t['surface'],
			'--pcx-surface-alt'     => $t['surface_alt'],
			'--pcx-border'          => $t['border'],
			'--pcx-text'            => $t['text'],
			'--pcx-text-soft'       => $t['text_soft'],
			'--pcx-text-faint'      => $t['text_faint'],
			'--pcx-hero-shape'      => $settings['hero_shape'],
			'--pcx-hero-max-height' => (int) $settings['hero_max_height'] . 'px',
			'--pcx-card-shape'      => $settings['card_shape'],
			'--pcx-scale'           => (string) self::text_icon_scale_factor( $settings['text_icon_scale'] ),
		);
		if ( ! empty( $t['dark'] ) ) {
			$vars['--pcx-shadow-sm'] = '0 1px 2px rgba(0,0,0,.35), 0 1px 1px rgba(0,0,0,.25)';
			$vars['--pcx-shadow']    = '0 10px 30px -12px rgba(0,0,0,.55)';
			$vars['--pcx-shadow-lg'] = '0 24px 60px -16px rgba(0,0,0,.65)';
		}
		if ( ! empty( $t['filter_accent'] ) ) {
			$vars['--pcx-filter-accent'] = $t['filter_accent'];
		}
		foreach ( array( 'radius_sm', 'radius', 'radius_lg', 'radius_pill' ) as $r ) {
			if ( isset( $t[ $r ] ) ) {
				$vars[ '--pcx-' . str_replace( '_', '-', $r ) ] = $t[ $r ];
			}
		}
		return $vars;
	}

	public static function theme_inline_css( $settings ) {
		$body = '';
		foreach ( self::theme_css_vars( $settings ) as $name => $value ) {
			$body .= esc_html( $name ) . ':' . esc_html( $value ) . ';';
		}
		return self::theme_selector_list() . '{' . $body . '}' . self::theme_extra_css( $settings );
	}

	/**
	 * Extra rules for themes that declare a 'line' (thin colored line on top of cards,
	 * filter panel and compare window, neutral grey table headers). Only the SvetX theme
	 * uses it; every other theme gets an empty string, so nothing changes for them.
	 */
	public static function theme_extra_css( $settings ) {
		$themes = self::color_themes();
		$key    = isset( $settings['color_theme'] ) ? $settings['color_theme'] : '';
		if ( empty( $themes[ $key ]['line'] ) ) {
			return '';
		}
		$line = $themes[ $key ]['line'];
		if ( ! preg_match( '/^linear-gradient\([#0-9a-zA-Z,.%\s]+\)$/', $line ) ) {
			return '';
		}
		$css  = '.pcx-card,.pcx-filters,.pcx-modal{position:relative}';
		$css .= '.pcx-card::before,.pcx-filters::before{content:"";position:absolute;left:0;right:0;top:0;height:3px;background:' . $line . ';z-index:3;pointer-events:none}';
		$css .= '.pcx-modal{background:' . $line . ' top/100% 4px no-repeat,var(--pcx-surface)}';
		$css .= '.pcx-card:hover{border-color:var(--pcx-border)}';
		$css .= '.pcx-card-media{background:var(--pcx-surface-alt)}';
		$css .= '.pcx-badge{background:#111}';
		$css .= '.pcx-modal table thead th,.pcx-compare-static table thead th{background:var(--pcx-surface-alt);color:#374151;text-transform:uppercase;letter-spacing:.06em}';
		$css .= '.pcx-modal tbody th,.pcx-modal td:first-child,.pcx-compare-static tbody th,.pcx-compare-static td:first-child{background:#F6F7F9}';
		$css .= '.pcx-modal td[colspan],.pcx-modal th[colspan],.pcx-compare-static td[colspan],.pcx-compare-static th[colspan]{color:var(--pcx-accent-mid)}';
		return $css;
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

	/**
	 * Plain-text note about the separate Pro edition (no locked controls).
	 */
	private function pro_note( $text ) {
		echo '<p class="description pcx-pro-note">' . esc_html( $text ) . ' <a href="' . esc_url( SVPCX_Limits::upgrade_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Available in Pro', 'svetix-product-compare-hub' ) . '</a></p>';
	}

	public function render_settings_page() {
		$s = self::get_settings();
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Product Compare Hub — Settings', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'Lite edition: unlimited products and unlimited comparison. Nothing here is locked. A separate Pro plugin with more features can be tried for 7 days. Free and Pro include plugin updates only, no support.', 'svetix-product-compare-hub' ); ?></p>
			<?php settings_errors( 'svpcx_settings' ); ?>

			<div class="pcx-admin-intro">
				<h2><?php esc_html_e( 'Quick start', 'svetix-product-compare-hub' ); ?> <a class="button button-small" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-guide' ) ); ?>"><?php esc_html_e( 'How it works', 'svetix-product-compare-hub' ); ?></a></h2>
				<ol>
					<li><?php printf( /* translators: %s: link */ esc_html__( 'Define the attributes of your products in %s (groups such as Display, Performance…; each attribute can be filterable and/or shown on the catalog card).', 'svetix-product-compare-hub' ), '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-attributes' ) ) . '">' . esc_html__( 'Attributes', 'svetix-product-compare-hub' ) . '</a>' ); ?></li>
					<li><?php esc_html_e( 'Add products (with brand, category, description, price and one image).', 'svetix-product-compare-hub' ); ?></li>
					<li><?php esc_html_e( 'Put the shortcode on a page:', 'svetix-product-compare-hub' ); ?> <code>[svpcx_catalog]</code> — <?php esc_html_e( 'optional:', 'svetix-product-compare-hub' ); ?> <code>[svpcx_catalog category="laptops"]</code>, <code>[svpcx_product id="123"]</code>. <?php printf( /* translators: %s: url */ esc_html__( 'The automatic archive is also available at %s.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( get_post_type_archive_link( SVPCX_POST_TYPE ) ) . '" target="_blank">' . esc_html( get_post_type_archive_link( SVPCX_POST_TYPE ) ) . '</a>' ); ?></li>
				</ol>
			</div>

			<form method="post">
				<?php wp_nonce_field( 'svpcx_save_settings', 'svpcx_settings_nonce' ); ?>

				<h2><?php esc_html_e( 'Look & feel', 'svetix-product-compare-hub' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="color_theme"><?php esc_html_e( 'Color theme', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<?php $this->option_select( 'color_theme', wp_list_pluck( self::color_themes(), 'label' ), $s['color_theme'] ); ?>
							<p class="description"><?php esc_html_e( 'A theme sets every color at once (background, text, accent gradient).', 'svetix-product-compare-hub' ); ?></p>
							<?php $this->pro_note( __( '12 themes and custom accent colors.', 'svetix-product-compare-hub' ) ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="text_icon_scale"><?php esc_html_e( 'Text and icon size', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'text_icon_scale', self::text_icon_scales(), $s['text_icon_scale'] ); ?></td>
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
							<p class="description"><?php esc_html_e( 'Brands in the filter are listed alphabetically.', 'svetix-product-compare-hub' ); ?></p>
							<?php $this->pro_note( __( 'Manual drag & drop order of products and brands.', 'svetix-product-compare-hub' ) ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="card_badge"><?php esc_html_e( 'Badge on the catalog card', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'card_badge', array( 'brand' => __( 'Brand', 'svetix-product-compare-hub' ), 'category' => __( 'Category', 'svetix-product-compare-hub' ), 'none' => __( 'None', 'svetix-product-compare-hub' ) ), $s['card_badge'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Toolbar style', 'svetix-product-compare-hub' ); ?></th>
						<td>
							<?php $this->option_radios( 'toolbar_style', self::toolbar_styles(), $s['toolbar_style'] ); ?>
							<p class="description"><?php esc_html_e( 'The catalog uses the toolbar layout: search box with a collapsible filter panel under it, centered at a maximum width of 1240 px.', 'svetix-product-compare-hub' ); ?></p>
							<?php $this->pro_note( __( 'Sidebar filters and full-width layouts.', 'svetix-product-compare-hub' ) ); ?>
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
						<th scope="row"><label for="hero_background"><?php esc_html_e( 'Background behind the main image', 'svetix-product-compare-hub' ); ?></label></th>
						<td><?php $this->option_select( 'hero_background', self::hero_backgrounds(), $s['hero_background'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="open_animation"><?php esc_html_e( 'Opening animation — product page', 'svetix-product-compare-hub' ); ?></label></th>
						<td>
							<?php $this->option_select( 'open_animation', self::open_animations(), $s['open_animation'] ); ?>
							<?php $this->pro_note( __( 'Colour variants with an image gallery per colour, lightbox, highlights and related products on the product page.', 'svetix-product-compare-hub' ) ); ?>
						</td>
					</tr>
				</table>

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
							<label style="display:block;"><input type="checkbox" name="compare_show_images" value="1" <?php checked( ! empty( $s['compare_show_images'] ) ); ?>> <?php esc_html_e( 'Show product thumbnails at the top of the comparison table', 'svetix-product-compare-hub' ); ?></label>
							<?php $this->pro_note( __( '"Show only differences" toggle and the fixed comparison shortcode.', 'svetix-product-compare-hub' ) ); ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Languages', 'svetix-product-compare-hub' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The interface follows the WordPress site language. Translations are installed automatically from translate.wordpress.org when available for your language.', 'svetix-product-compare-hub' ); ?></p>
				<?php $this->pro_note( __( 'Per-visitor flag switcher with 5 bundled languages (English, Italian, French, German, Serbian).', 'svetix-product-compare-hub' ) ); ?>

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
		$settings_url = admin_url( 'edit.php?post_type=' . SVPCX_POST_TYPE . '&page=svpcx-settings' );
		$step         = function ( $n, $title, $html ) {
			echo wp_kses( '<div class="pcx-guide-step"><div class="pcx-guide-n">' . (int) $n . '</div><div><h3>' . esc_html( $title ) . '</h3>' . $html . '</div></div>', svpcx_allowed_html() );
		};
		?>
		<div class="wrap pcx-admin-wrap pcx-guide">
			<h1><?php esc_html_e( 'How Product Compare Hub works', 'svetix-product-compare-hub' ); ?></h1>
			<p class="pcx-guide-intro"><?php esc_html_e( 'Product Compare Hub turns any list of products — laptops, headphones, bikes, coffee machines, services — into a catalog with live search, filters, spec sheets and a side-by-side comparison. You decide which characteristics describe your products; the plugin builds the forms, the filters and the comparison table around them. This is the Lite edition: unlimited products, unlimited comparison, no locked features.', 'svetix-product-compare-hub' ); ?></p>
			<?php if ( SVPCX_DEMO_MODE ) : ?>
				<div class="notice notice-info inline"><p><strong><?php esc_html_e( 'DEMO', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'This is a shared test installation: try every step below freely. All data goes back to the sample catalog every 5 minutes.', 'svetix-product-compare-hub' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Quick start in 4 steps', 'svetix-product-compare-hub' ); ?></h2>
			<div class="pcx-guide-steps">
				<?php
				$step( 1, __( 'Define the attributes', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %s: link */ esc_html__( 'Go to %s. Attributes are organised in groups (for example Display, Performance, Battery). For each attribute choose the type — text, number with unit, list of values, yes/no or long text — and tick "Filter" to offer it as a catalog filter and "Card" to show it on the product card. Drag groups and attributes to reorder them. A default set is already there: rename, remove or extend it.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $attr_url ) . '">' . esc_html__( 'Attributes', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				$step( 2, __( 'Add your products', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %1$s: link, %2$s: link */ esc_html__( 'Open %1$s (or %2$s). Each product has a name, a subtitle, a short and a long description, a brand, a category, a release date, a price, one image and one value for every attribute you defined. Save with "Publish".', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $new_url ) . '">' . esc_html__( 'Add new product', 'svetix-product-compare-hub' ) . '</a>', '<a href="' . esc_url( $products_url ) . '">' . esc_html__( 'All products', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				$step( 3, __( 'Put the catalog on a page', 'svetix-product-compare-hub' ), '<p>' . esc_html__( 'Create a page and insert the shortcode', 'svetix-product-compare-hub' ) . ' <code>[svpcx_catalog]</code>. ' . esc_html__( 'Optional variants:', 'svetix-product-compare-hub' ) . ' <code>[svpcx_catalog category="laptops"]</code>, <code>[svpcx_catalog brand="acme" per_page="8"]</code>, <code>[svpcx_product id="123"]</code> ' . esc_html__( '(one product)', 'svetix-product-compare-hub' ) . '. ' . esc_html__( 'Every product also gets its own page automatically.', 'svetix-product-compare-hub' ) . '</p>' );
				$step( 4, __( 'Tune the look', 'svetix-product-compare-hub' ), '<p>' . sprintf( /* translators: %s: link */ esc_html__( 'In %s pick one of the 3 colour themes (light, dark, neutral), the toolbar style, the image shapes, the number of products per page, the catalog order and the comparison options.', 'svetix-product-compare-hub' ), '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'svetix-product-compare-hub' ) . '</a>' ) . '</p>' );
				?>
			</div>

			<h2><?php esc_html_e( 'Managing products', 'svetix-product-compare-hub' ); ?></h2>
			<ul class="pcx-guide-list">
				<li><strong><?php esc_html_e( 'Edit', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'open the product from "All products", change anything and click "Update". Changes are live immediately.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Delete', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'hover a product in the list and click "Trash" (or select several and use "Bulk actions > Move to Trash"). A trashed product disappears from the site; it can be restored or deleted permanently from the Trash view.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Hide without deleting', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'switch the product to "Draft": it stays in the admin but not on the site.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Brands and categories', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'created directly from the product screen or from the Brands / Categories menus; they feed the filters.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Image', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'one picture per product, chosen in the "Product image" box (or the WordPress featured image). It is used in the catalog, on the product page and in the comparison table.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Order', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'by release date, name, date added or price, chosen in Settings.', 'svetix-product-compare-hub' ); ?></li>
				<li><strong><?php esc_html_e( 'Sample products', 'svetix-product-compare-hub' ); ?></strong> — <?php esc_html_e( 'the 20 fictional products installed at the start can be removed with one click in Settings > Tools.', 'svetix-product-compare-hub' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'What visitors get', 'svetix-product-compare-hub' ); ?></h2>
			<ul class="pcx-guide-list">
				<li><?php esc_html_e( 'Live search and filters by brand, category and every attribute you flagged, with result count and "load more".', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'A product page with the main image, description and the full spec sheet grouped by attribute group.', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'A comparison bar: pick any number of products and compare all their attributes side by side.', 'svetix-product-compare-hub' ); ?></li>
				<li><?php esc_html_e( 'The interface in the language of your WordPress site.', 'svetix-product-compare-hub' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Available in Pro', 'svetix-product-compare-hub' ); ?></h2>
			<p><?php esc_html_e( 'The separate Pro plugin adds: 5 languages with a flag switcher for visitors, 12 colour themes with custom accent colours, 3 layouts (toolbar, sidebar, full width), colour variants with an image gallery per colour and a lightbox, a glossary of technical terms with "i" popups, a "show only differences" comparison, related products and highlights, manual drag & drop ordering, the fixed comparison shortcode and an installable web app. 7-day trial, updates only, no support, no refunds.', 'svetix-product-compare-hub' ); ?> <a href="<?php echo esc_url( SVPCX_Limits::upgrade_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'More about Pro', 'svetix-product-compare-hub' ); ?></a> · <a href="https://svetix.ch/spacetool/" target="_blank" rel="noopener"><?php esc_html_e( 'Live demo', 'svetix-product-compare-hub' ); ?></a></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Attributes page (schema editor)                                      */
	/* ------------------------------------------------------------------ */

	public function render_attributes_page() {
		$groups = SVPCX_Schema::instance()->get_groups();
		?>
		<div class="wrap pcx-admin-wrap">
			<h1><?php esc_html_e( 'Attributes', 'svetix-product-compare-hub' ); ?></h1>
			<p><?php esc_html_e( 'Organize the specifications of your products in groups. Every attribute becomes a field in the product edit screen, a row in the spec sheet and in the comparison table; tick "Filter" to offer it as a catalog filter and "Card" to show it on the catalog card. Drag groups and attributes to reorder them.', 'svetix-product-compare-hub' ); ?></p>
			<?php settings_errors( 'svpcx_schema' ); ?>
			<form method="post" id="pcx-schema-form">
				<?php wp_nonce_field( 'svpcx_save_schema', 'svpcx_schema_nonce' ); ?>
				<div id="pcx-schema-groups" data-index="<?php echo (int) count( $groups ); ?>">
					<?php foreach ( $groups as $gi => $group ) : ?>
						<?php $this->render_schema_group( $gi, $group ); ?>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" id="pcx-add-group"><?php esc_html_e( '+ Add group', 'svetix-product-compare-hub' ); ?></button></p>
				<script type="text/html" id="tmpl-pcx-schema-group"><?php $this->render_schema_group( '__G__', array( 'key' => '', 'title' => '', 'icon' => 'info', 'attributes' => array() ) ); ?></script>
				<script type="text/html" id="tmpl-pcx-schema-attr"><?php $this->render_schema_attr( '__G__', '__A__', array( 'key' => '', 'label' => '', 'type' => 'text', 'unit' => '', 'filter' => 0, 'card' => 0 ) ); ?></script>
				<p class="submit"><button type="submit" name="svpcx_schema_submit" class="button button-primary"><?php esc_html_e( 'Save attributes', 'svetix-product-compare-hub' ); ?></button></p>
			</form>
			<?php $this->pro_note( __( 'A glossary of technical terms with "i" popups next to attributes.', 'svetix-product-compare-hub' ) ); ?>
		</div>
		<?php
	}

	private function render_schema_group( $gi, $group ) {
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
				<span><?php esc_html_e( 'Label', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Type', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Unit', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Filter', 'svetix-product-compare-hub' ); ?></span><span><?php esc_html_e( 'Card', 'svetix-product-compare-hub' ); ?></span><span></span>
			</div>
			<div class="pcx-schema-attrs" data-attrs data-index="<?php echo (int) count( $group['attributes'] ); ?>">
				<?php foreach ( $group['attributes'] as $ai => $attr ) : ?>
					<?php $this->render_schema_attr( $gi, $ai, $attr ); ?>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button button-small pcx-add-attr"><?php esc_html_e( '+ Add attribute', 'svetix-product-compare-hub' ); ?></button></p>
		</div>
		<?php
	}

	private function render_schema_attr( $gi, $ai, $attr ) {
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
			<label class="pcx-schema-check"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[filter]" value="1" <?php checked( ! empty( $attr['filter'] ) ); ?>></label>
			<label class="pcx-schema-check"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[card]" value="1" <?php checked( ! empty( $attr['card'] ) ); ?>></label>
			<button type="button" class="button-link pcx-remove-attr" aria-label="<?php esc_attr_e( 'Remove attribute', 'svetix-product-compare-hub' ); ?>">&times;</button>
		</div>
		<?php
	}
}
