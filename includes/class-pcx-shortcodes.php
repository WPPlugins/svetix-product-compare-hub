<?php
/**
 * Shortcodes: [svpcx_catalog] (catalog with filters/search/compare),
 * [svpcx_product id=""] (single product) and [svpcx_compare ids=""] (static
 * comparison). Also hosts the shared product query used by the AJAX filter.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Shortcodes {

	private static $instance = null;
	private static $printed_global_ui = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'svpcx_catalog', array( $this, 'render_catalog' ) );
		add_shortcode( 'svpcx_product', array( $this, 'render_product' ) );
		add_shortcode( 'svpcx_compare', array( $this, 'render_compare' ) );
		add_action( 'wp_footer', array( $this, 'maybe_print_global_ui' ) );
	}

	/**
	 * Sorted terms of a taxonomy, honoring the manual order saved in "Catalog order".
	 */
	private static function ordered_terms( $taxonomy, $manual_order ) {
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		if ( ! empty( $manual_order ) && ! empty( $terms ) ) {
			$position = array_flip( $manual_order );
			$next     = count( $manual_order );
			usort(
				$terms,
				function ( $a, $b ) use ( $position, $next ) {
					$pa = isset( $position[ $a->term_id ] ) ? $position[ $a->term_id ] : $next;
					$pb = isset( $position[ $b->term_id ] ) ? $position[ $b->term_id ] : $next;
					return $pa - $pb;
				}
			);
		}
		return $terms;
	}

	/**
	 * Values available for the filters (categories, brands, products, attributes),
	 * computed on published products only.
	 */
	public static function get_filter_options() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}

		$ids = get_posts(
			array(
				'post_type'      => SVPCX_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$brands     = self::ordered_terms( SVPCX_TAXONOMY_BRAND, SVPCX_Admin::get_manual_brand_order() );
		$categories = self::ordered_terms( SVPCX_TAXONOMY_CATEGORY, array() );

		$brand_rank = array();
		foreach ( $brands as $rank => $t ) {
			$brand_rank[ $t->slug ] = $rank;
		}

		$models = array();
		foreach ( $ids as $id ) {
			$bt = get_the_terms( $id, SVPCX_TAXONOMY_BRAND );
			$hb = $bt && ! is_wp_error( $bt ) && ! empty( $bt[0] );
			$models[] = array(
				'id'         => $id,
				'title'      => get_the_title( $id ),
				'brand'      => $hb ? $bt[0]->slug : '',
				'brand_name' => $hb ? $bt[0]->name : __( 'Other', 'svetix-product-compare-hub' ),
			);
		}
		usort(
			$models,
			function ( $a, $b ) use ( $brand_rank ) {
				if ( $a['brand'] !== $b['brand'] ) {
					$ra = isset( $brand_rank[ $a['brand'] ] ) ? $brand_rank[ $a['brand'] ] : PHP_INT_MAX;
					$rb = isset( $brand_rank[ $b['brand'] ] ) ? $brand_rank[ $b['brand'] ] : PHP_INT_MAX;
					if ( $ra !== $rb ) {
						return $ra - $rb;
					}
					return strcasecmp( $a['brand'], $b['brand'] );
				}
				return strcasecmp( $a['title'], $b['title'] );
			}
		);

		$attributes = array();
		foreach ( SVPCX_Schema::instance()->get_filterable() as $key => $attr ) {
			$values = SVPCX_Schema::filter_values( $attr );
			if ( count( $values ) > 1 ) {
				$attributes[ $key ] = array( 'attr' => $attr, 'values' => $values );
			}
		}

		$cache = array(
			'brands'     => $brands,
			'categories' => $categories,
			'models'     => $models,
			'attributes' => $attributes,
		);
		return $cache;
	}

	/**
	 * Shared product query (initial render + AJAX filtering).
	 *
	 * @param array $request brand[], category[], model, attrs[key][], search, paged, per_page.
	 * @return WP_Query
	 */
	public static function query_products( $request ) {
		$request = wp_parse_args(
			$request,
			array(
				'brand'    => array(),
				'category' => array(),
				'model'    => 0,
				'attrs'    => array(),
				'search'   => '',
				'paged'    => 1,
				'per_page' => 12,
			)
		);

		$args = array(
			'post_type'      => SVPCX_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( ! empty( $request['search'] ) ) {
			$args['s'] = sanitize_text_field( $request['search'] );
		}

		$tax_query = array( 'relation' => 'AND' );
		if ( ! empty( $request['brand'] ) ) {
			$tax_query[] = array(
				'taxonomy' => SVPCX_TAXONOMY_BRAND,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', (array) $request['brand'] ),
			);
		}
		if ( ! empty( $request['category'] ) ) {
			$tax_query[] = array(
				'taxonomy' => SVPCX_TAXONOMY_CATEGORY,
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', (array) $request['category'] ),
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( ! empty( $request['model'] ) ) {
			$args['post__in'] = array( (int) $request['model'] );
		}

		$meta_query = array( 'relation' => 'AND' );
		$schema     = SVPCX_Schema::instance()->get_filterable();
		foreach ( (array) $request['attrs'] as $key => $values ) {
			$key = sanitize_key( $key );
			if ( ! isset( $schema[ $key ] ) ) {
				continue;
			}
			$values = array_filter( array_map( 'sanitize_text_field', (array) $values ), 'strlen' );
			if ( empty( $values ) ) {
				continue;
			}
			$meta_query[] = array(
				'key'     => SVPCX_Schema::filter_meta_key( $key ),
				'value'   => array_values( $values ),
				'compare' => 'IN',
			);
		}
		if ( count( $meta_query ) > 1 ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$all_ids  = get_posts( $args );
		$settings = SVPCX_Admin::get_settings();

		switch ( $settings['catalog_sort'] ) {
			case 'name_asc':
				usort( $all_ids, array( __CLASS__, 'compare_by_name_asc' ) );
				break;
			case 'newest_added':
				usort( $all_ids, function ( $a, $b ) { return $b - $a; } );
				break;
			case 'custom':
				$manual = SVPCX_Admin::get_manual_product_order();
				if ( empty( $manual ) ) {
					usort( $all_ids, array( __CLASS__, 'compare_by_release_date' ) );
					break;
				}
				$position = array_flip( $manual );
				usort(
					$all_ids,
					function ( $a, $b ) use ( $position ) {
						$ka = isset( $position[ $a ] );
						$kb = isset( $position[ $b ] );
						if ( $ka && $kb ) {
							return $position[ $a ] - $position[ $b ];
						}
						if ( $ka || $kb ) {
							return $ka ? -1 : 1;
						}
						return self::compare_by_release_date( $a, $b );
					}
				);
				break;
			case 'release_desc':
			default:
				usort( $all_ids, array( __CLASS__, 'compare_by_release_date' ) );
				break;
		}

		$total    = count( $all_ids );
		$per_page = (int) $request['per_page'] > 0 ? (int) $request['per_page'] : max( 1, $total );
		$paged    = max( 1, (int) $request['paged'] );
		$ids_page = array_slice( $all_ids, ( $paged - 1 ) * $per_page, $per_page );
		if ( empty( $ids_page ) ) {
			$ids_page = array( 0 );
		}

		$query = new WP_Query(
			array(
				'post_type'      => SVPCX_POST_TYPE,
				'post_status'    => 'publish',
				'post__in'       => $ids_page,
				'orderby'        => 'post__in',
				'posts_per_page' => $per_page,
			)
		);
		$query->found_posts   = $total;
		$query->max_num_pages = (int) ceil( $total / $per_page );
		return $query;
	}

	public static function compare_by_release_date( $a, $b ) {
		$da = SVPCX_Render::get_release_date( $a );
		$db = SVPCX_Render::get_release_date( $b );
		if ( $da && $db ) {
			return strcmp( $db, $da );
		}
		if ( $da || $db ) {
			return $da ? -1 : 1;
		}
		return strcasecmp( get_the_title( $a ), get_the_title( $b ) );
	}

	public static function compare_by_name_asc( $a, $b ) {
		return strcasecmp( get_the_title( $a ), get_the_title( $b ) );
	}

	/* ------------------------------------------------------------------ */
	/* [svpcx_catalog]                                                        */
	/* ------------------------------------------------------------------ */

	public function render_catalog( $atts ) {
		$atts = shortcode_atts(
			array(
				'brand'    => '',
				'category' => '',
				'per_page' => 0,
			),
			$atts,
			'svpcx_catalog'
		);

		$settings      = SVPCX_Admin::get_settings();
		$per_page      = $atts['per_page'] ? (int) $atts['per_page'] : (int) $settings['items_per_page'];
		$options       = self::get_filter_options();
		$sidebar       = 'sidebar' === $settings['catalog_layout'];
		$toolbar_style = array_key_exists( $settings['toolbar_style'], SVPCX_Admin::toolbar_styles() ) ? $settings['toolbar_style'] : 'minimal';
		$width_class   = SVPCX_Admin::layout_width_class( $settings );

		$preset_brand    = $atts['brand'] ? array_map( 'sanitize_title', array_map( 'trim', explode( ',', $atts['brand'] ) ) ) : array();
		$preset_category = $atts['category'] ? array_map( 'sanitize_title', array_map( 'trim', explode( ',', $atts['category'] ) ) ) : array();

		$query = self::query_products(
			array(
				'brand'    => $preset_brand,
				'category' => $preset_category,
				'per_page' => $per_page,
				'paged'    => 1,
			)
		);

		$data_attrs = sprintf(
			'data-pcx-catalog data-per-page="%d" data-preset-brand="%s" data-preset-category="%s" data-pcx-models="%s"',
			(int) $per_page,
			esc_attr( implode( ',', $preset_brand ) ),
			esc_attr( implode( ',', $preset_category ) ),
			esc_attr( wp_json_encode( $options['models'] ) )
		);

		ob_start();
		if ( $sidebar ) :
			?>
			<div class="pcx-catalog pcx-catalog-sidebar-layout <?php echo esc_attr( $width_class ); ?>" <?php echo wp_kses( $data_attrs, svpcx_allowed_html() ); ?>>
				<?php echo wp_kses( SVPCX_I18n::switcher_html(), svpcx_allowed_html() ); ?>
				<div class="pcx-layout-sidebar">
					<aside class="pcx-sidebar-filters" id="pcx-filters">
						<div class="pcx-search-box pcx-sidebar-search">
							<?php echo wp_kses( SVPCX_Render::icon( 'search' ), svpcx_allowed_html() ); ?>
							<input type="search" id="pcx-search-input" placeholder="<?php echo esc_attr( SVPCX_I18n::t( $settings['search_placeholder'] ) ); ?>" aria-label="<?php esc_attr_e( 'Search products', 'svetix-product-compare-hub' ); ?>">
						</div>
						<?php self::render_filter_groups( $options, $preset_brand, $preset_category ); ?>
						<button type="button" class="pcx-btn pcx-btn-ghost pcx-btn-sm pcx-sidebar-reset" id="pcx-filters-reset"><?php esc_html_e( 'Reset filters', 'svetix-product-compare-hub' ); ?></button>
					</aside>
					<div class="pcx-catalog-main">
						<p class="pcx-results-count" id="pcx-results-count" aria-live="polite"></p>
						<div class="pcx-grid" id="pcx-catalog-grid" data-pcx-grid><?php self::render_grid_items( $query ); ?></div>
						<div class="pcx-load-more-wrap">
							<button type="button" class="pcx-btn pcx-btn-ghost" id="pcx-load-more" data-page="1" data-max-pages="<?php echo (int) $query->max_num_pages; ?>" <?php echo $query->max_num_pages <= 1 ? 'hidden' : ''; ?>><?php esc_html_e( 'Load more products', 'svetix-product-compare-hub' ); ?></button>
						</div>
					</div>
				</div>
			</div>
			<?php
		else :
			?>
			<div class="pcx-catalog pcx-toolbar-style-<?php echo esc_attr( $toolbar_style ); ?> <?php echo esc_attr( $width_class ); ?>" <?php echo wp_kses( $data_attrs, svpcx_allowed_html() ); ?>>
				<?php echo wp_kses( SVPCX_I18n::switcher_html(), svpcx_allowed_html() ); ?>
				<div class="pcx-toolbar">
					<div class="pcx-search-box">
						<?php echo wp_kses( SVPCX_Render::icon( 'search' ), svpcx_allowed_html() ); ?>
						<input type="search" id="pcx-search-input" placeholder="<?php echo esc_attr( SVPCX_I18n::t( $settings['search_placeholder'] ) ); ?>" aria-label="<?php esc_attr_e( 'Search products', 'svetix-product-compare-hub' ); ?>">
					</div>
					<button type="button" class="pcx-filter-toggle" id="pcx-filter-toggle" aria-expanded="false" aria-controls="pcx-filters">
						<?php echo wp_kses( SVPCX_Render::icon( 'filter' ), svpcx_allowed_html() ); ?>
						<span class="pcx-filter-toggle-label"><?php esc_html_e( 'Filters', 'svetix-product-compare-hub' ); ?></span>
						<span class="pcx-filter-toggle-count" id="pcx-filter-toggle-count" hidden>0</span>
						<?php echo wp_kses( SVPCX_Render::icon( 'chevron', 'pcx-filter-toggle-chevron' ), svpcx_allowed_html() ); ?>
					</button>
				</div>
				<div class="pcx-filters" id="pcx-filters">
					<?php self::render_filter_groups( $options, $preset_brand, $preset_category ); ?>
					<button type="button" class="pcx-btn pcx-btn-ghost pcx-btn-sm" id="pcx-filters-reset"><?php esc_html_e( 'Reset filters', 'svetix-product-compare-hub' ); ?></button>
				</div>
				<p class="pcx-results-count" id="pcx-results-count" aria-live="polite"></p>
				<div class="pcx-grid" id="pcx-catalog-grid" data-pcx-grid><?php self::render_grid_items( $query ); ?></div>
				<div class="pcx-load-more-wrap">
					<button type="button" class="pcx-btn pcx-btn-ghost" id="pcx-load-more" data-page="1" data-max-pages="<?php echo (int) $query->max_num_pages; ?>" <?php echo $query->max_num_pages <= 1 ? 'hidden' : ''; ?>><?php esc_html_e( 'Load more products', 'svetix-product-compare-hub' ); ?></button>
				</div>
			</div>
			<?php
		endif;
		return ob_get_clean();
	}

	private static function render_filter_groups( $options, $preset_brand, $preset_category ) {
		if ( ! empty( $options['categories'] ) && count( $options['categories'] ) > 1 ) {
			$items = array();
			foreach ( $options['categories'] as $t ) {
				$items[] = array( 'value' => $t->slug, 'label' => SVPCX_I18n::t( $t->name ), 'checked' => in_array( $t->slug, $preset_category, true ) );
			}
			self::render_filter_chip_group( esc_html__( 'Category', 'svetix-product-compare-hub' ), 'pcx-filter-category', $items );
		}
		if ( ! empty( $options['brands'] ) ) {
			$items = array();
			foreach ( $options['brands'] as $t ) {
				$items[] = array( 'value' => $t->slug, 'label' => $t->name, 'checked' => in_array( $t->slug, $preset_brand, true ) );
			}
			self::render_filter_chip_group( esc_html__( 'Brand', 'svetix-product-compare-hub' ), 'pcx-filter-brand', $items );
		}
		if ( ! empty( $options['models'] ) ) {
			self::render_model_dropdown( $options['models'] );
		}
		foreach ( $options['attributes'] as $key => $data ) {
			$items = array();
			foreach ( $data['values'] as $value => $label ) {
				$items[] = array( 'value' => $value, 'label' => $label, 'checked' => false );
			}
			self::render_filter_chip_group(
				esc_html( SVPCX_I18n::t( $data['attr']['label'] ) ) . SVPCX_Render::info_button( $data['attr']['glossary'], SVPCX_I18n::t( $data['attr']['label'] ) ),
				'pcx-filter-attr[' . esc_attr( $key ) . ']',
				$items
			);
		}
	}

	private static function render_filter_chip_group( $title_html, $name, $items, $visible_count = 8 ) {
		?>
		<div class="pcx-filter-group">
			<h4><?php echo wp_kses( $title_html, svpcx_allowed_html() ); ?></h4>
			<div class="pcx-filter-options">
				<?php foreach ( $items as $i => $item ) : ?>
					<label class="pcx-check<?php echo $i >= $visible_count ? ' pcx-filter-extra' : ''; ?>"<?php echo $i >= $visible_count ? ' hidden' : ''; ?>>
						<input type="checkbox" data-pcx-filter name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $item['value'] ); ?>" <?php checked( ! empty( $item['checked'] ) ); ?>>
						<span><?php echo esc_html( $item['label'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php if ( count( $items ) > $visible_count ) : ?>
				<button type="button" class="pcx-filter-more-toggle"><?php printf( /* translators: %d: hidden options */ esc_html__( '+ %d more', 'svetix-product-compare-hub' ), count( $items ) - $visible_count ); ?></button>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_model_dropdown( $models ) {
		$by_brand = array();
		foreach ( $models as $m ) {
			$by_brand[ $m['brand'] ]['name']    = $m['brand_name'];
			$by_brand[ $m['brand'] ]['items'][] = $m;
		}
		?>
		<div class="pcx-filter-group">
			<h4><?php esc_html_e( 'Product', 'svetix-product-compare-hub' ); ?></h4>
			<div class="pcx-dropdown">
				<select id="pcx-filter-model" name="pcx-filter-model" data-pcx-model-select>
					<option value=""><?php esc_html_e( '— Any product —', 'svetix-product-compare-hub' ); ?></option>
					<?php foreach ( $by_brand as $slug => $group ) : ?>
						<optgroup label="<?php echo esc_attr( $group['name'] ); ?>">
							<?php foreach ( $group['items'] as $m ) : ?>
								<option value="<?php echo esc_attr( $m['id'] ); ?>" data-brand="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $m['title'] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
				<?php echo wp_kses( SVPCX_Render::icon( 'chevron', 'pcx-dropdown-arrow' ), svpcx_allowed_html() ); ?>
			</div>
		</div>
		<?php
	}

	private static function render_grid_items( $query ) {
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				echo wp_kses( SVPCX_Render::product_card( get_the_ID() ), svpcx_allowed_html() );
			}
			wp_reset_postdata();
		} else {
			echo '<p class="pcx-empty">' . esc_html__( 'No products available yet.', 'svetix-product-compare-hub' ) . '</p>';
		}
	}

	public function render_product( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'svpcx_product' );
		return $atts['id'] ? SVPCX_Render::single_product( (int) $atts['id'] ) : '';
	}

	public function render_compare( $atts ) {
		$atts = shortcode_atts( array( 'ids' => '' ), $atts, 'svpcx_compare' );
		$ids  = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
		return '<div class="pcx-compare-static ' . esc_attr( SVPCX_Admin::layout_width_class( SVPCX_Admin::get_settings() ) ) . '">' . SVPCX_I18n::switcher_html() . SVPCX_Render::compare_table( $ids ) . '</div>';
	}

	/**
	 * Global UI printed once in the footer: glossary popup, compare bar and
	 * modal, lightbox.
	 */
	public function maybe_print_global_ui() {
		if ( self::$printed_global_ui ) {
			return;
		}
		if ( ! wp_script_is( 'svpcx-public', 'enqueued' ) && ! wp_script_is( 'svpcx-public', 'done' ) ) {
			return;
		}
		self::$printed_global_ui = true;
		?>
		<div class="pcx-modal-overlay" id="pcx-info-overlay" hidden>
			<div class="pcx-modal" role="dialog" aria-modal="true" aria-labelledby="pcx-info-title">
				<button type="button" class="pcx-modal-close notranslate" translate="no" id="pcx-info-close" aria-label="<?php esc_attr_e( 'Close', 'svetix-product-compare-hub' ); ?>">&times;</button>
				<span class="pcx-modal-eyebrow"><?php esc_html_e( 'Glossary', 'svetix-product-compare-hub' ); ?></span>
				<h3 id="pcx-info-title"></h3>
				<p id="pcx-info-text"></p>
			</div>
		</div>

		<div class="pcx-modal-overlay" id="pcx-compare-overlay" hidden>
			<div class="pcx-modal pcx-modal-lg" role="dialog" aria-modal="true" aria-labelledby="pcx-compare-title">
				<button type="button" class="pcx-modal-close notranslate" translate="no" id="pcx-compare-close" aria-label="<?php esc_attr_e( 'Close', 'svetix-product-compare-hub' ); ?>">&times;</button>
				<h3 id="pcx-compare-title"><?php esc_html_e( 'Product comparison', 'svetix-product-compare-hub' ); ?></h3>
				<div id="pcx-compare-content"><p class="pcx-empty"><?php esc_html_e( 'No product selected.', 'svetix-product-compare-hub' ); ?></p></div>
			</div>
		</div>

		<div class="pcx-modal-overlay pcx-lightbox-overlay" id="pcx-lightbox-overlay" hidden>
			<div class="pcx-lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Enlarged image', 'svetix-product-compare-hub' ); ?>">
				<button type="button" class="pcx-modal-close notranslate" translate="no" id="pcx-lightbox-close" aria-label="<?php esc_attr_e( 'Close', 'svetix-product-compare-hub' ); ?>">&times;</button>
				<button type="button" class="pcx-lightbox-nav pcx-lightbox-prev" id="pcx-lightbox-prev" aria-label="<?php esc_attr_e( 'Previous image', 'svetix-product-compare-hub' ); ?>"><?php echo wp_kses( SVPCX_Render::icon( 'chevron' ), svpcx_allowed_html() ); ?></button>
				<div class="pcx-lightbox-stage">
					<img src="" alt="" id="pcx-lightbox-image" class="pcx-lightbox-image">
					<span class="pcx-lightbox-counter" id="pcx-lightbox-counter" hidden></span>
				</div>
				<button type="button" class="pcx-lightbox-nav pcx-lightbox-next" id="pcx-lightbox-next" aria-label="<?php esc_attr_e( 'Next image', 'svetix-product-compare-hub' ); ?>"><?php echo wp_kses( SVPCX_Render::icon( 'chevron' ), svpcx_allowed_html() ); ?></button>
			</div>
		</div>

		<div class="pcx-compare-bar" id="pcx-compare-bar" hidden>
			<div class="pcx-compare-bar-inner">
				<div class="pcx-compare-bar-thumbs" id="pcx-compare-bar-thumbs"></div>
				<span class="pcx-compare-bar-count" id="pcx-compare-bar-count"></span>
				<div class="pcx-compare-bar-actions">
					<button type="button" class="pcx-btn pcx-btn-ghost pcx-btn-sm" id="pcx-compare-bar-clear"><?php esc_html_e( 'Clear', 'svetix-product-compare-hub' ); ?></button>
					<button type="button" class="pcx-btn pcx-btn-primary pcx-btn-sm" id="pcx-compare-bar-open"><?php echo wp_kses( SVPCX_Render::icon( 'compare' ), svpcx_allowed_html() ); ?> <?php esc_html_e( 'Compare now', 'svetix-product-compare-hub' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}
