<?php
/**
 * Saving is always allowed in this edition.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_License {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_notices', array( $this, 'maybe_notice' ) );
	}

	/**
	 * True when the Freemius SDK is loaded for this plugin.
	 *
	 * @return bool
	 */
	public static function has_freemius() {
		return function_exists( 'svpcx_fs' );
	}

	/**
	 * Saving is always allowed in this edition.
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return true;
	}

	/**
	 * The directory edition never asks for a license before saving.
	 */
	public static function needs_activation() {
		return false;
	}

	public static function activation_url() {
		if ( self::has_freemius() && is_object( svpcx_fs() ) ) {
			return svpcx_fs()->get_activation_url();
		}
		return admin_url( 'plugins.php' );
	}

	public static function pricing_url() {
		if ( self::has_freemius() && is_object( svpcx_fs() ) ) {
			return svpcx_fs()->get_upgrade_url();
		}
		return 'https://svetix.ch/spacetool/';
	}

	public function maybe_notice() {
		return;
	}
}
