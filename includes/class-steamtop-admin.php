<?php
/**
 * WordPress admin settings page for Steam Top & Discounts.
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers Settings -> Steam Top administration page.
 */
class SteamTop_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'steam-top-settings';

	/**
	 * Hooks admin callbacks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_steamtop_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STEAMTOP_FILE ), array( __CLASS__, 'add_action_link' ) );
	}

	/**
	 * Adds Settings link on Plugins page.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function add_action_link( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'steam-top' ) )
		);
		return $links;
	}

	/**
	 * Adds submenu page under Settings.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'Steam Top & Discounts', 'steam-top' ),
			__( 'Steam Top', 'steam-top' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Registers plugin option and fields.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'steamtop_settings_group',
			SteamTop_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SteamTop_Settings', 'sanitize' ),
				'default'           => SteamTop_Settings::defaults(),
			)
		);
	}

	/**
	 * Handles the Clear Cache admin POST action.
	 *
	 * @return void
	 */
	public static function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'steam-top' ) );
		}

		check_admin_referer( 'steamtop_clear_cache_action', 'steamtop_clear_cache_nonce' );

		SteamTop_API::clear_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::PAGE_SLUG,
					'cache_cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the plugin settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = SteamTop_Settings::get_all();
		$opt_key  = SteamTop_Settings::OPTION_KEY;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
		$cache_cleared = isset( $_GET['cache_cleared'] ) && '1' === $_GET['cache_cleared'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Steam Top & Discounts', 'steam-top' ); ?></h1>

			<?php if ( $cache_cleared ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Steam API cache has been cleared.', 'steam-top' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'steamtop_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="steamtop-default-region"><?php esc_html_e( 'Default region', 'steam-top' ); ?></label>
						</th>
						<td>
							<select id="steamtop-default-region" name="<?php echo esc_attr( $opt_key ); ?>[default_region]">
								<?php foreach ( SteamTop_Settings::allowed_regions() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['default_region'], $code ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Used for prices and discounts by default (visitors can switch between Russia and Kazakhstan in the widget).', 'steam-top' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="steamtop-default-chart"><?php esc_html_e( 'Default Top-100 chart', 'steam-top' ); ?></label>
						</th>
						<td>
							<select id="steamtop-default-chart" name="<?php echo esc_attr( $opt_key ); ?>[default_chart]">
								<?php foreach ( SteamTop_Settings::allowed_charts() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['default_chart'], $key ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="steamtop-top-cache"><?php esc_html_e( 'Top-100 cache lifetime (minutes)', 'steam-top' ); ?></label>
						</th>
						<td>
							<input
								id="steamtop-top-cache"
								type="number"
								min="5"
								max="1440"
								class="small-text"
								name="<?php echo esc_attr( $opt_key ); ?>[top_cache_minutes]"
								value="<?php echo esc_attr( (string) $settings['top_cache_minutes'] ); ?>"
							/>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="steamtop-disc-cache"><?php esc_html_e( 'Discounts cache lifetime (minutes)', 'steam-top' ); ?></label>
						</th>
						<td>
							<input
								id="steamtop-disc-cache"
								type="number"
								min="5"
								max="1440"
								class="small-text"
								name="<?php echo esc_attr( $opt_key ); ?>[disc_cache_minutes]"
								value="<?php echo esc_attr( (string) $settings['disc_cache_minutes'] ); ?>"
							/>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="steamtop-per-page"><?php esc_html_e( 'Games per page', 'steam-top' ); ?></label>
						</th>
						<td>
							<input
								id="steamtop-per-page"
								type="number"
								min="8"
								max="100"
								class="small-text"
								name="<?php echo esc_attr( $opt_key ); ?>[items_per_page]"
								value="<?php echo esc_attr( (string) $settings['items_per_page'] ); ?>"
							/>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="steamtop-theme"><?php esc_html_e( 'Color theme', 'steam-top' ); ?></label>
						</th>
						<td>
							<select id="steamtop-theme" name="<?php echo esc_attr( $opt_key ); ?>[default_color_theme]">
								<option value="auto" <?php selected( $settings['default_color_theme'], 'auto' ); ?>>
									<?php esc_html_e( 'Auto (system preference)', 'steam-top' ); ?>
								</option>
								<option value="dark" <?php selected( $settings['default_color_theme'], 'dark' ); ?>>
									<?php esc_html_e( 'Dark (Steam style)', 'steam-top' ); ?>
								</option>
								<option value="light" <?php selected( $settings['default_color_theme'], 'light' ); ?>>
									<?php esc_html_e( 'Light', 'steam-top' ); ?>
								</option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Cache', 'steam-top' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="steamtop_clear_cache" />
				<?php wp_nonce_field( 'steamtop_clear_cache_action', 'steamtop_clear_cache_nonce' ); ?>
				<p>
					<button type="submit" class="button button-secondary">
						<?php esc_html_e( 'Clear Steam API cache', 'steam-top' ); ?>
					</button>
				</p>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Shortcodes', 'steam-top' ); ?></h2>
			<table class="widefat striped" style="max-width: 820px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Shortcode', 'steam-top' ); ?></th>
						<th><?php esc_html_e( 'Description', 'steam-top' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><code>[steam_top]</code></td>
						<td><?php esc_html_e( 'Combined widget with Steam Top-100 and Discounts (RU / KZ) tabs.', 'steam-top' ); ?></td>
					</tr>
					<tr>
						<td><code>[steam_top_games]</code></td>
						<td><?php esc_html_e( 'Official Steam Top-100 games only.', 'steam-top' ); ?></td>
					</tr>
					<tr>
						<td><code>[steam_discounts]</code></td>
						<td><?php esc_html_e( 'Current discounted games in Russia and Kazakhstan only.', 'steam-top' ); ?></td>
					</tr>
					<tr>
						<td><code>[steam_discounts region="KZ" sort="discount_desc" deck_only="1"]</code></td>
						<td><?php esc_html_e( 'Attributes: view, region (RU/KZ), chart (concurrent/most_played), limit, per_page, deck_only, gamepad_only, russian_only, sort, theme.', 'steam-top' ); ?></td>
					</tr>
				</tbody>
			</table>

			<hr />

			<h2><?php esc_html_e( 'About', 'steam-top' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: plugin version, 2: author name, 3: author site link */
					esc_html__( 'Steam Top & Discounts v%1$s — Author: %2$s (%3$s).', 'steam-top' ),
					esc_html( STEAMTOP_VERSION ),
					esc_html( 'Горшков Сергей Владимирович' ),
					'<a href="https://nookbat.ru/" target="_blank" rel="noopener noreferrer">nookbat.ru</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
