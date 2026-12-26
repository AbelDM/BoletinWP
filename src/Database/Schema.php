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
    /**
     * Retorna el nombre completo de la tabla de suscriptores.
     */
    public static function subscribers_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_subscribers';
    }

    /**
     * Retorna el nombre completo de la tabla de cola de envíos.
     */
    public static function queue_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'bexp_queue';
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

        dbDelta($sql_subscribers);
        dbDelta($sql_queue);
    }
}
