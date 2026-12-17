<?php
/**
 * Fallback single product template. Used only when the active theme has no
 * single-svpcx_product.php of its own.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

SVPCX_Template_Loader::open_page();
?>
<main id="pcx-main" class="pcx-theme-wrap">
	<?php
	while ( have_posts() ) :
		the_post();
		echo wp_kses( SVPCX_Render::single_product( get_the_ID() ), svpcx_allowed_html() );
	endwhile;
	?>
</main>
<?php
SVPCX_Template_Loader::close_page();
