<?php
/**
 * Definición y creación de tablas SQL con dbDelta().
 *
 * @package BoletinExpress\Database
 */

declare(strict_types=1);

namespace BoletinExpress\Database;

defined('ABSPATH') || exit;

final class Schema
{
    public static function subscribers_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_subscribers';
    }

    public static function queue_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_queue';
    }

    public static function forms_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_forms';
    }

    public static function entries_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_entries';
    }

    public static function entry_notes_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_entry_notes';
    }

    /**
     * Crea o actualiza las tablas personalizadas usando dbDelta().
     */
    public static function create_tables(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $subscribers_table = self::subscribers_table();
        $queue_table = self::queue_table();
        $forms_table = self::forms_table();
        $entries_table = self::entries_table();
        $entry_notes_table = self::entry_notes_table();

        $sql_subscribers = "CREATE TABLE {$subscribers_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(150) NOT NULL DEFAULT '',
            email VARCHAR(190) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            source VARCHAR(50) NOT NULL DEFAULT 'form',
            token VARCHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email (email),
            UNIQUE KEY token (token),
            KEY status (status),
            KEY source (source),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_queue = "CREATE TABLE {$queue_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            subscriber_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'queued',
            attempts SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
            error_message TEXT NULL,
            scheduled_at DATETIME NOT NULL,
            sent_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY post_subscriber (post_id, subscriber_id),
            KEY status_scheduled (status, scheduled_at),
            KEY post_id (post_id),
            KEY subscriber_id (subscriber_id)
        ) {$charset_collate};";

        $sql_forms = "CREATE TABLE {$forms_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'published',
            fields_json LONGTEXT NOT NULL,
            settings_json LONGTEXT NOT NULL,
            template_key VARCHAR(60) NOT NULL DEFAULT 'blank',
            entries_count BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY slug (slug),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_entries = "CREATE TABLE {$entries_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'unread',
            starred TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            fields_json LONGTEXT NOT NULL,
            meta_json LONGTEXT NULL,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY form_id (form_id),
            KEY status (status),
            KEY starred (starred),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_entry_notes = "CREATE TABLE {$entry_notes_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            entry_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            note TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY entry_id (entry_id)
        ) {$charset_collate};";

        dbDelta($sql_subscribers);
        dbDelta($sql_queue);
        dbDelta($sql_forms);
        dbDelta($sql_entries);
        dbDelta($sql_entry_notes);
    }
}
