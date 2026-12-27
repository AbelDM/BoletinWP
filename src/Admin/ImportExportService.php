<?php
/**
 * Servicio de importación (CSV con vista previa y texto Copy/Paste) y exportación (CSV, JSON, TXT).
 *
 * @package BoletinExpress\Admin
 */

declare(strict_types=1);

namespace BoletinExpress\Admin;

use BoletinExpress\Database\SubscriberRepository;

defined('ABSPATH') || exit;

final class ImportExportService
{
    private const MAX_CSV_BYTES = 5242880; // 5 MB.
    private const PREVIEW_TTL = 1800;      // 30 minutos.

    private SubscriberRepository $subscribers;

    public function __construct(
        SubscriberRepository $subscribers
    ) {
        $this->subscribers = $subscribers;
    }

    /**
     * Registra los endpoints de descarga directa (exportación y plantilla CSV).
     */
    public function register(): void
    {
        add_action('admin_post_bexp_export_subscribers', [$this, 'handle_export']);
        add_action('admin_post_bexp_download_csv_template', [$this, 'handle_download_template']);
    }

    /**
     * Clave de transient aislada por usuario para la vista previa de CSV.
     */
    public function preview_transient_key(): string
    {
        return 'bexp_csv_preview_' . get_current_user_id();
    }

    /**
     * Obtiene la vista previa pendiente del usuario actual (si existe).
     *
     * @return array<string, mixed>|null
     */
    public function get_pending_csv_preview(): ?array
    {
        $data = get_transient($this->preview_transient_key());

        return is_array($data) && !empty($data['rows']) ? $data : null;
    }

    /**
     * Elimina la vista previa temporal del usuario actual.
     */
    public function clear_csv_preview(): void
    {
        delete_transient($this->preview_transient_key());
    }

    /**
     * Valida y analiza un archivo CSV subido para generar vista previa y mapeo de columnas.
     *
     * @param array<string, mixed> $file Entrada $_FILES['bexp_csv_file'].
     * @return array{success: bool, message: string}
     */
    public function stage_csv_upload(array $file): array
    {
        if (empty($file['tmp_name']) || !isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'message' => __('No se recibió ningún archivo CSV válido.', 'boletin-express'),
            ];
        }

        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if ($size <= 0 || $size > self::MAX_CSV_BYTES) {
            return [
                'success' => false,
                'message' => __('El archivo CSV está vacío o supera el límite máximo permitido de 5 MB.', 'boletin-express'),
            ];
        }

        $filename = sanitize_file_name((string) ($file['name'] ?? ''));
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            return [
                'success' => false,
                'message' => __('Solo se permiten archivos con extensión .csv.', 'boletin-express'),
            ];
        }

        $tmp_name = (string) $file['tmp_name'];
        if (!is_uploaded_file($tmp_name) || !is_readable($tmp_name)) {
            return [
                'success' => false,
                'message' => __('No se pudo leer el archivo subido de forma segura.', 'boletin-express'),
            ];
        }

        $allowed_mimes = [
            'text/csv',
            'text/plain',
            'application/csv',
            'application/vnd.ms-excel',
            'text/comma-separated-values',
        ];

        $checked = wp_check_filetype_and_ext($tmp_name, $filename, ['csv' => 'text/csv']);
        $detected_mime = '';

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = finfo_file($finfo, $tmp_name);
                if (is_string($mime)) {
                    $detected_mime = strtolower($mime);
                }
                finfo_close($finfo);
            }
        }

        if ($detected_mime !== '' && !in_array($detected_mime, $allowed_mimes, true)) {
            return [
                'success' => false,
                'message' => __('El tipo MIME del archivo no corresponde a un CSV de texto plano.', 'boletin-express'),
            ];
        }

        if (empty($checked['ext']) && $detected_mime === '') {
            return [
                'success' => false,
                'message' => __('No se pudo verificar el formato del archivo CSV.', 'boletin-express'),
            ];
        }

        $raw_content = file_get_contents($tmp_name);
        if (!is_string($raw_content) || trim($raw_content) === '') {
            return [
                'success' => false,
                'message' => __('El archivo CSV no contiene registros.', 'boletin-express'),
            ];
        }

        // Elimina BOM UTF-8 si existe y normaliza saltos de línea.
        $raw_content = preg_replace('/^\xEF\xBB\xBF/', '', $raw_content) ?? $raw_content;
        if (!mb_check_encoding($raw_content, 'UTF-8')) {
            $converted = mb_convert_encoding($raw_content, 'UTF-8', 'ISO-8859-1,Windows-1252');
            if (is_string($converted)) {
                $raw_content = $converted;
            }
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw_content);
        $lines = is_array($lines) ? array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== '')) : [];

        if ($lines === []) {
            return [
                'success' => false,
                'message' => __('El archivo CSV no contiene filas con datos.', 'boletin-express'),
            ];
        }

        $delimiter = $this->detect_delimiter($lines);
        $rows = [];
        $max_columns = 0;

        foreach ($lines as $line) {
            $parsed = str_getcsv($line, $delimiter);
            $parsed = array_map(static fn ($cell): string => trim((string) $cell), $parsed);
            $max_columns = max($max_columns, count($parsed));
            $rows[] = $parsed;
        }

        if ($rows === [] || $max_columns === 0) {
            return [
                'success' => false,
                'message' => __('No se pudieron detectar columnas en el archivo CSV.', 'boletin-express'),
            ];
        }

        $guess = $this->guess_columns($rows);

        set_transient(
            $this->preview_transient_key(),
            [
                'filename'      => $filename,
                'delimiter'     => $delimiter,
                'total_rows'    => count($rows),
                'max_columns'   => $max_columns,
                'rows'          => $rows,
                'guessed_name'  => $guess['name'],
                'guessed_email' => $guess['email'],
                'has_header'    => $guess['has_header'],
            ],
            self::PREVIEW_TTL
        );

        return [
            'success' => true,
            'message' => sprintf(
                /* translators: 1: Cantidad de filas, 2: Delimitador detectado. */
                __('Archivo cargado correctamente (%1$d filas detectadas, delimitador "%2$s"). Mapea las columnas y confirma la importación.', 'boletin-express'),
                count($rows),
                $delimiter
            ),
        ];
    }

    /**
     * Ejecuta la importación definitiva del CSV previamente cargado en vista previa.
     *
     * @return array{imported: int, updated: int, duplicates: int, invalid: int, total: int}
     */
    public function commit_csv_import(
        int $email_col,
        int $name_col,
        bool $skip_header,
        bool $update_existing,
        string $status
    ): array {
        $summary = [
            'imported'   => 0,
            'updated'    => 0,
            'duplicates' => 0,
            'invalid'    => 0,
            'total'      => 0,
        ];

        $preview = $this->get_pending_csv_preview();
        if ($preview === null) {
            return $summary;
        }

        $clean_status = in_array($status, [SubscriberRepository::STATUS_ACTIVE, SubscriberRepository::STATUS_PENDING], true)
            ? $status
            : SubscriberRepository::STATUS_ACTIVE;

        $rows = is_array($preview['rows']) ? $preview['rows'] : [];
        $start_index = $skip_header ? 1 : 0;

        for ($i = $start_index, $count = count($rows); $i < $count; $i++) {
            $row = $rows[$i];
            if (!is_array($row)) {
                continue;
            }

            $email = isset($row[$email_col]) ? trim((string) $row[$email_col]) : '';
            $name = ($name_col >= 0 && isset($row[$name_col])) ? trim((string) $row[$name_col]) : '';

            if ($email === '' && $name === '') {
                continue;
            }

            $summary['total']++;
            $result = $this->subscribers->upsert_import(
                $name,
                $email,
                SubscriberRepository::SOURCE_IMPORT_CSV,
                $clean_status,
                $update_existing
            );

            $this->tally_result($summary, $result);
        }

        $this->clear_csv_preview();

        return $summary;
    }

    /**
     * Procesa una importación rápida por texto pegado (una entrada por línea).
     *
     * Soporta:
     * - "Juan Pérez, juan@correo.com"
     * - "Juan Pérez; juan@correo.com"
     * - "Juan Pérez <juan@correo.com>"
     * - "juan@correo.com, Juan Pérez"
     * - "juan@correo.com"
     *
     * @return array{imported: int, updated: int, duplicates: int, invalid: int, total: int}
     */
    public function import_from_paste(string $raw_text, bool $update_existing, string $status): array
    {
        $summary = [
            'imported'   => 0,
            'updated'    => 0,
            'duplicates' => 0,
            'invalid'    => 0,
            'total'      => 0,
        ];

        $clean_status = in_array($status, [SubscriberRepository::STATUS_ACTIVE, SubscriberRepository::STATUS_PENDING], true)
            ? $status
            : SubscriberRepository::STATUS_ACTIVE;

        $lines = preg_split('/\r\n|\r|\n/', $raw_text);
        if (!is_array($lines)) {
            return $summary;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $summary['total']++;
            [$name, $email] = $this->parse_paste_line($line);

            $result = $this->subscribers->upsert_import(
                $name,
                $email,
                SubscriberRepository::SOURCE_IMPORT_PASTE,
                $clean_status,
                $update_existing
            );

            $this->tally_result($summary, $result);
        }

        return $summary;
    }

    /**
     * Exporta suscriptores en formato CSV (UTF-8 BOM), JSON o TXT.
     */
    public function handle_export(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para exportar suscriptores.', 'boletin-express'), 403);
        }

        check_admin_referer('bexp_export_subscribers_nonce', 'bexp_nonce');

        $format = isset($_GET['format']) ? sanitize_key((string) wp_unslash($_GET['format'])) : 'csv';
        if (!in_array($format, ['csv', 'json', 'txt'], true)) {
            $format = 'csv';
        }

        $status_filter = isset($_GET['status']) ? sanitize_key((string) wp_unslash($_GET['status'])) : 'all';
        $status_arg = in_array($status_filter, SubscriberRepository::valid_statuses(), true) ? $status_filter : null;

        $rows = $this->subscribers->get_for_export($status_arg);
        $date_slug = gmdate('Y-m-d');
        $status_slug = $status_arg ?? 'todos';
        $filename = sprintf('boletin-wp-%s-%s.%s', $status_slug, $date_slug, $format);

        nocache_headers();

        if ($format === 'json') {
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $payload = [
                'plugin'      => 'Boletin WP',
                'version'     => BEXP_VERSION,
                'site'        => home_url('/'),
                'exported_at' => current_time('mysql'),
                'filter'      => $status_slug,
                'count'       => count($rows),
                'subscribers' => array_map(
                    static fn (object $row): array => [
                        'name'       => (string) $row->name,
                        'email'      => (string) $row->email,
                        'status'     => (string) $row->status,
                        'source'     => (string) $row->source,
                        'created_at' => (string) $row->created_at,
                        'updated_at' => (string) $row->updated_at,
                    ],
                    $rows
                ),
            ];

            echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($format === 'txt') {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $emails = array_map(static fn (object $row): string => (string) $row->email, $rows);
            echo implode("\r\n", $emails);
            exit;
        }

        // CSV UTF-8 con BOM para compatibilidad con Excel (tildes y eñes).
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            exit;
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Nombre', 'Correo', 'Estado', 'Origen', 'Creado', 'Actualizado']);

        foreach ($rows as $row) {
            fputcsv(
                $output,
                [
                    $this->neutralize_csv_formula((string) $row->name),
                    $this->neutralize_csv_formula((string) $row->email),
                    (string) $row->status,
                    (string) $row->source,
                    (string) $row->created_at,
                    (string) $row->updated_at,
                ]
            );
        }

        fclose($output);
        exit;
    }

    /**
     * Descarga una plantilla CSV de ejemplo en UTF-8 con BOM.
     */
    public function handle_download_template(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para descargar la plantilla.', 'boletin-express'), 403);
        }

        check_admin_referer('bexp_download_template_nonce', 'bexp_nonce');

        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="plantilla-boletin-wp.csv"');

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            exit;
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Nombre', 'Correo']);
        fputcsv($output, ['María López', 'maria.lopez@ejemplo.com']);
        fputcsv($output, ['Juan Pérez', 'juan.perez@ejemplo.com']);
        fclose($output);
        exit;
    }

    /**
     * Detecta si el archivo CSV usa coma (,) o punto y coma (;).
     *
     * @param list<string> $lines Primeras líneas del archivo.
     */
    private function detect_delimiter(array $lines): string
    {
        $sample = array_slice($lines, 0, 5);
        $comma_score = 0;
        $semi_score = 0;

        foreach ($sample as $line) {
            $comma_score += substr_count($line, ',');
            $semi_score += substr_count($line, ';');
        }

        return $semi_score > $comma_score ? ';' : ',';
    }

    /**
     * Estima automáticamente qué columnas corresponden a Nombre y Correo.
     *
     * @param list<list<string>> $rows Filas analizadas del CSV.
     * @return array{name: int, email: int, has_header: bool}
     */
    private function guess_columns(array $rows): array
    {
        $first = $rows[0] ?? [];
        $email_col = 0;
        $name_col = -1;
        $has_header = false;

        foreach ($first as $index => $cell) {
            $lower = strtolower($cell);
            if (str_contains($lower, 'mail') || str_contains($lower, 'correo')) {
                $email_col = $index;
                $has_header = true;
            } elseif (str_contains($lower, 'nom') || str_contains($lower, 'name')) {
                $name_col = $index;
                $has_header = true;
            }
        }

        if (!$has_header) {
            foreach ($first as $index => $cell) {
                if (is_email($cell)) {
                    $email_col = $index;
                } elseif ($name_col === -1) {
                    $name_col = $index;
                }
            }
        }

        if ($name_col === $email_col) {
            $name_col = count($first) > 1 ? ($email_col === 0 ? 1 : 0) : -1;
        }

        return [
            'name'       => $name_col,
            'email'      => $email_col,
            'has_header' => $has_header,
        ];
    }

    /**
     * Extrae [nombre, correo] desde una línea de texto pegado.
     *
     * @return array{0: string, 1: string}
     */
    private function parse_paste_line(string $line): array
    {
        // Formato "Nombre <correo@dominio.com>"
        if (preg_match('/^(.*?)<([^>]+)>$/', $line, $matches) === 1) {
            return [trim($matches[1], " \t\"'"), trim($matches[2])];
        }

        $delimiter = str_contains($line, ';') ? ';' : (str_contains($line, "\t") ? "\t" : ',');
        if (str_contains($line, $delimiter)) {
            $parts = array_map('trim', explode($delimiter, $line, 2));
            $first = trim($parts[0], "\"'");
            $second = trim($parts[1] ?? '', "\"'");

            if (is_email($first) && !is_email($second)) {
                return [$second, $first];
            }

            return [$first, $second];
        }

        return ['', trim($line, "\"'")];
    }

    /**
     * Acumula el resultado de una fila importada en el resumen.
     *
     * @param array{imported: int, updated: int, duplicates: int, invalid: int, total: int} $summary
     */
    private function tally_result(array &$summary, string $result): void
    {
        if ($result === 'imported') {
            $summary['imported']++;
        } elseif ($result === 'updated') {
            $summary['updated']++;
        } elseif ($result === 'duplicate') {
            $summary['duplicates']++;
        } else {
            $summary['invalid']++;
        }
    }

    /**
     * Previene inyección de fórmulas al abrir CSV en hojas de cálculo.
     */
    private function neutralize_csv_formula(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
