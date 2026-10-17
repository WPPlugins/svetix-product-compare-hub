<?php
/**
 * Fallback archive template (full catalog). Used only when the active theme
 * has no archive-svpcx_product.php of its own.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$svpcx_shortcode = '[svpcx_catalog';
if ( is_tax( SVPCX_TAXONOMY_BRAND ) ) {
	$svpcx_shortcode .= ' brand="' . esc_attr( get_queried_object()->slug ) . '"';
} elseif ( is_tax( SVPCX_TAXONOMY_CATEGORY ) ) {
	$svpcx_shortcode .= ' category="' . esc_attr( get_queried_object()->slug ) . '"';
}
$svpcx_shortcode .= ']';

SVPCX_Template_Loader::open_page();
?>
<main id="pcx-main" class="pcx-theme-wrap">
	<?php echo wp_kses( do_shortcode( $svpcx_shortcode ), svpcx_allowed_html() ); ?>
</main>
<?php
SVPCX_Template_Loader::close_page();
