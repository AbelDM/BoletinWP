<?php
/**
 * Repositorio CRUD para formularios del constructor visual (bexp_forms).
 *
 * @package BoletinExpress\Database
 */

declare(strict_types=1);

namespace BoletinExpress\Database;

defined('ABSPATH') || exit;

final class FormRepository
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_TRASH = 'trash';

    /**
     * Busca un formulario por ID y decodifica sus campos y ajustes JSON.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        global $wpdb;

        if ($id <= 0) {
            return null;
        }

        $table = Schema::forms_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $id),
            ARRAY_A
        );

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Lista formularios con filtros opcionales.
     *
     * @param array<string, mixed> $args Parámetros: status, search, page, per_page.
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function query(array $args = []): array
    {
        global $wpdb;

        $table = Schema::forms_table();
        $where = ['1=1'];
        $params = [];

        $status = isset($args['status']) ? sanitize_key((string) $args['status']) : '';
        if (in_array($status, [self::STATUS_PUBLISHED, self::STATUS_DRAFT, self::STATUS_TRASH], true)) {
            $where[] = 'status = %s';
            $params[] = $status;
        } else {
            $where[] = 'status != %s';
            $params[] = self::STATUS_TRASH;
        }

        $search = isset($args['search']) ? trim(sanitize_text_field((string) $args['search'])) : '';
        if ($search !== '') {
            $where[] = 'title LIKE %s';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $where_sql = implode(' AND ', $where);
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = max(1, min(100, (int) ($args['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));

        $list_sql = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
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
     * Crea un nuevo formulario y retorna su ID.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed>       $settings
     */
    public function create(
        string $title,
        array $fields = [],
        array $settings = [],
        string $template_key = 'blank',
        string $status = self::STATUS_PUBLISHED
    ): int {
        global $wpdb;

        $clean_title = trim(sanitize_text_field($title));
        if ($clean_title === '') {
            $clean_title = __('Formulario sin título', 'boletin-express');
        }

        $clean_status = in_array($status, [self::STATUS_PUBLISHED, self::STATUS_DRAFT], true)
            ? $status
            : self::STATUS_PUBLISHED;

        $now = current_time('mysql');

        $inserted = $wpdb->insert(
            Schema::forms_table(),
            [
                'title'         => mb_substr($clean_title, 0, 200),
                'slug'          => sanitize_title($clean_title),
                'status'        => $clean_status,
                'fields_json'   => wp_json_encode(array_values($fields), JSON_UNESCAPED_UNICODE) ?: '[]',
                'settings_json' => wp_json_encode($settings, JSON_UNESCAPED_UNICODE) ?: '{}',
                'template_key'  => sanitize_key($template_key),
                'entries_count' => 0,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );

        return $inserted !== false ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Actualiza un formulario existente.
     *
     * @param array<string, mixed> $data Claves: title, status, fields, settings.
     */
    public function update(int $id, array $data): bool
    {
        global $wpdb;

        $update = [];
        $formats = [];

        if (isset($data['title'])) {
            $title = trim(sanitize_text_field((string) $data['title']));
            $update['title'] = mb_substr($title !== '' ? $title : __('Formulario sin título', 'boletin-express'), 0, 200);
            $update['slug'] = sanitize_title($update['title']);
            $formats[] = '%s';
            $formats[] = '%s';
        }

        if (isset($data['status']) && in_array((string) $data['status'], [self::STATUS_PUBLISHED, self::STATUS_DRAFT, self::STATUS_TRASH], true)) {
            $update['status'] = (string) $data['status'];
            $formats[] = '%s';
        }

        if (isset($data['fields']) && is_array($data['fields'])) {
            $update['fields_json'] = wp_json_encode(array_values($data['fields']), JSON_UNESCAPED_UNICODE) ?: '[]';
            $formats[] = '%s';
        }

        if (isset($data['settings']) && is_array($data['settings'])) {
            $update['settings_json'] = wp_json_encode($data['settings'], JSON_UNESCAPED_UNICODE) ?: '{}';
            $formats[] = '%s';
        }

        if ($update === []) {
            return false;
        }

        $update['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $result = $wpdb->update(
            Schema::forms_table(),
            $update,
            ['id' => $id],
            $formats,
            ['%d']
        );

        return $result !== false;
    }

    /**
     * Duplica un formulario completo.
     */
    public function duplicate(int $id): int
    {
        $source = $this->find($id);
        if ($source === null) {
            return 0;
        }

        return $this->create(
            $source['title'] . ' (' . __('Copia', 'boletin-express') . ')',
            $source['fields'],
            $source['settings'],
            (string) ($source['template_key'] ?? 'blank'),
            self::STATUS_DRAFT
        );
    }

    /**
     * Elimina un formulario y sus entradas asociadas.
     */
    public function delete(int $id): bool
    {
        global $wpdb;

        $entries_table = Schema::entries_table();
        $notes_table = Schema::entry_notes_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "DELETE n FROM `{$notes_table}` n INNER JOIN `{$entries_table}` e ON e.id = n.entry_id WHERE e.form_id = %d",
                $id
            )
        );

        $wpdb->delete($entries_table, ['form_id' => $id], ['%d']);
        $deleted = $wpdb->delete(Schema::forms_table(), ['id' => $id], ['%d']);

        return $deleted !== false;
    }

    /**
     * Incrementa el contador de entradas del formulario.
     */
    public function increment_entries_count(int $id, int $delta = 1): void
    {
        global $wpdb;

        $table = Schema::forms_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET entries_count = GREATEST(0, CAST(entries_count AS SIGNED) + %d) WHERE id = %d",
                $delta,
                $id
            )
        );
    }

    /**
     * Hidrata un registro crudo de base de datos con fields y settings decodificados.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $fields = json_decode((string) ($row['fields_json'] ?? '[]'), true);
        $settings = json_decode((string) ($row['settings_json'] ?? '{}'), true);

        return [
            'id'            => (int) ($row['id'] ?? 0),
            'title'         => (string) ($row['title'] ?? ''),
            'slug'          => (string) ($row['slug'] ?? ''),
            'status'        => (string) ($row['status'] ?? self::STATUS_PUBLISHED),
            'fields'        => is_array($fields) ? $fields : [],
            'settings'      => is_array($settings) ? $settings : [],
            'template_key'  => (string) ($row['template_key'] ?? 'blank'),
            'entries_count' => (int) ($row['entries_count'] ?? 0),
            'created_at'    => (string) ($row['created_at'] ?? ''),
            'updated_at'    => (string) ($row['updated_at'] ?? ''),
        ];
    }
}
