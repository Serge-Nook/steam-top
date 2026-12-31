<?php
/**
 * Uninstall routine for Steam Top & Discounts.
 *
 * @package SteamTop
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'steamtop_settings' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin uninstall cleanup.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_steamtop_v1_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_steamtop_v1_' ) . '%'
	)
);
