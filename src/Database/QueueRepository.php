<?php
/**
 * Repositorio de acceso a datos para la tabla bexp_queue.
 *
 * @package BoletinExpress\Database
 */

declare(strict_types=1);

namespace BoletinExpress\Database;

defined('ABSPATH') || exit;

final class QueueRepository
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    /**
     * Encola un envío para una entrada y un suscriptor (omite duplicados).
     */
    public function enqueue(int $post_id, int $subscriber_id, ?string $scheduled_at = null): bool
    {
        global $wpdb;

        $table = Schema::queue_table();
        $schedule = $scheduled_at ?? current_time('mysql');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $result = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO `{$table}` (post_id, subscriber_id, status, attempts, scheduled_at) VALUES (%d, %d, %s, 0, %s)",
                $post_id,
                $subscriber_id,
                self::STATUS_QUEUED,
                $schedule
            )
        );

        return $result !== false && $result > 0;
    }

    /**
     * Encola en lote una entrada para todos los suscriptores activos.
     */
    public function enqueue_post_for_active_subscribers(int $post_id): int
    {
        global $wpdb;

        $queue_table = Schema::queue_table();
        $subscribers_table = Schema::subscribers_table();
        $now = current_time('mysql');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO `{$queue_table}` (post_id, subscriber_id, status, attempts, scheduled_at)
                 SELECT %d, s.id, %s, 0, %s
                 FROM `{$subscribers_table}` s
                 WHERE s.status = %s",
                $post_id,
                self::STATUS_QUEUED,
                $now,
                SubscriberRepository::STATUS_ACTIVE
            )
        );

        return is_int($inserted) && $inserted > 0 ? $inserted : 0;
    }

    /**
     * Obtiene el siguiente lote de elementos en cola listos para enviarse.
     *
     * @return list<object>
     */
    public function fetch_pending_batch(int $limit = 15): array
    {
        global $wpdb;

        $limit = max(1, min(100, $limit));
        $queue_table = Schema::queue_table();
        $subscribers_table = Schema::subscribers_table();
        $now = current_time('mysql');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT q.*, s.name AS subscriber_name, s.email AS subscriber_email, s.token AS subscriber_token, s.status AS subscriber_status
                 FROM `{$queue_table}` q
                 INNER JOIN `{$subscribers_table}` s ON s.id = q.subscriber_id
                 WHERE q.status = %s AND q.scheduled_at <= %s
                 ORDER BY q.scheduled_at ASC, q.id ASC
                 LIMIT %d",
                self::STATUS_QUEUED,
                $now,
                $limit
            )
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Marca un elemento de la cola como enviado.
     */
    public function mark_sent(int $queue_id): bool
    {
        global $wpdb;

        $table = Schema::queue_table();
        $now = current_time('mysql');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET status = %s, attempts = attempts + 1, error_message = NULL, sent_at = %s WHERE id = %d",
                self::STATUS_SENT,
                $now,
                $queue_id
            )
        );

        return $result !== false;
    }

    /**
     * Marca un elemento de la cola como fallido registrando el error.
     */
    public function mark_failed(int $queue_id, string $error_message): bool
    {
        global $wpdb;

        $table = Schema::queue_table();
        $clean_error = mb_substr(sanitize_text_field($error_message), 0, 1000);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET status = %s, attempts = attempts + 1, error_message = %s WHERE id = %d",
                self::STATUS_FAILED,
                $clean_error,
                $queue_id
            )
        );

        return $result !== false;
    }

    /**
     * Reencola elementos fallidos para reintentar su envío.
     */
    public function retry_failed(?int $queue_id = null): int
    {
        global $wpdb;

        $table = Schema::queue_table();
        $now = current_time('mysql');

        if ($queue_id !== null) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `{$table}` SET status = %s, error_message = NULL, scheduled_at = %s WHERE id = %d AND status = %s",
                    self::STATUS_QUEUED,
                    $now,
                    $queue_id,
                    self::STATUS_FAILED
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $updated = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `{$table}` SET status = %s, error_message = NULL, scheduled_at = %s WHERE status = %s",
                    self::STATUS_QUEUED,
                    $now,
                    self::STATUS_FAILED
                )
            );
        }

        return is_int($updated) && $updated > 0 ? $updated : 0;
    }

    /**
     * Elimina un registro puntual de la cola por su ID.
     */
    public function delete_item(int $queue_id): bool
    {
        global $wpdb;

        $deleted = $wpdb->delete(
            Schema::queue_table(),
            ['id' => $queue_id],
            ['%d']
        );

        return $deleted !== false;
    }

    /**
     * Retorna estadísticas de la cola para una entrada específica.
     *
     * @return array{total: int, queued: int, sent: int, failed: int}
     */
    public function get_post_stats(int $post_id): array
    {
        global $wpdb;

        $table = Schema::queue_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status, COUNT(*) AS total FROM `{$table}` WHERE post_id = %d GROUP BY status",
                $post_id
            )
        );

        $stats = [
            'total'  => 0,
            'queued' => 0,
            'sent'   => 0,
            'failed' => 0,
        ];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $status = (string) ($row->status ?? '');
                $count = (int) ($row->total ?? 0);
                if (array_key_exists($status, $stats)) {
                    $stats[$status] = $count;
                }
                $stats['total'] += $count;
            }
        }

        return $stats;
    }

    /**
     * Retorna contadores agrupados por estado de la cola.
     *
     * @return array{all: int, queued: int, sent: int, failed: int}
     */
    public function count_by_status(): array
    {
        global $wpdb;

        $table = Schema::queue_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $results = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM `{$table}` GROUP BY status");

        $counts = [
            'all'    => 0,
            'queued' => 0,
            'sent'   => 0,
            'failed' => 0,
        ];

        if (is_array($results)) {
            foreach ($results as $row) {
                $status = (string) ($row->status ?? '');
                $total = (int) ($row->total ?? 0);
                if (array_key_exists($status, $counts)) {
                    $counts[$status] = $total;
                }
                $counts['all'] += $total;
            }
        }

        return $counts;
    }

    /**
     * Consulta paginada de la cola de envíos con datos de entrada y suscriptor.
     *
     * @param array<string, mixed> $args Parámetros: status, page, per_page.
     * @return array{items: list<object>, total: int}
     */
    public function query(array $args = []): array
    {
        global $wpdb;

        $queue_table = Schema::queue_table();
        $subscribers_table = Schema::subscribers_table();
        $posts_table = $wpdb->posts;

        $where = ['1=1'];
        $params = [];

        $status = isset($args['status']) ? sanitize_key((string) $args['status']) : '';
        if (in_array($status, [self::STATUS_QUEUED, self::STATUS_SENT, self::STATUS_FAILED], true)) {
            $where[] = 'q.status = %s';
            $params[] = $status;
        }

        $where_sql = implode(' AND ', $where);
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = max(1, min(100, (int) ($args['per_page'] ?? 25)));
        $offset = ($page - 1) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM `{$queue_table}` q WHERE {$where_sql}";
        if ($params !== []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $total = (int) $wpdb->get_var($count_sql);
        }

        $list_sql = "SELECT q.*, s.name AS subscriber_name, s.email AS subscriber_email, p.post_title
                     FROM `{$queue_table}` q
                     LEFT JOIN `{$subscribers_table}` s ON s.id = q.subscriber_id
                     LEFT JOIN `{$posts_table}` p ON p.ID = q.post_id
                     WHERE {$where_sql}
                     ORDER BY q.id DESC
                     LIMIT %d OFFSET %d";

        $list_params = array_merge($params, [$per_page, $offset]);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $items = $wpdb->get_results($wpdb->prepare($list_sql, $list_params));

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
        ];
    }

    /**
     * Limpia registros del historial de la cola según el alcance indicado.
     *
     * @param string $scope 'sent', 'failed', 'completed' (sent+failed) o 'all'.
     */
    public function clear_history(string $scope = 'completed'): int
    {
        global $wpdb;

        $table = Schema::queue_table();

        if ($scope === 'sent') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $deleted = $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE status = %s", self::STATUS_SENT));
        } elseif ($scope === 'failed') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $deleted = $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE status = %s", self::STATUS_FAILED));
        } elseif ($scope === 'all') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $deleted = $wpdb->query("DELETE FROM `{$table}`");
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM `{$table}` WHERE status IN (%s, %s)",
                    self::STATUS_SENT,
                    self::STATUS_FAILED
                )
            );
        }

        return is_int($deleted) && $deleted > 0 ? $deleted : 0;
    }
}
