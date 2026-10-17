<?php
/**
 * Capabilities. Products have their own capability set (edit_svpcx_products…)
 * and the plugin screens (attributes, glossary, order, settings) require
 * 'svpcx_manage'. Administrators get everything automatically; the demo build
 * gives the same capabilities to a restricted demo user.
 *
 * @package Product_Compare_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVPCX_Capabilities {

	const CAP = 'svpcx_manage';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'user_has_cap', array( $this, 'admins_have_all' ), 10, 4 );
	}

	/**
	 * Every capability of the plugin.
	 *
	 * @return string[]
	 */
	public static function all_caps() {
		return array(
			self::CAP,
			'edit_svpcx_product',
			'read_svpcx_product',
			'delete_svpcx_product',
			'edit_svpcx_products',
			'edit_others_svpcx_products',
			'publish_svpcx_products',
			'read_private_svpcx_products',
			'delete_svpcx_products',
			'delete_private_svpcx_products',
			'delete_published_svpcx_products',
			'delete_others_svpcx_products',
			'edit_private_svpcx_products',
			'edit_published_svpcx_products',
		);
	}

	/**
	 * Users who can manage options (administrators) always have every plugin
	 * capability, without touching the roles table.
	 */
	public function admins_have_all( $allcaps, $caps, $args, $user ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::all_caps() as $cap ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/**
	 * Stores the capabilities in the administrator role too (activation/upgrade).
	 */
	public static function grant_to_admins() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( self::all_caps() as $cap ) {
			$role->add_cap( $cap );
		}
	}

	/**
	 * True when the current user may manage the plugin.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP );
	}
}
