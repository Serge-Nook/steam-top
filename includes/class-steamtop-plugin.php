<?php
/**
 * Main plugin orchestrator.
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps all plugin subsystems.
 */
class SteamTop_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SteamTop_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the singleton instance.
	 *
	 * @return SteamTop_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wires WordPress hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( 'SteamTop_REST', 'register_routes' ) );

		SteamTop_Shortcode::init();

		if ( is_admin() ) {
			SteamTop_Admin::init();
		}
	}

	/**
	 * Loads plugin translation files.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'steam-top',
			false,
			dirname( plugin_basename( STEAMTOP_FILE ) ) . '/languages'
		);
	}
}
