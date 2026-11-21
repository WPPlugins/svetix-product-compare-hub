<?php
/**
 * Lite edition: products and side-by-side comparison are unlimited and
 * nothing is gated. The class is kept so the Pro edition (a separate plugin)
 * and third-party code can read the same limits API; here every value is
 * "unlimited" and is_pro() is always false.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Limits {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Current limits. 0 = unlimited.
	 *
	 * @return array max_products, max_compare
	 */
	public static function get() {
		$defaults = array(
			'max_products' => 0,
			'max_compare'  => 0,
		);
		/**
		 * Filter the product and comparison limits.
		 *
		 * @param array $limits Limits.
		 */
		$limits = apply_filters( 'svpcx_limits', $defaults );
		return wp_parse_args( is_array( $limits ) ? $limits : array(), $defaults );
	}

	/**
	 * The Lite edition never reports itself as Pro.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return false;
	}

	public static function max_products() {
		return (int) self::get()['max_products'];
	}

	public static function max_compare() {
		return (int) self::get()['max_compare'];
	}

	/**
	 * Upgrade link (Freemius pricing page when available).
	 */
	public static function upgrade_url() {
		if ( function_exists( 'svpcx_fs' ) && is_object( svpcx_fs() ) ) {
			return svpcx_fs()->get_upgrade_url();
		}
		return 'https://svetix.ch/spacetool/';
	}
}
