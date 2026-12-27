<?php
/**
 * Repositorio CRUD para entradas de formularios (bexp_entries) y notas internas.
 *
 * @package BoletinExpress\Database
 */

declare(strict_types=1);

namespace BoletinExpress\Database;

defined('ABSPATH') || exit;

final class EntryRepository
{
    public const STATUS_UNREAD = 'unread';
    public const STATUS_READ = 'read';
    public const STATUS_SPAM = 'spam';
    public const STATUS_TRASH = 'trash';

    /**
     * Inserta una nueva entrada de formulario y retorna su ID.
     *
     * @param array<string, mixed> $fields Datos enviados por el usuario.
     * @param array<string, mixed> $meta   Metadatos (URL, user agent, etc.).
     */
    public function create(
        int $form_id,
        array $fields,
        array $meta = [],
        string $ip_address = '',
        int $user_id = 0,
        string $status = self::STATUS_UNREAD
    ): int {
        global $wpdb;

        $now = current_time('mysql');

        $inserted = $wpdb->insert(
            Schema::entries_table(),
            [
                'form_id'     => $form_id,
                'user_id'     => $user_id,
                'status'      => in_array($status, [self::STATUS_UNREAD, self::STATUS_READ, self::STATUS_SPAM], true) ? $status : self::STATUS_UNREAD,
                'starred'     => 0,
                'fields_json' => wp_json_encode($fields, JSON_UNESCAPED_UNICODE) ?: '{}',
                'meta_json'   => wp_json_encode($meta, JSON_UNESCAPED_UNICODE) ?: '{}',
                'ip_address'  => mb_substr(sanitize_text_field($ip_address), 0, 45),
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            ['%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        return $inserted !== false ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Busca una entrada por ID.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        global $wpdb;

        $table = Schema::entries_table();
        $forms_table = Schema::forms_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT e.*, f.title AS form_title FROM `{$table}` e LEFT JOIN `{$forms_table}` f ON f.id = e.form_id WHERE e.id = %d LIMIT 1",
                $id
            ),
            ARRAY_A
        );

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Lista paginada de entradas con filtros por formulario, estado, favoritos y búsqueda.
     *
     * @param array<string, mixed> $args
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function query(array $args = []): array
    {
        global $wpdb;

        $table = Schema::entries_table();
        $forms_table = Schema::forms_table();
        $where = ['1=1'];
        $params = [];

        $form_id = isset($args['form_id']) ? absint($args['form_id']) : 0;
        if ($form_id > 0) {
            $where[] = 'e.form_id = %d';
            $params[] = $form_id;
        }

        $status = isset($args['status']) ? sanitize_key((string) $args['status']) : '';
        if (in_array($status, [self::STATUS_UNREAD, self::STATUS_READ, self::STATUS_SPAM, self::STATUS_TRASH], true)) {
            $where[] = 'e.status = %s';
            $params[] = $status;
        } else {
            $where[] = 'e.status NOT IN (%s, %s)';
            $params[] = self::STATUS_SPAM;
            $params[] = self::STATUS_TRASH;
        }

        if (!empty($args['starred'])) {
            $where[] = 'e.starred = 1';
        }

        $search = isset($args['search']) ? trim(sanitize_text_field((string) $args['search'])) : '';
        if ($search !== '') {
            $where[] = 'e.fields_json LIKE %s';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $where_sql = implode(' AND ', $where);
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = max(1, min(100, (int) ($args['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM `{$table}` e WHERE {$where_sql}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));

        $list_sql = "SELECT e.*, f.title AS form_title
                     FROM `{$table}` e
                     LEFT JOIN `{$forms_table}` f ON f.id = e.form_id
                     WHERE {$where_sql}
                     ORDER BY e.id DESC
                     LIMIT %d OFFSET %d";
        $list_params = array_merge($params, [$per_page, $offset]);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($wpdb->prepare($list_sql, $list_params), ARRAY_A);

        $items = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $items[] = $this->hydrate($row);
            }
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Cambia estado de una entrada (read, unread, spam, trash).
     */
    public function update_status(int $id, string $status): bool
    {
        global $wpdb;

        if (!in_array($status, [self::STATUS_UNREAD, self::STATUS_READ, self::STATUS_SPAM, self::STATUS_TRASH], true)) {
            return false;
        }

        $updated = $wpdb->update(
            Schema::entries_table(),
            [
                'status'     => $status,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        );

        return $updated !== false;
    }

    /**
     * Alterna favorito (estrella) de una entrada.
     */
    public function toggle_star(int $id): bool
    {
        global $wpdb;

        $table = Schema::entries_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET starred = IF(starred = 1, 0, 1), updated_at = %s WHERE id = %d",
                current_time('mysql'),
                $id
            )
        );

        return $updated !== false;
    }

    /**
     * Elimina definitivamente una entrada y sus notas.
     */
    public function delete(int $id): bool
    {
        global $wpdb;

        $wpdb->delete(Schema::entry_notes_table(), ['entry_id' => $id], ['%d']);
        $deleted = $wpdb->delete(Schema::entries_table(), ['id' => $id], ['%d']);

        return $deleted !== false;
    }

    /**
     * Agrega una nota interna a una entrada.
     */
    public function add_note(int $entry_id, string $note, int $user_id = 0): int
    {
        global $wpdb;

        $clean_note = trim(sanitize_textarea_field($note));
        if ($clean_note === '') {
            return 0;
        }

        $inserted = $wpdb->insert(
            Schema::entry_notes_table(),
            [
                'entry_id'   => $entry_id,
                'user_id'    => $user_id > 0 ? $user_id : get_current_user_id(),
                'note'       => $clean_note,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s']
        );

        return $inserted !== false ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Obtiene las notas asociadas a una entrada.
     *
     * @return list<object>
     */
    public function get_notes(int $entry_id): array
    {
        global $wpdb;

        $table = Schema::entry_notes_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE entry_id = %d ORDER BY id DESC",
                $entry_id
            )
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Obtiene todas las entradas de un formulario para exportación o reportes de encuestas.
     *
     * @return list<array<string, mixed>>
     */
    public function get_by_form(int $form_id): array
    {
        global $wpdb;

        $table = Schema::entries_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE form_id = %d AND status NOT IN (%s, %s) ORDER BY id DESC",
                $form_id,
                self::STATUS_SPAM,
                self::STATUS_TRASH
            ),
            ARRAY_A
        );

        $items = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $items[] = $this->hydrate($row);
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $fields = json_decode((string) ($row['fields_json'] ?? '{}'), true);
        $meta = json_decode((string) ($row['meta_json'] ?? '{}'), true);

        return [
            'id'         => (int) ($row['id'] ?? 0),
            'form_id'    => (int) ($row['form_id'] ?? 0),
            'form_title' => (string) ($row['form_title'] ?? ''),
            'user_id'    => (int) ($row['user_id'] ?? 0),
            'status'     => (string) ($row['status'] ?? self::STATUS_UNREAD),
            'starred'    => !empty($row['starred']),
            'fields'     => is_array($fields) ? $fields : [],
            'meta'       => is_array($meta) ? $meta : [],
            'ip_address' => (string) ($row['ip_address'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}
