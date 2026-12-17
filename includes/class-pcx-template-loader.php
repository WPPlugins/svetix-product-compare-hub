<?php
/**
 * Loads the plugin's archive / single templates unless the active theme
 * provides its own (respects the WordPress template hierarchy).
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Template_Loader {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'template_include', array( $this, 'template_include' ) );
	}

	/**
	 * Opens the page: the theme header for classic themes, a minimal block
	 * canvas (wp_head, body, header template part) for block themes, which
	 * have no header.php to call.
	 */
	public static function open_page() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<?php wp_head(); ?>
			</head>
			<body <?php body_class(); ?>>
			<?php wp_body_open(); ?>
			<div class="wp-site-blocks">
			<?php block_template_part( 'header' ); ?>
			<?php
			return;
		}
		get_header();
	}

	public static function close_page() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			block_template_part( 'footer' );
			echo '</div>';
			wp_footer();
			echo '</body></html>';
			return;
		}
		get_footer();
	}

	public function template_include( $template ) {
		if ( is_singular( SVPCX_POST_TYPE ) ) {
			if ( ! locate_template( array( 'single-' . SVPCX_POST_TYPE . '.php' ) ) ) {
				return SVPCX_PLUGIN_DIR . 'templates/single-svpcx_product.php';
			}
		}
		if ( is_post_type_archive( SVPCX_POST_TYPE ) || is_tax( SVPCX_TAXONOMY_BRAND ) || is_tax( SVPCX_TAXONOMY_CATEGORY ) ) {
			if ( ! locate_template( array( 'archive-' . SVPCX_POST_TYPE . '.php' ) ) ) {
				return SVPCX_PLUGIN_DIR . 'templates/archive-svpcx_product.php';
			}
		}
		return $template;
	}
}
