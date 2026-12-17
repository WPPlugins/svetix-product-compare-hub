<?php
/**
 * Freemius SDK bootstrap (regular package only). The product ID and public
 * key come from the Freemius dashboard; the SDK lives in vendor/freemius.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'svpcx_fs' ) ) {
	function svpcx_fs() {
		global $svpcx_fs;

		if ( ! isset( $svpcx_fs ) ) {
			require_once dirname( __FILE__ ) . '/../vendor/freemius/start.php';

			$svpcx_fs = fs_dynamic_init(
				array(
					'id'                  => '40391',
					'slug'                => 'svetix-product-compare-hub',
					'premium_slug'        => 'product-compare-hub',
					'type'                => 'plugin',
					'public_key'          => 'pk_1d4a4bcfc8ceb6f6a5546664ae2d9',
					'is_premium'          => false,
					'is_premium_only'     => false,
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'menu'                => array(
						'slug'    => 'edit.php?post_type=svpcx_product',
						'support' => false,
						'contact' => false,
					),
				)
			);
		}

		return $svpcx_fs;
	}

	svpcx_fs();
	do_action( 'svpcx_fs_loaded' );

	// Cleanup when the plugin is deleted (Freemius replaces uninstall.php).
	function svpcx_fs_uninstall_cleanup() {
		require_once dirname( __FILE__ ) . '/uninstall-cleanup.php';
		svpcx_uninstall_cleanup();
	}
	svpcx_fs()->add_action( 'after_uninstall', 'svpcx_fs_uninstall_cleanup' );
}
