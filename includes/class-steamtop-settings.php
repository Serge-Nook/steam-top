<?php
/**
 * Plugin settings storage and sanitization.
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages Steam Top plugin options.
 */
class SteamTop_Settings {

	/**
	 * WordPress option key.
	 */
	const OPTION_KEY = 'steamtop_settings';

	/**
	 * Allowed Steam store regions.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_regions() {
		return array(
			'RU' => __( 'Russia (RUB)', 'steam-top' ),
			'KZ' => __( 'Kazakhstan (KZT)', 'steam-top' ),
		);
	}

	/**
	 * Allowed Top-100 chart types.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_charts() {
		return array(
			'concurrent'  => __( 'Most Played Now (Live Top 100)', 'steam-top' ),
			'most_played' => __( 'Weekly Top 100 Most Played', 'steam-top' ),
		);
	}

	/**
	 * Default option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'default_region'      => 'RU',
			'default_chart'       => 'concurrent',
			'top_cache_minutes'   => 30,
			'disc_cache_minutes'  => 60,
			'items_per_page'      => 24,
			'default_color_theme' => 'auto',
		);
	}

	/**
	 * Returns merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Returns a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Normalizes a region code to RU or KZ.
	 *
	 * @param string $region Raw region code.
	 * @return string
	 */
	public static function sanitize_region( $region ) {
		$region = strtoupper( trim( (string) $region ) );
		return in_array( $region, array( 'RU', 'KZ' ), true ) ? $region : 'RU';
	}

	/**
	 * Normalizes a chart identifier.
	 *
	 * @param string $chart Raw chart key.
	 * @return string
	 */
	public static function sanitize_chart( $chart ) {
		$chart = strtolower( trim( (string) $chart ) );
		return in_array( $chart, array( 'concurrent', 'most_played' ), true ) ? $chart : 'concurrent';
	}

	/**
	 * Sanitizes settings before saving.
	 *
	 * @param mixed $raw Raw option input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw ) {
		$defaults = self::defaults();
		if ( ! is_array( $raw ) ) {
			return $defaults;
		}

		$theme = isset( $raw['default_color_theme'] ) ? sanitize_key( $raw['default_color_theme'] ) : 'auto';
		if ( ! in_array( $theme, array( 'auto', 'dark', 'light' ), true ) ) {
			$theme = 'auto';
		}

		return array(
			'default_region'      => self::sanitize_region( isset( $raw['default_region'] ) ? $raw['default_region'] : $defaults['default_region'] ),
			'default_chart'       => self::sanitize_chart( isset( $raw['default_chart'] ) ? $raw['default_chart'] : $defaults['default_chart'] ),
			'top_cache_minutes'   => max( 5, min( 1440, absint( isset( $raw['top_cache_minutes'] ) ? $raw['top_cache_minutes'] : $defaults['top_cache_minutes'] ) ) ),
			'disc_cache_minutes'  => max( 5, min( 1440, absint( isset( $raw['disc_cache_minutes'] ) ? $raw['disc_cache_minutes'] : $defaults['disc_cache_minutes'] ) ) ),
			'items_per_page'      => max( 8, min( 100, absint( isset( $raw['items_per_page'] ) ? $raw['items_per_page'] : $defaults['items_per_page'] ) ) ),
			'default_color_theme' => $theme,
		);
	}
}
