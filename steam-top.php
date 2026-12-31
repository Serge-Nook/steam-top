<?php
/**
 * Plugin Name:       Steam Top & Discounts
 * Plugin URI:        https://nookbat.ru/
 * Description:       Official Steam Top-100 charts and current discounts for Russia and Kazakhstan with Steam Deck compatibility, gamepad support, Russian language badges, filters, and sorting.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Горшков Сергей Владимирович
 * Author URI:        https://nookbat.ru/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       steam-top
 * Domain Path:       /languages
 *
 * @package SteamTop
 */

defined( 'ABSPATH' ) || exit;

define( 'STEAMTOP_VERSION', '0.1.1' );
define( 'STEAMTOP_FILE', __FILE__ );
define( 'STEAMTOP_DIR', plugin_dir_path( __FILE__ ) );
define( 'STEAMTOP_URL', plugin_dir_url( __FILE__ ) );

require_once STEAMTOP_DIR . 'includes/class-steamtop-settings.php';
require_once STEAMTOP_DIR . 'includes/class-steamtop-api.php';
require_once STEAMTOP_DIR . 'includes/class-steamtop-rest.php';
require_once STEAMTOP_DIR . 'includes/class-steamtop-shortcode.php';
require_once STEAMTOP_DIR . 'includes/class-steamtop-admin.php';
require_once STEAMTOP_DIR . 'includes/class-steamtop-plugin.php';

SteamTop_Plugin::instance();
