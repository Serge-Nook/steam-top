<?php
/**
 * Shortcodes and frontend asset registration.
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders [steam_top], [steam_top_games], and [steam_discounts] shortcodes.
 */
class SteamTop_Shortcode {

	/**
	 * Instance counter for unique DOM IDs.
	 *
	 * @var int
	 */
	private static $counter = 0;

	/**
	 * Registers shortcodes and frontend assets.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'steam_top', array( __CLASS__, 'render_combined' ) );
		add_shortcode( 'steam_top_games', array( __CLASS__, 'render_top' ) );
		add_shortcode( 'steam_discounts', array( __CLASS__, 'render_discounts' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Registers CSS and JS assets (enqueued on demand by shortcodes).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			'steamtop-frontend',
			STEAMTOP_URL . 'assets/css/steam-top.css',
			array(),
			STEAMTOP_VERSION
		);

		wp_register_script(
			'steamtop-frontend',
			STEAMTOP_URL . 'assets/js/steam-top.js',
			array(),
			STEAMTOP_VERSION,
			true
		);

		wp_localize_script(
			'steamtop-frontend',
			'steamTopConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( SteamTop_REST::REST_NAMESPACE . '/' ) ),
				'locale'  => determine_locale(),
				'i18n'    => self::frontend_strings(),
			)
		);
	}

	/**
	 * Renders [steam_top] shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_combined( $atts = array() ) {
		return self::render( $atts, 'all' );
	}

	/**
	 * Renders [steam_top_games] shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_top( $atts = array() ) {
		return self::render( $atts, 'top' );
	}

	/**
	 * Renders [steam_discounts] shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_discounts( $atts = array() ) {
		return self::render( $atts, 'discounts' );
	}

	/**
	 * Common shortcode renderer.
	 *
	 * @param array<string, mixed>|string $atts         Shortcode attributes.
	 * @param string                      $default_view Default view mode: 'all', 'top', or 'discounts'.
	 * @return string
	 */
	private static function render( $atts, $default_view ) {
		$settings = SteamTop_Settings::get_all();

		$atts = shortcode_atts(
			array(
				'view'         => $default_view,
				'region'       => $settings['default_region'],
				'chart'        => $settings['default_chart'],
				'limit'        => 100,
				'per_page'     => $settings['items_per_page'],
				'deck_only'    => '0',
				'gamepad_only' => '0',
				'russian_only' => '0',
				'sort'         => 'default',
				'theme'        => $settings['default_color_theme'],
			),
			is_array( $atts ) ? $atts : array(),
			'steam_top'
		);

		$view = strtolower( trim( (string) $atts['view'] ) );
		if ( ! in_array( $view, array( 'all', 'top', 'discounts' ), true ) ) {
			$view = $default_view;
		}

		$region   = SteamTop_Settings::sanitize_region( $atts['region'] );
		$chart    = SteamTop_Settings::sanitize_chart( $atts['chart'] );
		$limit    = max( 1, min( 100, absint( $atts['limit'] ) ) );
		$per_page = max( 8, min( 100, absint( $atts['per_page'] ) ) );
		$theme    = sanitize_key( $atts['theme'] );
		if ( ! in_array( $theme, array( 'auto', 'dark', 'light' ), true ) ) {
			$theme = 'auto';
		}

		$allowed_sorts = array(
			'default',
			'popular',
			'discount_desc',
			'discount_asc',
			'price_asc',
			'price_desc',
			'release_desc',
			'release_asc',
			'rating_desc',
			'name_asc',
		);
		$sort          = sanitize_key( $atts['sort'] );
		if ( ! in_array( $sort, $allowed_sorts, true ) ) {
			$sort = 'default';
		}

		wp_enqueue_style( 'steamtop-frontend' );
		wp_enqueue_script( 'steamtop-frontend' );

		++self::$counter;
		$instance_id = 'steamtop-widget-' . self::$counter;

		$config = array(
			'view'        => $view,
			'activeTab'   => ( 'discounts' === $view ) ? 'discounts' : 'top',
			'region'      => $region,
			'chart'       => $chart,
			'limit'       => $limit,
			'perPage'     => $per_page,
			'deckFilter'  => self::to_bool( $atts['deck_only'] ) ? 'compatible' : 'all',
			'gamepadOnly' => self::to_bool( $atts['gamepad_only'] ),
			'russianOnly' => self::to_bool( $atts['russian_only'] ),
			'sort'        => $sort,
		);

		$theme_class = 'steamtop-theme-' . $theme;

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="steamtop-app <?php echo esc_attr( $theme_class ); ?>"
			data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>"
		>
			<div class="steamtop-loading-init">
				<span class="steamtop-spinner" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Loading Steam games...', 'steam-top' ); ?></span>
			</div>
			<noscript>
				<p class="steamtop-noscript">
					<?php esc_html_e( 'Please enable JavaScript to view Steam Top-100 and discounts.', 'steam-top' ); ?>
				</p>
			</noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Parses truthy shortcode boolean strings.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function to_bool( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Localized strings passed to frontend JavaScript.
	 *
	 * @return array<string, string>
	 */
	private static function frontend_strings() {
		return array(
			'tabTop'             => __( 'Steam Top 100', 'steam-top' ),
			'tabDiscounts'       => __( 'Discounts', 'steam-top' ),
			'regionRU'           => __( 'Russia (RUB)', 'steam-top' ),
			'regionKZ'           => __( 'Kazakhstan (KZT)', 'steam-top' ),
			'chartConcurrent'    => __( 'Playing Now', 'steam-top' ),
			'chartMostPlayed'    => __( 'Weekly Top 100', 'steam-top' ),
			'filterDeckAll'      => __( 'Steam Deck: All', 'steam-top' ),
			'filterDeckCompat'   => __( 'Steam Deck Compatible', 'steam-top' ),
			'filterDeckVerified' => __( 'Steam Deck Verified', 'steam-top' ),
			'filterGamepad'      => __( 'Gamepad support', 'steam-top' ),
			'filterRussian'      => __( 'Russian language', 'steam-top' ),
			'searchPlaceholder'  => __( 'Search games...', 'steam-top' ),
			'sortLabel'          => __( 'Sort:', 'steam-top' ),
			'sortDefault'        => __( 'By rank / popularity', 'steam-top' ),
			'sortDiscountDesc'   => __( 'Biggest discount first', 'steam-top' ),
			'sortDiscountAsc'    => __( 'Smallest discount first', 'steam-top' ),
			'sortPriceAsc'       => __( 'Price: low to high', 'steam-top' ),
			'sortPriceDesc'      => __( 'Price: high to low', 'steam-top' ),
			'sortReleaseDesc'    => __( 'Release date: newest', 'steam-top' ),
			'sortReleaseAsc'     => __( 'Release date: oldest', 'steam-top' ),
			'sortRatingDesc'     => __( 'Best reviews first', 'steam-top' ),
			'sortNameAsc'        => __( 'Name: A–Z', 'steam-top' ),
			'deckVerified'       => __( 'Steam Deck: Verified', 'steam-top' ),
			'deckPlayable'       => __( 'Steam Deck: Playable', 'steam-top' ),
			'deckUnsupported'    => __( 'Steam Deck: Unsupported', 'steam-top' ),
			'deckUnknown'        => __( 'Steam Deck: Unknown', 'steam-top' ),
			'deckVerifiedShort'  => __( 'Verified', 'steam-top' ),
			'deckPlayableShort'  => __( 'Playable', 'steam-top' ),
			'deckUnsupShort'     => __( 'Unsupported', 'steam-top' ),
			'deckUnknownShort'   => __( 'Unknown', 'steam-top' ),
			'gamepadFull'        => __( 'Full controller support', 'steam-top' ),
			'gamepadPartial'     => __( 'Partial controller support', 'steam-top' ),
			'gamepadNone'        => __( 'No controller support', 'steam-top' ),
			'gamepadFullShort'   => __( 'Gamepad', 'steam-top' ),
			'gamepadPartShort'   => __( 'Partial', 'steam-top' ),
			'gamepadNoneShort'   => __( 'No gamepad', 'steam-top' ),
			'ruAudio'            => __( 'Russian: interface + voice', 'steam-top' ),
			'ruSubtitles'        => __( 'Russian: interface + subtitles', 'steam-top' ),
			'ruInterface'        => __( 'Russian: interface', 'steam-top' ),
			'ruNone'             => __( 'No Russian language', 'steam-top' ),
			'ruShort'            => __( 'RU', 'steam-top' ),
			'ruAudioShort'       => __( 'RU (voice)', 'steam-top' ),
			'ruSubShort'         => __( 'RU (sub)', 'steam-top' ),
			'ruNoneShort'        => __( 'No RU', 'steam-top' ),
			'openInSteam'        => __( 'Open in Steam', 'steam-top' ),
			'freeToPlay'         => __( 'Free', 'steam-top' ),
			'unavailableRegion'  => __( 'Unavailable in region', 'steam-top' ),
			'onlineNow'          => __( 'in-game', 'steam-top' ),
			'peakToday'          => __( 'peak', 'steam-top' ),
			'releaseLabel'       => __( 'Release:', 'steam-top' ),
			'reviewsPositive'    => __( 'positive', 'steam-top' ),
			'shownCount'         => __( 'Shown:', 'steam-top' ),
			'ofWord'             => __( 'of', 'steam-top' ),
			'loadMore'           => __( 'Show more', 'steam-top' ),
			'resetFilters'       => __( 'Reset filters', 'steam-top' ),
			'noResults'          => __( 'No games match the selected filters.', 'steam-top' ),
			'loading'            => __( 'Loading data from Steam...', 'steam-top' ),
			'errorLoad'          => __( 'Could not load data from Steam API. Please try again later.', 'steam-top' ),
			'retry'              => __( 'Retry', 'steam-top' ),
			'staleNotice'        => __( 'Showing cached data while Steam API is temporarily unavailable.', 'steam-top' ),
		);
	}
}
