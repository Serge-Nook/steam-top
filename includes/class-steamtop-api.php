<?php
/**
 * Steam Web API client with transient caching and stale fallback.
 *
 * Uses official public Steam Web API endpoints (no API key required):
 * - ISteamChartsService/GetGamesByConcurrentPlayers/v1/
 * - ISteamChartsService/GetMostPlayedGames/v1/
 * - IStoreBrowseService/GetItems/v1/
 * - IStoreQueryService/Query/v1/
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches and normalizes Steam Top-100 and regional discount data.
 */
class SteamTop_API {

	/**
	 * Steam Web API base URL.
	 */
	const API_BASE = 'https://api.steampowered.com/';

	/**
	 * Steam CDN base URL for store item assets.
	 */
	const ASSET_CDN = 'https://shared.fastly.steamstatic.com/store_item_assets/';

	/**
	 * Steam language ID for Russian in IStoreBrowseService.
	 */
	const LANG_ID_RUSSIAN = 8;

	/**
	 * Transient key prefix.
	 */
	const CACHE_PREFIX = 'steamtop_v1_';

	/**
	 * Stale fallback cache lifetime in seconds (24 hours).
	 */
	const STALE_TTL = 86400;

	/**
	 * Maps WordPress locale to Steam API language parameter.
	 *
	 * @param string $locale Optional locale override.
	 * @return string
	 */
	public static function resolve_steam_language( $locale = '' ) {
		if ( '' === $locale ) {
			$locale = determine_locale();
		}
		$locale = strtolower( (string) $locale );
		if ( 0 === strpos( $locale, 'ru' ) ) {
			return 'russian';
		}
		if ( 0 === strpos( $locale, 'zh' ) ) {
			return 'schinese';
		}
		return 'english';
	}

	/**
	 * Returns Top-100 Steam games enriched with store metadata.
	 *
	 * @param string $chart  Chart type: 'concurrent' or 'most_played'.
	 * @param string $region Region code: 'RU' or 'KZ'.
	 * @param int    $limit  Maximum number of games (1..100).
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_top_games( $chart = 'concurrent', $region = 'RU', $limit = 100 ) {
		$chart  = SteamTop_Settings::sanitize_chart( $chart );
		$region = SteamTop_Settings::sanitize_region( $region );
		$limit  = max( 1, min( 100, absint( $limit ) ) );
		$lang   = self::resolve_steam_language();

		$cache_key = self::CACHE_PREFIX . 'top_' . $chart . '_' . strtolower( $region ) . '_' . $lang;
		$stale_key = $cache_key . '_stale';

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['games'] ) ) {
			return self::slice_payload( $cached, $limit );
		}

		$fresh = self::fetch_top_games_live( $chart, $region, $lang );
		if ( is_wp_error( $fresh ) ) {
			$stale = get_transient( $stale_key );
			if ( is_array( $stale ) && isset( $stale['games'] ) ) {
				$stale['stale'] = true;
				return self::slice_payload( $stale, $limit );
			}
			return $fresh;
		}

		$ttl = max( 5, absint( SteamTop_Settings::get( 'top_cache_minutes' ) ) ) * MINUTE_IN_SECONDS;
		set_transient( $cache_key, $fresh, $ttl );
		set_transient( $stale_key, $fresh, self::STALE_TTL );

		return self::slice_payload( $fresh, $limit );
	}

	/**
	 * Returns currently discounted games in Russia or Kazakhstan.
	 *
	 * @param string $region Region code: 'RU' or 'KZ'.
	 * @param int    $limit  Maximum number of games (1..100).
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_discounts( $region = 'RU', $limit = 100 ) {
		$region = SteamTop_Settings::sanitize_region( $region );
		$limit  = max( 1, min( 100, absint( $limit ) ) );
		$lang   = self::resolve_steam_language();

		$cache_key = self::CACHE_PREFIX . 'disc_' . strtolower( $region ) . '_' . $lang;
		$stale_key = $cache_key . '_stale';

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['games'] ) ) {
			return self::slice_payload( $cached, $limit );
		}

		$fresh = self::fetch_discounts_live( $region, $lang );
		if ( is_wp_error( $fresh ) ) {
			$stale = get_transient( $stale_key );
			if ( is_array( $stale ) && isset( $stale['games'] ) ) {
				$stale['stale'] = true;
				return self::slice_payload( $stale, $limit );
			}
			return $fresh;
		}

		$ttl = max( 5, absint( SteamTop_Settings::get( 'disc_cache_minutes' ) ) ) * MINUTE_IN_SECONDS;
		set_transient( $cache_key, $fresh, $ttl );
		set_transient( $stale_key, $fresh, self::STALE_TTL );

		return self::slice_payload( $fresh, $limit );
	}

	/**
	 * Clears all plugin transients (both object-cached and database-stored).
	 *
	 * @return int Number of deleted transient entries.
	 */
	public static function clear_cache() {
		$deleted = 0;
		$charts  = array_keys( SteamTop_Settings::allowed_charts() );
		$regions = array( 'ru', 'kz' );
		$langs   = array( 'russian', 'english', 'schinese' );

		foreach ( $regions as $region ) {
			foreach ( $langs as $lang ) {
				foreach ( $charts as $chart ) {
					$key = self::CACHE_PREFIX . 'top_' . $chart . '_' . $region . '_' . $lang;
					if ( delete_transient( $key ) ) {
						++$deleted;
					}
					if ( delete_transient( $key . '_stale' ) ) {
						++$deleted;
					}
				}

				$disc_key = self::CACHE_PREFIX . 'disc_' . $region . '_' . $lang;
				if ( delete_transient( $disc_key ) ) {
					++$deleted;
				}
				if ( delete_transient( $disc_key . '_stale' ) ) {
					++$deleted;
				}
			}
		}

		global $wpdb;

		if ( isset( $wpdb ) ) {
			$like_transient = $wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%';
			$like_timeout   = $wpdb->esc_like( '_transient_timeout_' . self::CACHE_PREFIX ) . '%';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback cleanup for any remaining DB transients.
			$deleted += (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$like_transient,
					$like_timeout
				)
			);
		}

		return $deleted;
	}

	/**
	 * Slices a cached payload's games array to the requested limit.
	 *
	 * @param array<string, mixed> $payload Cached payload.
	 * @param int                  $limit   Limit count.
	 * @return array<string, mixed>
	 */
	private static function slice_payload( $payload, $limit ) {
		if ( isset( $payload['games'] ) && is_array( $payload['games'] ) && count( $payload['games'] ) > $limit ) {
			$payload['games'] = array_slice( $payload['games'], 0, $limit );
		}
		return $payload;
	}

	/**
	 * Fetches Top-100 chart and enriches it with store item details.
	 *
	 * @param string $chart  Chart type.
	 * @param string $region Region code.
	 * @param string $lang   Steam language.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function fetch_top_games_live( $chart, $region, $lang ) {
		$endpoint = ( 'most_played' === $chart )
			? self::API_BASE . 'ISteamChartsService/GetMostPlayedGames/v1/'
			: self::API_BASE . 'ISteamChartsService/GetGamesByConcurrentPlayers/v1/';

		$chart_data = self::request_json( $endpoint );
		if ( is_wp_error( $chart_data ) ) {
			return $chart_data;
		}

		$ranks = isset( $chart_data['response']['ranks'] ) && is_array( $chart_data['response']['ranks'] )
			? $chart_data['response']['ranks']
			: array();

		if ( empty( $ranks ) ) {
			return new WP_Error( 'steamtop_empty_chart', __( 'Steam Charts returned an empty list.', 'steam-top' ) );
		}

		$ranks  = array_slice( $ranks, 0, 100 );
		$appids = array();
		foreach ( $ranks as $row ) {
			if ( ! empty( $row['appid'] ) ) {
				$appids[] = (int) $row['appid'];
			}
		}

		$store_map = self::fetch_store_items_map( $appids, $region, $lang );
		if ( is_wp_error( $store_map ) ) {
			return $store_map;
		}

		// Fallback for region-restricted or incomplete titles in Top-100 so cards keep Deck/gamepad/language metadata.
		$missing = array();
		foreach ( $appids as $appid ) {
			$item = isset( $store_map[ $appid ] ) ? $store_map[ $appid ] : null;
			if (
				! is_array( $item ) ||
				empty( $item['name'] ) ||
				empty( $item['visible'] ) ||
				! empty( $item['unvailable_for_country_restriction'] ) ||
				( isset( $item['success'] ) && 1 !== (int) $item['success'] ) ||
				! isset( $item['platforms'] )
			) {
				$missing[] = $appid;
			}
		}
		if ( ! empty( $missing ) ) {
			$fallback_region = ( 'RU' === $region ) ? 'KZ' : 'US';
			$fallback_map    = self::fetch_store_items_map( $missing, $fallback_region, $lang );
			if ( ! is_wp_error( $fallback_map ) ) {
				foreach ( $fallback_map as $appid => $item ) {
					if ( ! empty( $item['name'] ) && isset( $item['platforms'] ) ) {
						$item['steamtop_region_unavailable'] = true;
						$store_map[ $appid ]                 = $item;
					}
				}
			}
		}

		$games = array();
		foreach ( $ranks as $row ) {
			$appid = isset( $row['appid'] ) ? (int) $row['appid'] : 0;
			if ( $appid <= 0 ) {
				continue;
			}

			$item    = isset( $store_map[ $appid ] ) ? $store_map[ $appid ] : array( 'appid' => $appid );
			$games[] = self::normalize_item(
				$item,
				$region,
				array(
					'rank'               => isset( $row['rank'] ) ? (int) $row['rank'] : 0,
					'concurrent_in_game' => isset( $row['concurrent_in_game'] ) ? (int) $row['concurrent_in_game'] : 0,
					'peak_in_game'       => isset( $row['peak_in_game'] ) ? (int) $row['peak_in_game'] : 0,
					'last_week_rank'     => isset( $row['last_week_rank'] ) ? (int) $row['last_week_rank'] : 0,
				)
			);
		}

		$updated_ts = time();
		if ( isset( $chart_data['response']['last_update'] ) ) {
			$updated_ts = (int) $chart_data['response']['last_update'];
		} elseif ( isset( $chart_data['response']['rollup_date'] ) ) {
			$updated_ts = (int) $chart_data['response']['rollup_date'];
		}

		return array(
			'type'       => 'top',
			'chart'      => $chart,
			'region'     => $region,
			'updated_at' => $updated_ts,
			'fetched_at' => time(),
			'stale'      => false,
			'total'      => count( $games ),
			'games'      => $games,
		);
	}

	/**
	 * Fetches current discounted games in the given Steam region.
	 *
	 * @param string $region Region code ('RU' or 'KZ').
	 * @param string $lang   Steam language.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function fetch_discounts_live( $region, $lang ) {
		$payload = array(
			'query'        => array(
				'start'   => 0,
				'count'   => 100,
				'sort'    => 11, // Top sellers / popular discounted games.
				'filters' => array(
					'price_filters' => array(
						'min_discount_percent' => 1,
					),
					'type_filters'  => array(
						'include_games' => true,
					),
				),
			),
			'context'      => array(
				'language'     => $lang,
				'country_code' => $region,
				'steam_realm'  => 1,
			),
			'data_request' => self::store_data_request(),
		);

		$url  = self::API_BASE . 'IStoreQueryService/Query/v1/?input_json=' . rawurlencode( wp_json_encode( $payload ) );
		$data = self::request_json( $url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$items = isset( $data['response']['store_items'] ) && is_array( $data['response']['store_items'] )
			? $data['response']['store_items']
			: array();

		$games = array();
		$pos   = 0;
		foreach ( $items as $item ) {
			$bpo          = isset( $item['best_purchase_option'] ) && is_array( $item['best_purchase_option'] )
				? $item['best_purchase_option']
				: array();
			$discount_pct = isset( $bpo['discount_pct'] ) ? (int) $bpo['discount_pct'] : 0;
			if ( $discount_pct <= 0 ) {
				continue;
			}
			++$pos;
			$games[] = self::normalize_item(
				$item,
				$region,
				array(
					'rank' => $pos,
				)
			);
		}

		$total_matching = isset( $data['response']['metadata']['total_matching_records'] )
			? (int) $data['response']['metadata']['total_matching_records']
			: count( $games );

		return array(
			'type'           => 'discounts',
			'region'         => $region,
			'updated_at'     => time(),
			'fetched_at'     => time(),
			'stale'          => false,
			'total'          => count( $games ),
			'total_matching' => $total_matching,
			'games'          => $games,
		);
	}

	/**
	 * Fetches store item metadata in batches of 50 via IStoreBrowseService/GetItems/v1.
	 *
	 * @param int[]  $appids List of Steam app IDs.
	 * @param string $region Region code.
	 * @param string $lang   Steam language.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function fetch_store_items_map( $appids, $region, $lang ) {
		$map    = array();
		$chunks = array_chunk( array_values( array_unique( array_map( 'intval', $appids ) ) ), 50 );

		foreach ( $chunks as $chunk ) {
			$ids = array();
			foreach ( $chunk as $appid ) {
				$ids[] = array( 'appid' => $appid );
			}

			$payload = array(
				'ids'          => $ids,
				'context'      => array(
					'language'     => $lang,
					'country_code' => $region,
					'steam_realm'  => 1,
				),
				'data_request' => self::store_data_request(),
			);

			$url  = self::API_BASE . 'IStoreBrowseService/GetItems/v1/?input_json=' . rawurlencode( wp_json_encode( $payload ) );
			$data = self::request_json( $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$items = isset( $data['response']['store_items'] ) && is_array( $data['response']['store_items'] )
				? $data['response']['store_items']
				: array();

			foreach ( $items as $item ) {
				$id = isset( $item['appid'] ) ? (int) $item['appid'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 );
				if ( $id > 0 ) {
					$map[ $id ] = $item;
				}
			}
		}

		return $map;
	}

	/**
	 * Common data_request structure for Steam store browse/query APIs.
	 *
	 * @return array<string, bool>
	 */
	private static function store_data_request() {
		return array(
			'include_assets'              => true,
			'include_release'             => true,
			'include_platforms'           => true,
			'include_basic_info'          => true,
			'include_reviews'             => true,
			'include_supported_languages' => true,
		);
	}

	/**
	 * Normalizes a raw Steam store_item array into a flat, predictable game record.
	 *
	 * @param array<string, mixed> $item   Raw Steam store item.
	 * @param string               $region Region code.
	 * @param array<string, int>   $chart  Optional chart stats.
	 * @return array<string, mixed>
	 */
	public static function normalize_item( $item, $region, $chart = array() ) {
		$appid = isset( $item['appid'] ) ? (int) $item['appid'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$name  = isset( $item['name'] ) && '' !== $item['name'] ? (string) $item['name'] : sprintf( 'App %d', $appid );

		$is_free      = ! empty( $item['is_free'] );
		$unavailable  = ! empty( $item['steamtop_region_unavailable'] );
		$bpo          = isset( $item['best_purchase_option'] ) && is_array( $item['best_purchase_option'] )
			? $item['best_purchase_option']
			: array();
		$discount_pct = isset( $bpo['discount_pct'] ) ? (int) $bpo['discount_pct'] : 0;

		if ( $unavailable ) {
			$final_cents    = -1;
			$original_cents = -1;
			$fmt_price      = '';
			$fmt_original   = '';
			$discount_pct   = 0;
		} elseif ( $is_free ) {
			$final_cents    = 0;
			$original_cents = 0;
			$fmt_price      = '';
			$fmt_original   = '';
		} elseif ( isset( $bpo['final_price_in_cents'] ) ) {
			$final_cents    = (int) $bpo['final_price_in_cents'];
			$original_cents = isset( $bpo['original_price_in_cents'] ) ? (int) $bpo['original_price_in_cents'] : $final_cents;
			$fmt_price      = isset( $bpo['formatted_final_price'] ) ? (string) $bpo['formatted_final_price'] : '';
			$fmt_original   = isset( $bpo['formatted_original_price'] ) ? (string) $bpo['formatted_original_price'] : '';
		} else {
			$final_cents    = -1;
			$original_cents = -1;
			$fmt_price      = '';
			$fmt_original   = '';
		}

		// Steam Deck compatibility: 3=Verified, 2=Playable, 1=Unsupported, 0=Unknown.
		$deck = isset( $item['platforms']['steam_deck_compat_category'] )
			? (int) $item['platforms']['steam_deck_compat_category']
			: 0;
		if ( $deck < 0 || $deck > 3 ) {
			$deck = 0;
		}

		// Gamepad / controller support from categories.controller_categoryids.
		$ctrl_ids = isset( $item['categories']['controller_categoryids'] ) && is_array( $item['categories']['controller_categoryids'] )
			? array_map( 'intval', $item['categories']['controller_categoryids'] )
			: array();
		if ( in_array( 28, $ctrl_ids, true ) ) {
			$gamepad = 'full';
		} elseif ( ! empty( $ctrl_ids ) ) {
			$gamepad = 'partial';
		} else {
			$gamepad = 'none';
		}

		// Russian language support (elanguage = 8).
		$russian = array(
			'interface' => false,
			'subtitles' => false,
			'audio'     => false,
			'supported' => false,
		);
		if ( isset( $item['supported_languages'] ) && is_array( $item['supported_languages'] ) ) {
			foreach ( $item['supported_languages'] as $lang_row ) {
				if ( isset( $lang_row['elanguage'] ) && self::LANG_ID_RUSSIAN === (int) $lang_row['elanguage'] ) {
					$iface = ! empty( $lang_row['supported'] );
					$subs  = ! empty( $lang_row['subtitles'] );
					$audio = ! empty( $lang_row['full_audio'] );

					$russian = array(
						'interface' => $iface,
						'subtitles' => $subs,
						'audio'     => $audio,
						'supported' => ( $iface || $subs || $audio ),
					);
					break;
				}
			}
		}

		// Release date.
		$release_ts   = isset( $item['release']['steam_release_date'] ) ? (int) $item['release']['steam_release_date'] : 0;
		$release_date = $release_ts > 0 ? gmdate( 'Y-m-d', $release_ts ) : '';

		// Reviews.
		$rev_summary    = isset( $item['reviews']['summary_filtered'] ) && is_array( $item['reviews']['summary_filtered'] )
			? $item['reviews']['summary_filtered']
			: array();
		$review_percent = isset( $rev_summary['percent_positive'] ) ? (int) $rev_summary['percent_positive'] : 0;
		$review_count   = isset( $rev_summary['review_count'] ) ? (int) $rev_summary['review_count'] : 0;
		$review_label   = isset( $rev_summary['review_score_label'] ) ? (string) $rev_summary['review_score_label'] : '';

		return array(
			'appid'                => $appid,
			'rank'                 => isset( $chart['rank'] ) ? (int) $chart['rank'] : 0,
			'concurrent_in_game'   => isset( $chart['concurrent_in_game'] ) ? (int) $chart['concurrent_in_game'] : 0,
			'peak_in_game'         => isset( $chart['peak_in_game'] ) ? (int) $chart['peak_in_game'] : 0,
			'last_week_rank'       => isset( $chart['last_week_rank'] ) ? (int) $chart['last_week_rank'] : 0,
			'name'                 => $name,
			'store_url'            => sprintf( 'https://store.steampowered.com/app/%d/', $appid ),
			'image'                => self::build_image_url( $appid, isset( $item['assets'] ) ? $item['assets'] : array() ),
			'is_free'              => $is_free,
			'region_unavailable'   => $unavailable,
			'discount_pct'         => $discount_pct,
			'final_price_cents'    => $final_cents,
			'original_price_cents' => $original_cents,
			'formatted_price'      => $fmt_price,
			'formatted_original'   => $fmt_original,
			'steam_deck'           => $deck,
			'gamepad'              => $gamepad,
			'russian'              => $russian,
			'release_timestamp'    => $release_ts,
			'release_date'         => $release_date,
			'review_percent'       => $review_percent,
			'review_count'         => $review_count,
			'review_label'         => $review_label,
			'region'               => $region,
		);
	}

	/**
	 * Builds the Steam CDN header image URL for a store item.
	 *
	 * @param int                  $appid  Steam app ID.
	 * @param array<string, mixed> $assets Assets block from Steam API.
	 * @return string
	 */
	private static function build_image_url( $appid, $assets ) {
		if ( is_array( $assets ) && ! empty( $assets['asset_url_format'] ) ) {
			$file = '';
			if ( ! empty( $assets['header'] ) ) {
				$file = (string) $assets['header'];
			} elseif ( ! empty( $assets['main_capsule'] ) ) {
				$file = (string) $assets['main_capsule'];
			} elseif ( ! empty( $assets['small_capsule'] ) ) {
				$file = (string) $assets['small_capsule'];
			}
			if ( '' !== $file ) {
				$path = str_replace( '${FILENAME}', $file, (string) $assets['asset_url_format'] );
				return self::ASSET_CDN . ltrim( $path, '/' );
			}
		}

		return sprintf( '%ssteam/apps/%d/header.jpg', self::ASSET_CDN, (int) $appid );
	}

	/**
	 * Performs an HTTP GET request to Steam API and decodes JSON.
	 *
	 * @param string $url Request URL.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request_json( $url ) {
		/**
		 * Filters the Steam API request before execution (useful for testing/mocking).
		 *
		 * @param mixed  $pre Null to run normal request, or array|WP_Error to short-circuit.
		 * @param string $url Steam API URL.
		 */
		$pre = apply_filters( 'steamtop_api_request', null, $url );
		if ( null !== $pre ) {
			return $pre;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'WordPress-SteamTop/' . STEAMTOP_VERSION . '; ' . home_url( '/' ),
				'headers'    => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'steamtop_http_error',
				sprintf(
					/* translators: %s: error message */
					__( 'Failed to contact Steam API: %s', 'steam-top' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'steamtop_http_status',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Steam API returned HTTP %d.', 'steam-top' ),
					$code
				)
			);
		}

		$body = wp_remote_retrieve_body( $response );
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'steamtop_invalid_json', __( 'Steam API returned invalid JSON.', 'steam-top' ) );
		}

		return $json;
	}
}
