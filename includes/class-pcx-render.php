<?php
/**
 * Shared rendering: catalog card, product page, comparison table and spec
 * rows. Used by templates, shortcodes and AJAX so the markup is identical
 * everywhere.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Render {

	/* ------------------------------------------------------------------ */
	/* Data helpers                                                        */
	/* ------------------------------------------------------------------ */

	public static function get_attrs( $post_id ) {
		$attrs = get_post_meta( $post_id, '_svpcx_attrs', true );
		return is_array( $attrs ) ? $attrs : array();
	}

	public static function get_release_date( $post_id ) {
		$date = get_post_meta( $post_id, '_svpcx_release_date', true );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ? $date : '';
	}

	public static function format_release_date( $post_id, $format = 'j F Y' ) {
		$date = self::get_release_date( $post_id );
		if ( ! $date ) {
			return '';
		}
		$timestamp = strtotime( $date );
		if ( ! $timestamp ) {
			return '';
		}
		return date_i18n( $format, $timestamp );
	}

	public static function get_price( $post_id ) {
		return trim( (string) get_post_meta( $post_id, '_svpcx_price', true ) );
	}

	/**
	 * URL of the main image picked in the product editor (may be a data: URI
	 * for the sample illustrations). Empty when the product relies on the
	 * WordPress featured image instead.
	 */
	public static function get_main_image( $post_id ) {
		$url = get_post_meta( $post_id, '_svpcx_cover_image', true );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Image used everywhere (catalog card, product page, compare bar and
	 * comparison table): the main image field, else the featured image.
	 */
	public static function get_thumb_url( $post_id, $size = 'medium_large' ) {
		$main = self::get_main_image( $post_id );
		if ( $main ) {
			return $main;
		}
		if ( has_post_thumbnail( $post_id ) ) {
			return get_the_post_thumbnail_url( $post_id, $size );
		}
		return '';
	}

	public static function get_brand_name( $post_id ) {
		$terms = get_the_terms( $post_id, SVPCX_TAXONOMY_BRAND );
		return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
	}

	public static function get_category_name( $post_id ) {
		$terms = get_the_terms( $post_id, SVPCX_TAXONOMY_CATEGORY );
		return ( $terms && ! is_wp_error( $terms ) ) ? SVPCX_Schema::label( $terms[0]->name ) : '';
	}

	/**
	 * Like esc_url() but also allows "data:" URIs (the sample illustrations
	 * are inline SVGs; no third-party photos are shipped).
	 */
	public static function esc_image_url( $url ) {
		return esc_url( $url, array( 'http', 'https', 'data' ) );
	}

	/**
	 * Sanitizes an image URL for storage: regular URLs go through
	 * esc_url_raw(), inline "data:image/...;base64," illustrations (the
	 * sample products) are kept when their payload is valid base64.
	 */
	public static function sanitize_image_url( $url ) {
		$url = trim( (string) $url );
		if ( preg_match( '#^data:image/(svg\+xml|png|jpeg|gif|webp);base64,([A-Za-z0-9+/=]+)$#', $url ) ) {
			return $url;
		}
		return esc_url_raw( $url );
	}

	/* ------------------------------------------------------------------ */
	/* Icons                                                                */
	/* ------------------------------------------------------------------ */

	public static function icon( $name, $extra_class = '' ) {
		$icons = array(
			'display'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="13" rx="2"/><path d="M8 21h8M12 18v3" stroke-linecap="round"/></svg>',
			'chip'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3" stroke-linecap="round"/></svg>',
			'camera'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="3.5"/></svg>',
			'battery'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="8" width="17" height="9" rx="2"/><path d="M22 11v3" stroke-linecap="round"/><path d="M6 12h4" stroke-linecap="round"/></svg>',
			'signal'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11a15 15 0 0 1 18 0"/><path d="M6.5 14.5a10 10 0 0 1 11 0"/><path d="M10 18a5 5 0 0 1 4 0"/><circle cx="12" cy="20.5" r="0.8" fill="currentColor" stroke="none"/></svg>',
			'shield'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z"/><path d="m9 12 2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
			'info'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><circle cx="12" cy="12" r="9.2"/><path d="M12 11v5.5" stroke-linecap="round"/><circle cx="12" cy="7.7" r="1.1" fill="currentColor" stroke="none"/></svg>',
			'compare'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3v14M8 17l-4-4M8 17l4-4"/><path d="M16 21V7M16 7l-4 4M16 7l4 4"/></svg>',
			'search'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.6-4.6"/></svg>',
			'close'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 5l14 14M19 5 5 19"/></svg>',
			'chevron'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>',
			'filter'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg>',
			'sparkles' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v4M12 17v4M4 12h4M16 12h4M6 6l2.5 2.5M15.5 15.5 18 18M18 6l-2.5 2.5M8.5 15.5 6 18"/><circle cx="12" cy="12" r="2.3"/></svg>',
			'calendar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10h17"/><circle cx="8.2" cy="14.3" r="1" fill="currentColor" stroke="none"/><circle cx="12" cy="14.3" r="1" fill="currentColor" stroke="none"/><circle cx="8.2" cy="17.6" r="1" fill="currentColor" stroke="none"/></svg>',
			'audio'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="7" rx="1.5"/><rect x="17" y="13" width="4" height="7" rx="1.5"/></svg>',
			'box'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8l9-4 9 4-9 4-9-4Z"/><path d="M3 8v8l9 4 9-4V8"/><path d="M12 12v8"/></svg>',
			'ruler'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="9" width="18" height="6" rx="1.5"/><path d="M7 9v3M11 9v2M15 9v3M19 9v2"/></svg>',
			'tag'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12V4h8l10 10-8 8L3 12Z"/><circle cx="8" cy="9" r="1.4"/></svg>',
			'leaf'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14Z"/><path d="M5 19c3-4 6-7 10-9"/></svg>',
			'bolt'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/></svg>',
		);
		if ( ! isset( $icons[ $name ] ) ) {
			return '';
		}
		$class = trim( 'notranslate ' . $extra_class );
		return str_replace( '<svg ', '<svg translate="no" class="' . esc_attr( $class ) . '" ', $icons[ $name ] );
	}

	/* ------------------------------------------------------------------ */
	/* Spec rows                                                            */
	/* ------------------------------------------------------------------ */

	public static function spec_row( $label, $value, $is_long = false ) {
		if ( '' === trim( (string) $value ) ) {
			return '';
		}
		return sprintf(
			'<div class="pcx-spec-row%3$s"><span class="pcx-spec-label">%1$s</span><span class="pcx-spec-value">%2$s</span></div>',
			esc_html( $label ),
			$is_long ? nl2br( esc_html( $value ) ) : esc_html( $value ),
			$is_long ? ' pcx-spec-row-long' : ''
		);
	}

	/**
	 * Full spec sheet of a product: one section per schema group with at
	 * least one filled attribute.
	 */
	public static function render_spec_sections( $post_id ) {
		$attrs = self::get_attrs( $post_id );
		$out   = '';

		$release_date = self::format_release_date( $post_id );
		$category     = self::get_category_name( $post_id );
		$brand        = self::get_brand_name( $post_id );
		$rows         = '';
		$rows        .= self::spec_row( __( 'Category', 'svetix-product-compare-hub' ), $category );
		$rows        .= self::spec_row( __( 'Brand', 'svetix-product-compare-hub' ), $brand );
		$rows        .= self::spec_row( __( 'Release date', 'svetix-product-compare-hub' ), $release_date );
		if ( $rows ) {
			$out .= '<div class="pcx-spec-section"><h3 class="pcx-spec-section-title"><span class="pcx-icon-badge">' . self::icon( 'info' ) . '</span>' . esc_html__( 'Overview', 'svetix-product-compare-hub' ) . '</h3><div class="pcx-spec-grid">' . $rows . '</div></div>';
		}

		foreach ( SVPCX_Schema::instance()->get_groups() as $group ) {
			$rows = '';
			foreach ( $group['attributes'] as $attr ) {
				if ( ! isset( $attrs[ $attr['key'] ] ) || '' === trim( (string) $attrs[ $attr['key'] ] ) ) {
					continue;
				}
				$rows .= self::spec_row( SVPCX_Schema::label( $attr['label'] ), SVPCX_Schema::format_value( $attr, $attrs[ $attr['key'] ] ), 'longtext' === $attr['type'] );
			}
			if ( '' === $rows ) {
				continue;
			}
			$out .= '<div class="pcx-spec-section">';
			$out .= '<h3 class="pcx-spec-section-title"><span class="pcx-icon-badge">' . self::icon( $group['icon'] ) . '</span>' . esc_html( SVPCX_Schema::label( $group['title'] ) ) . '</h3>';
			$out .= '<div class="pcx-spec-grid">' . $rows . '</div>';
			$out .= '</div>';
		}

		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Main image (product page)                                            */
	/* ------------------------------------------------------------------ */

	public static function render_main_image( $post_id ) {
		$settings     = SVPCX_Admin::get_settings();
		$effect_class = 'pcx-img-effect-' . $settings['image_effect'];
		$bg_class     = 'pcx-hero-bg-' . $settings['hero_background'];
		$main_image   = self::get_main_image( $post_id );

		if ( $main_image ) {
			$inner = '<img src="' . self::esc_image_url( $main_image ) . '" alt="' . esc_attr( get_the_title( $post_id ) ) . '" class="pcx-hero-image">';
		} elseif ( has_post_thumbnail( $post_id ) ) {
			$inner = get_the_post_thumbnail( $post_id, 'large', array( 'class' => 'pcx-hero-image' ) );
		} else {
			$inner = '<div class="pcx-hero-empty">' . self::icon( 'box' ) . '</div>';
		}
		return '<div class="pcx-hero"><div class="pcx-hero-main ' . esc_attr( $effect_class ) . ' ' . esc_attr( $bg_class ) . '">' . $inner . '<div class="pcx-hero-glow" aria-hidden="true"></div></div></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Catalog card                                                         */
	/* ------------------------------------------------------------------ */

	public static function product_card( $post_id ) {
		$brand_name   = self::get_brand_name( $post_id );
		$category     = self::get_category_name( $post_id );
		$subtitle     = get_post_meta( $post_id, '_svpcx_subtitle', true );
		$release_date = self::format_release_date( $post_id, 'M Y' );
		$price        = self::get_price( $post_id );
		$thumb_url    = self::get_thumb_url( $post_id );
		$attrs        = self::get_attrs( $post_id );
		$settings     = SVPCX_Admin::get_settings();
		$badge        = 'category' === $settings['card_badge'] ? $category : $brand_name;

		$meta_items = array();
		foreach ( SVPCX_Schema::instance()->get_card_attributes() as $key => $attr ) {
			if ( isset( $attrs[ $key ] ) && '' !== trim( (string) $attrs[ $key ] ) ) {
				$txt = SVPCX_Schema::format_value_short( $attr, $attrs[ $key ] );
				if ( 'yesno' === $attr['type'] ) {
					$txt = SVPCX_Schema::label( $attr['label'] ) . ': ' . $txt;
				}
				$meta_items[] = $txt;
			}
			if ( count( $meta_items ) >= 4 ) {
				break;
			}
		}

		ob_start();
		?>
		<article class="pcx-card" data-pcx-card data-id="<?php echo (int) $post_id; ?>" data-name="<?php echo esc_attr( get_the_title( $post_id ) ); ?>" data-brand="<?php echo esc_attr( $brand_name ); ?>">
			<a class="pcx-card-media pcx-img-effect-<?php echo esc_attr( $settings['image_effect'] ); ?>" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>">
				<?php if ( $thumb_url ) : ?>
					<img src="<?php echo esc_url( $thumb_url, array( 'http', 'https', 'data' ) ); ?>" alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?>" loading="lazy">
				<?php else : ?>
					<span class="pcx-card-media-placeholder"><?php echo wp_kses( self::icon( 'box' ), svpcx_allowed_html() ); ?></span>
				<?php endif; ?>
				<?php if ( $badge ) : ?><span class="pcx-badge"><?php echo esc_html( $badge ); ?></span><?php endif; ?>
			</a>
			<div class="pcx-card-body">
				<h3 class="pcx-card-title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></h3>
				<?php if ( $subtitle ) : ?><p class="pcx-card-subtitle"><?php echo esc_html( $subtitle ); ?></p><?php endif; ?>

				<ul class="pcx-card-meta">
					<?php if ( $release_date ) : ?><li class="pcx-card-meta-release"><?php echo wp_kses( self::icon( 'calendar' ), svpcx_allowed_html() ); ?><?php echo esc_html( $release_date ); ?></li><?php endif; ?>
					<?php if ( $price ) : ?><li class="pcx-card-meta-price"><?php echo esc_html( $price ); ?></li><?php endif; ?>
					<?php foreach ( $meta_items as $txt ) : ?><li><?php echo esc_html( $txt ); ?></li><?php endforeach; ?>
				</ul>

				<div class="pcx-card-actions">
					<a class="pcx-btn pcx-btn-primary" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php esc_html_e( 'View details', 'svetix-product-compare-hub' ); ?></a>
					<label class="pcx-btn pcx-btn-ghost pcx-compare-toggle">
						<input type="checkbox" data-pcx-compare-checkbox value="<?php echo (int) $post_id; ?>">
						<?php echo wp_kses( self::icon( 'compare' ), svpcx_allowed_html() ); ?>
						<span><?php esc_html_e( 'Compare', 'svetix-product-compare-hub' ); ?></span>
					</label>
				</div>
			</div>
		</article>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Product page                                                         */
	/* ------------------------------------------------------------------ */

	public static function single_product( $post_id ) {
		if ( ! $post_id || SVPCX_POST_TYPE !== get_post_type( $post_id ) ) {
			return '';
		}
		$brand_name = self::get_brand_name( $post_id );
		$category   = self::get_category_name( $post_id );
		$subtitle   = get_post_meta( $post_id, '_svpcx_subtitle', true );
		$excerpt    = get_the_excerpt( $post_id );
		$content    = apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
		$settings   = SVPCX_Admin::get_settings();
		$attrs      = self::get_attrs( $post_id );

		// "multi" attributes flagged for the card become pill selectors (variants) next to the title.
		$variant_pickers = array();
		foreach ( SVPCX_Schema::instance()->get_card_attributes() as $key => $attr ) {
			if ( 'multi' !== $attr['type'] || empty( $attrs[ $key ] ) ) {
				continue;
			}
			$values = SVPCX_Schema::split_multi( $attrs[ $key ] );
			if ( count( $values ) > 1 ) {
				$variant_pickers[] = array( 'attr' => $attr, 'values' => $values );
			}
		}

		ob_start();
		?>
		<div class="pcx-single" data-pcx-single data-id="<?php echo (int) $post_id; ?>">
			<div class="pcx-single-hero">
				<div class="pcx-single-image-col pcx-open-anim-<?php echo esc_attr( $settings['open_animation'] ); ?>">
					<?php echo wp_kses( self::render_main_image( $post_id ), svpcx_allowed_html() ); ?>
				</div>
				<div class="pcx-single-info-col">
					<?php if ( $brand_name || $category ) : ?>
						<div class="pcx-single-badges">
							<?php if ( $category ) : ?><span class="pcx-badge pcx-badge-lg"><?php echo esc_html( $category ); ?></span><?php endif; ?>
							<?php if ( $brand_name ) : ?><span class="pcx-badge pcx-badge-lg pcx-badge-outline"><?php echo esc_html( $brand_name ); ?></span><?php endif; ?>
						</div>
					<?php endif; ?>
					<h1 class="pcx-single-title"><?php echo esc_html( get_the_title( $post_id ) ); ?></h1>
					<?php if ( $subtitle ) : ?><p class="pcx-single-subtitle"><?php echo esc_html( $subtitle ); ?></p><?php endif; ?>
					<?php $release_date = self::format_release_date( $post_id ); ?>
					<?php if ( $release_date ) : ?>
						<p class="pcx-single-release"><?php echo wp_kses( self::icon( 'calendar' ), svpcx_allowed_html() ); ?><?php esc_html_e( 'Released:', 'svetix-product-compare-hub' ); ?> <strong><?php echo esc_html( $release_date ); ?></strong></p>
					<?php endif; ?>
					<?php $price = self::get_price( $post_id ); ?>
					<?php if ( $price ) : ?><p class="pcx-single-price"><?php echo esc_html( $price ); ?></p><?php endif; ?>

					<?php foreach ( $variant_pickers as $picker ) : ?>
						<div class="pcx-variant-picker">
							<span class="pcx-variant-label"><?php echo esc_html( SVPCX_Schema::label( $picker['attr']['label'] ) ); ?></span>
							<div class="pcx-pills">
								<?php foreach ( $picker['values'] as $i => $val ) : ?>
									<button type="button" class="pcx-pill<?php echo 0 === $i ? ' is-active' : ''; ?>"><?php echo esc_html( SVPCX_Schema::format_value( array_merge( $picker['attr'], array( 'type' => 'number' ) ), $val ) ); ?></button>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>

					<div class="pcx-single-actions">
						<button type="button" class="pcx-btn pcx-btn-primary pcx-btn-lg" data-pcx-add-compare="<?php echo (int) $post_id; ?>">
							<?php echo wp_kses( self::icon( 'compare' ), svpcx_allowed_html() ); ?> <?php esc_html_e( 'Add to comparison', 'svetix-product-compare-hub' ); ?>
						</button>
						<a class="pcx-btn pcx-btn-ghost pcx-btn-lg" href="<?php echo esc_url( self::catalog_url() ); ?>"><?php esc_html_e( 'Back to catalog', 'svetix-product-compare-hub' ); ?></a>
					</div>

					<?php if ( $excerpt ) : ?><p class="pcx-single-excerpt"><?php echo esc_html( $excerpt ); ?></p><?php endif; ?>
				</div>
			</div>

			<?php if ( trim( wp_strip_all_tags( $content ) ) ) : ?>
				<div class="pcx-single-description"><?php echo wp_kses_post( $content ); ?></div>
			<?php endif; ?>

			<div class="pcx-single-specs">
				<h2 class="pcx-section-heading"><?php esc_html_e( 'Full specifications', 'svetix-product-compare-hub' ); ?></h2>
				<?php echo wp_kses( self::render_spec_sections( $post_id ), svpcx_allowed_html() ); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * URL of the catalog: the page chosen in settings, else the post type archive.
	 */
	public static function catalog_url() {
		$settings = SVPCX_Admin::get_settings();
		if ( ! empty( $settings['catalog_page_id'] ) && get_post( (int) $settings['catalog_page_id'] ) ) {
			return get_permalink( (int) $settings['catalog_page_id'] );
		}
		return get_post_type_archive_link( SVPCX_POST_TYPE );
	}

	/* ------------------------------------------------------------------ */
	/* Comparison table                                                     */
	/* ------------------------------------------------------------------ */

	public static function compare_table( $post_ids ) {
		$post_ids = array_filter( array_map( 'intval', (array) $post_ids ) );
		if ( empty( $post_ids ) ) {
			return '<p class="pcx-empty">' . esc_html__( 'Select at least two products from the catalog to compare them.', 'svetix-product-compare-hub' ) . '</p>';
		}
		$settings    = SVPCX_Admin::get_settings();
		$show_images = ! empty( $settings['compare_show_images'] );
		$all_attrs   = array();
		$has_price   = false;
		$has_date    = false;
		foreach ( $post_ids as $pid ) {
			$all_attrs[ $pid ] = self::get_attrs( $pid );
			if ( self::get_price( $pid ) ) {
				$has_price = true;
			}
			if ( self::get_release_date( $pid ) ) {
				$has_date = true;
			}
		}
		$cols = count( $post_ids ) + 1;

		ob_start();
		?>
		<div class="pcx-compare-wrap">
			<table class="pcx-compare-table" style="--pcx-compare-count: <?php echo (int) count( $post_ids ); ?>;">
				<colgroup>
					<col class="pcx-compare-col-label">
					<?php foreach ( $post_ids as $pid ) : ?><col class="pcx-compare-col-phone"><?php endforeach; ?>
				</colgroup>
				<thead>
					<tr>
						<th class="pcx-compare-row-label"><?php esc_html_e( 'Product', 'svetix-product-compare-hub' ); ?></th>
						<?php foreach ( $post_ids as $pid ) : $thumb_url = self::get_thumb_url( $pid, 'medium' ); ?>
							<th>
								<button type="button" class="pcx-compare-remove notranslate" translate="no" data-remove="<?php echo (int) $pid; ?>" aria-label="<?php esc_attr_e( 'Remove from comparison', 'svetix-product-compare-hub' ); ?>">&times;</button>
								<a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" class="pcx-compare-head">
									<?php if ( $show_images && $thumb_url ) : ?><img src="<?php echo esc_url( $thumb_url, array( 'http', 'https', 'data' ) ); ?>" alt=""><?php endif; ?>
									<span><?php echo esc_html( get_the_title( $pid ) ); ?></span>
								</a>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<tr class="pcx-compare-group-row"><td colspan="<?php echo (int) $cols; ?>"><?php esc_html_e( 'Overview', 'svetix-product-compare-hub' ); ?></td></tr>
					<tr>
						<td class="pcx-compare-row-label"><?php esc_html_e( 'Brand', 'svetix-product-compare-hub' ); ?></td>
						<?php foreach ( $post_ids as $pid ) : $b = self::get_brand_name( $pid ); ?><td><?php echo $b ? esc_html( $b ) : '—'; ?></td><?php endforeach; ?>
					</tr>
					<tr>
						<td class="pcx-compare-row-label"><?php esc_html_e( 'Category', 'svetix-product-compare-hub' ); ?></td>
						<?php foreach ( $post_ids as $pid ) : $c = self::get_category_name( $pid ); ?><td><?php echo $c ? esc_html( $c ) : '—'; ?></td><?php endforeach; ?>
					</tr>
					<?php if ( $has_date ) : ?>
					<tr>
						<td class="pcx-compare-row-label"><?php esc_html_e( 'Release date', 'svetix-product-compare-hub' ); ?></td>
						<?php foreach ( $post_ids as $pid ) : $d = self::format_release_date( $pid ); ?><td><?php echo $d ? esc_html( $d ) : '—'; ?></td><?php endforeach; ?>
					</tr>
					<?php endif; ?>
					<?php if ( $has_price ) : ?>
					<tr>
						<td class="pcx-compare-row-label"><?php esc_html_e( 'Price', 'svetix-product-compare-hub' ); ?></td>
						<?php foreach ( $post_ids as $pid ) : $p = self::get_price( $pid ); ?><td><?php echo $p ? esc_html( $p ) : '—'; ?></td><?php endforeach; ?>
					</tr>
					<?php endif; ?>

					<?php foreach ( SVPCX_Schema::instance()->get_groups() as $group ) :
						$group_rows = '';
						foreach ( $group['attributes'] as $attr ) {
							$key    = $attr['key'];
							$values = array();
							$any    = false;
							foreach ( $post_ids as $pid ) {
								$v = isset( $all_attrs[ $pid ][ $key ] ) ? SVPCX_Schema::format_value( $attr, $all_attrs[ $pid ][ $key ] ) : '';
								if ( '' !== $v ) {
									$any = true;
								}
								$values[ $pid ] = $v;
							}
							if ( ! $any ) {
								continue;
							}
							$group_rows .= '<tr><td class="pcx-compare-row-label">' . esc_html( SVPCX_Schema::label( $attr['label'] ) ) . '</td>';
							foreach ( $post_ids as $pid ) {
								$group_rows .= '<td>' . ( '' !== $values[ $pid ] ? esc_html( $values[ $pid ] ) : '—' ) . '</td>';
							}
							$group_rows .= '</tr>';
						}
						if ( '' === $group_rows ) {
							continue;
						}
						?>
						<tr class="pcx-compare-group-row"><td colspan="<?php echo (int) $cols; ?>"><?php echo esc_html( SVPCX_Schema::label( $group['title'] ) ); ?></td></tr>
						<?php echo wp_kses( $group_rows, svpcx_allowed_html() ); ?>
					<?php endforeach; ?>

				</tbody>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}
}
