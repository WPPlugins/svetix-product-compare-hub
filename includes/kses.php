<?php
/**
 * Allowed HTML for front-end markup this plugin prints.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tags and attributes used by the catalog, product page and comparison.
 *
 * @return array
 */
function svpcx_allowed_html() {
	$tags  = wp_kses_allowed_html( 'post' );
	$extra = array( 'button', 'input', 'select', 'option', 'optgroup', 'label', 'aside', 'nav', 'svg', 'path', 'rect', 'circle', 'article' );
	$attrs = array(
		'class'                     => true,
		'id'                        => true,
		'style'                     => true,
		'hidden'                    => true,
		'title'                     => true,
		'role'                      => true,
		'translate'                 => true,
		'type'                      => true,
		'name'                      => true,
		'value'                     => true,
		'placeholder'               => true,
		'checked'                   => true,
		'disabled'                  => true,
		'selected'                  => true,
		'for'                       => true,
		'href'                      => true,
		'src'                       => true,
		'alt'                       => true,
		'width'                     => true,
		'height'                    => true,
		'srcset'                    => true,
		'sizes'                     => true,
		'loading'                   => true,
		'decoding'                  => true,
		'hreflang'                  => true,
		'lang'                      => true,
		'rel'                       => true,
		'target'                    => true,
		'colspan'                   => true,
		'rowspan'                   => true,
		'scope'                     => true,
		'viewbox'                   => true,
		'fill'                      => true,
		'stroke'                    => true,
		'stroke-width'              => true,
		'stroke-linecap'            => true,
		'stroke-linejoin'           => true,
		'd'                         => true,
		'x'                         => true,
		'y'                       => true,
		'rx'                        => true,
		'cx'                        => true,
		'cy'                        => true,
		'r'                         => true,
		'aria-label'                => true,
		'aria-live'                 => true,
		'aria-expanded'             => true,
		'aria-controls'             => true,
		'aria-hidden'               => true,
		'aria-checked'              => true,
		'aria-current'              => true,
		'data-pcx-catalog'          => true,
		'data-pcx-models'           => true,
		'data-pcx-grid'             => true,
		'data-pcx-filter'           => true,
		'data-pcx-model-select'     => true,
		'data-pcx-gallery'          => true,
		'data-pcx-thumbs'           => true,
		'data-pcx-color-name'       => true,
		'data-pcx-term'             => true,
		'data-pcx-card'             => true,
		'data-pcx-compare-checkbox' => true,
		'data-pcx-single'           => true,
		'data-pcx-add-compare'      => true,
		'data-pcx-lang-switcher'    => true,
		'data-gallery-json'         => true,
		'data-per-page'             => true,
		'data-preset-brand'         => true,
		'data-preset-category'      => true,
		'data-page'                 => true,
		'data-max-pages'            => true,
		'data-idx'                  => true,
		'data-brand'                => true,
		'data-id'                   => true,
		'data-name'                 => true,
		'data-slug'                 => true,
		'data-lang'                 => true,
		'data-remove'               => true,
		'data-search'               => true,
	);

	foreach ( $extra as $tag ) {
		if ( ! isset( $tags[ $tag ] ) ) {
			$tags[ $tag ] = array();
		}
	}
	foreach ( $tags as $tag => $existing ) {
		$tags[ $tag ] = array_merge( $existing, $attrs );
	}
	return $tags;
}
