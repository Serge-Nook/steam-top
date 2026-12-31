<?php
/**
 * REST API endpoints for Steam Top & Discounts.
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers public read-only REST endpoints under /wp-json/steam-top/v1/.
 */
class SteamTop_REST {

	/**
	 * REST API namespace.
	 */
	const REST_NAMESPACE = 'steam-top/v1';

	/**
	 * Registers routes on rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/top',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_top' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'chart'  => array(
						'type'              => 'string',
						'default'           => 'concurrent',
						'sanitize_callback' => array( 'SteamTop_Settings', 'sanitize_chart' ),
					),
					'region' => array(
						'type'              => 'string',
						'default'           => 'RU',
						'sanitize_callback' => array( 'SteamTop_Settings', 'sanitize_region' ),
					),
					'limit'  => array(
						'type'              => 'integer',
						'default'           => 100,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/discounts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_discounts' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'region' => array(
						'type'              => 'string',
						'default'           => 'RU',
						'sanitize_callback' => array( 'SteamTop_Settings', 'sanitize_region' ),
					),
					'limit'  => array(
						'type'              => 'integer',
						'default'           => 100,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Handles GET /wp-json/steam-top/v1/top.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_top( WP_REST_Request $request ) {
		$chart  = $request->get_param( 'chart' );
		$region = $request->get_param( 'region' );
		$limit  = $request->get_param( 'limit' );

		$data = SteamTop_API::get_top_games( $chart, $region, $limit );
		if ( is_wp_error( $data ) ) {
			return new WP_Error(
				$data->get_error_code(),
				$data->get_error_message(),
				array( 'status' => 502 )
			);
		}

		return rest_ensure_response( $data );
	}

	/**
	 * Handles GET /wp-json/steam-top/v1/discounts.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_discounts( WP_REST_Request $request ) {
		$region = $request->get_param( 'region' );
		$limit  = $request->get_param( 'limit' );

		$data = SteamTop_API::get_discounts( $region, $limit );
		if ( is_wp_error( $data ) ) {
			return new WP_Error(
				$data->get_error_code(),
				$data->get_error_message(),
				array( 'status' => 502 )
			);
		}

		return rest_ensure_response( $data );
	}
}
