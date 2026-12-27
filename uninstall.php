<?php
/**
 * Rutina de desinstalación de Boletín Express.
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

$settings = get_option('bexp_settings', []);
$delete_data = is_array($settings) && !empty($settings['delete_data_on_uninstall']);

if (!$delete_data) {
    return;
}

global $wpdb;

$subscribers_table = $wpdb->prefix . 'bexp_subscribers';
$queue_table = $wpdb->prefix . 'bexp_queue';
$forms_table = $wpdb->prefix . 'bexp_forms';
$entries_table = $wpdb->prefix . 'bexp_entries';
$entry_notes_table = $wpdb->prefix . 'bexp_entry_notes';

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS `{$entry_notes_table}`");
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS `{$entries_table}`");
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS `{$forms_table}`");
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS `{$queue_table}`");
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query("DROP TABLE IF EXISTS `{$subscribers_table}`");

delete_option('bexp_settings');
delete_option('bexp_db_version');
delete_transient('bexp_github_update_info');
