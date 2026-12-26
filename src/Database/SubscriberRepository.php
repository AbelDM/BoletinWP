<?php
/**
 * Repositorio de acceso a datos para la tabla bexp_subscribers.
 *
 * @package BoletinExpress\Database
 */

declare(strict_types=1);

namespace BoletinExpress\Database;

defined('ABSPATH') || exit;

final class SubscriberRepository
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    public const SOURCE_FORM = 'form';
    public const SOURCE_IMPORT_CSV = 'import_csv';
    public const SOURCE_IMPORT_PASTE = 'import_paste';
    public const SOURCE_MANUAL = 'manual';

    /**
     * Estados válidos permitidos.
     *
     * @return list<string>
     */
    public static function valid_statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_ACTIVE,
            self::STATUS_UNSUBSCRIBED,
        ];
    }

    /**
     * Orígenes válidos permitidos.
     *
     * @return list<string>
     */
    public static function valid_sources(): array
    {
        return [
            self::SOURCE_FORM,
            self::SOURCE_IMPORT_CSV,
            self::SOURCE_IMPORT_PASTE,
            self::SOURCE_MANUAL,
        ];
    }

    /**
     * Genera un token criptográficamente seguro de 64 caracteres hexadecimales.
     */
    public function generate_token(): string
    {
        try {
            return bin2hex(random_bytes(32));
        } catch (\Throwable) {
            return hash('sha256', wp_generate_password(64, true, true) . microtime(true) . wp_rand());
        }
    }

    /**
     * Busca un suscriptor por ID.
     *
     * @return object|null
     */
    public function find_by_id(int $id): ?object
    {
        global $wpdb;

        $table = Schema::subscribers_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $id)
        );

        return is_object($row) ? $row : null;
    }

    /**
     * Busca un suscriptor por correo electrónico (insensible a mayúsculas).
     *
     * @return object|null
     */
    public function find_by_email(string $email): ?object
    {
        global $wpdb;

        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        $table = Schema::subscribers_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM `{$table}` WHERE email = %s LIMIT 1", $normalized)
        );

        return is_object($row) ? $row : null;
    }

    /**
     * Busca un suscriptor por su token único.
     *
     * @return object|null
     */
    public function find_by_token(string $token): ?object
    {
        global $wpdb;

        $clean_token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{64}$/', $clean_token)) {
            return null;
        }

        $table = Schema::subscribers_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM `{$table}` WHERE token = %s LIMIT 1", $clean_token)
        );

        return is_object($row) ? $row : null;
    }

    /**
     * Inserta un nuevo suscriptor y retorna su ID (o 0 si falla).
     */
    public function create(
        string $name,
        string $email,
        string $status = self::STATUS_PENDING,
        string $source = self::SOURCE_FORM,
        ?string $token = null
    ): int {
        global $wpdb;

        $normalized_email = strtolower(sanitize_email($email));
        $clean_name = mb_substr(sanitize_text_field($name), 0, 150);
        $clean_status = in_array($status, self::valid_statuses(), true) ? $status : self::STATUS_PENDING;
        $clean_source = in_array($source, self::valid_sources(), true) ? $source : self::SOURCE_FORM;
        $clean_token = $token !== null && preg_match('/^[a-f0-9]{64}$/', $token)
            ? $token
            : $this->generate_token();

        $now = current_time('mysql');

        $inserted = $wpdb->insert(
            Schema::subscribers_table(),
            [
                'name'       => $clean_name,
                'email'      => $normalized_email,
                'status'     => $clean_status,
                'source'     => $clean_source,
                'token'      => $clean_token,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        return $inserted !== false ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Actualiza campos de un suscriptor existente.
     *
     * @param int                  $id   ID del suscriptor.
     * @param array<string, mixed> $data Datos permitidos: name, email, status, source, token.
     */
    public function update(int $id, array $data): bool
    {
        global $wpdb;

        $fields = [];
        $formats = [];

        if (isset($data['name'])) {
            $fields['name'] = mb_substr(sanitize_text_field((string) $data['name']), 0, 150);
            $formats[] = '%s';
        }

        if (isset($data['email'])) {
            $normalized_email = strtolower(sanitize_email((string) $data['email']));
            if (is_email($normalized_email)) {
                $fields['email'] = $normalized_email;
                $formats[] = '%s';
            }
        }

        if (isset($data['status']) && in_array((string) $data['status'], self::valid_statuses(), true)) {
            $fields['status'] = (string) $data['status'];
            $formats[] = '%s';
        }

        if (isset($data['source']) && in_array((string) $data['source'], self::valid_sources(), true)) {
            $fields['source'] = (string) $data['source'];
            $formats[] = '%s';
        }

        if (isset($data['token']) && preg_match('/^[a-f0-9]{64}$/', (string) $data['token'])) {
            $fields['token'] = (string) $data['token'];
            $formats[] = '%s';
        }

        if ($fields === []) {
            return false;
        }

        $fields['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $updated = $wpdb->update(
            Schema::subscribers_table(),
            $fields,
            ['id' => $id],
            $formats,
            ['%d']
        );

        return $updated !== false;
    }

    /**
     * Cambia el estado de un suscriptor.
     */
    public function update_status(int $id, string $status): bool
    {
        return $this->update($id, ['status' => $status]);
    }

    /**
     * Elimina un suscriptor por ID.
     */
    public function delete(int $id): bool
    {
        global $wpdb;

        $deleted = $wpdb->delete(
            Schema::subscribers_table(),
            ['id' => $id],
            ['%d']
        );

        return $deleted !== false;
    }

    /**
     * Retorna todos los suscriptores activos (solo columnas necesarias para envío).
     *
     * @return list<object>
     */
    public function get_active_subscribers(): array
    {
        global $wpdb;

        $table = Schema::subscribers_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, name, email, token FROM `{$table}` WHERE status = %s ORDER BY id ASC",
                self::STATUS_ACTIVE
            )
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Retorna contadores agrupados por estado.
     *
     * @return array{all: int, active: int, pending: int, unsubscribed: int}
     */
    public function count_by_status(): array
    {
        global $wpdb;

        $table = Schema::subscribers_table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $results = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM `{$table}` GROUP BY status");

        $counts = [
            'all'          => 0,
            'active'       => 0,
            'pending'      => 0,
            'unsubscribed' => 0,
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
}
