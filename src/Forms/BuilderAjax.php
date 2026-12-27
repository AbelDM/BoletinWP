<?php
/**
 * Endpoints AJAX del constructor visual Drag & Drop y exportación de entradas.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

use BoletinExpress\Database\EntryRepository;
use BoletinExpress\Database\FormRepository;

defined('ABSPATH') || exit;

final class BuilderAjax
{
    private FormRepository $forms;
    private EntryRepository $entries;

    public function __construct(
        FormRepository $forms,
        EntryRepository $entries
    ) {
        $this->forms = $forms;
        $this->entries = $entries;
    }

    /**
     * Registra endpoints AJAX y exportación CSV/JSON de entradas.
     */
    public function register(): void
    {
        add_action('wp_ajax_bexp_save_form', [$this, 'handle_save_form']);
        add_action('admin_post_bexp_export_entries', [$this, 'handle_export_entries']);
    }

    /**
     * Guarda la estructura y configuración completa de un formulario desde el builder.
     */
    public function handle_save_form(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Sin permisos para guardar formularios.', 'boletin-express')], 403);
        }

        if (!check_ajax_referer('bexp_builder_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Token de seguridad inválido.', 'boletin-express')], 403);
        }

        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;
        $title = isset($_POST['title']) ? sanitize_text_field((string) wp_unslash($_POST['title'])) : '';
        $status = isset($_POST['status']) ? sanitize_key((string) wp_unslash($_POST['status'])) : FormRepository::STATUS_PUBLISHED;

        $fields_raw = isset($_POST['fields_json']) ? json_decode((string) wp_unslash($_POST['fields_json']), true) : [];
        $settings_raw = isset($_POST['settings_json']) ? json_decode((string) wp_unslash($_POST['settings_json']), true) : [];

        $fields = FieldRegistry::sanitize_fields(is_array($fields_raw) ? $fields_raw : []);
        $settings = FieldRegistry::sanitize_settings(is_array($settings_raw) ? $settings_raw : []);

        if ($form_id > 0 && $this->forms->find($form_id) !== null) {
            $ok = $this->forms->update($form_id, [
                'title'    => $title,
                'status'   => $status,
                'fields'   => $fields,
                'settings' => $settings,
            ]);

            if (!$ok) {
                wp_send_json_error(['message' => __('No se pudo actualizar el formulario.', 'boletin-express')], 500);
            }

            wp_send_json_success([
                'form_id' => $form_id,
                'message' => __('Formulario guardado correctamente.', 'boletin-express'),
            ]);
        }

        $new_id = $this->forms->create($title, $fields, $settings, 'blank', $status);
        if ($new_id <= 0) {
            wp_send_json_error(['message' => __('No se pudo crear el formulario.', 'boletin-express')], 500);
        }

        wp_send_json_success([
            'form_id' => $new_id,
            'message' => __('Formulario creado correctamente.', 'boletin-express'),
        ]);
    }

    /**
     * Exporta entradas de un formulario en CSV (UTF-8 BOM) o JSON.
     */
    public function handle_export_entries(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sin permisos para exportar entradas.', 'boletin-express'), 403);
        }

        check_admin_referer('bexp_export_entries_nonce', 'bexp_nonce');

        $form_id = isset($_GET['form_id']) ? absint($_GET['form_id']) : 0;
        $format = isset($_GET['format']) && sanitize_key((string) wp_unslash($_GET['format'])) === 'json' ? 'json' : 'csv';

        $form = $this->forms->find($form_id);
        if ($form === null) {
            wp_die(esc_html__('Formulario no encontrado.', 'boletin-express'), 404);
        }

        $rows = $this->entries->get_by_form($form_id);
        $filename = sprintf('boletin-wp-entradas-%d-%s.%s', $form_id, gmdate('Y-m-d'), $format);

        nocache_headers();

        if ($format === 'json') {
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo wp_json_encode([
                'form_id'     => $form_id,
                'form_title'  => $form['title'],
                'exported_at' => current_time('mysql'),
                'count'       => count($rows),
                'entries'     => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            exit;
        }

        fwrite($out, "\xEF\xBB\xBF");

        $field_cols = [];
        foreach ($form['fields'] as $f) {
            $type = (string) ($f['type'] ?? '');
            if (!in_array($type, ['divider', 'html', 'page_break'], true)) {
                $field_cols[(string) $f['id']] = (string) ($f['label'] ?? $f['id']);
            }
        }

        $header = array_merge(['ID', 'Fecha', 'Estado', 'IP'], array_values($field_cols));
        fputcsv($out, $header);

        foreach ($rows as $entry) {
            $line = [
                (string) $entry['id'],
                (string) $entry['created_at'],
                (string) $entry['status'],
                (string) $entry['ip_address'],
            ];

            foreach (array_keys($field_cols) as $fid) {
                $val = $entry['fields'][$fid]['value'] ?? '';
                if (is_array($val)) {
                    $val = implode(', ', $val);
                }
                $str = (string) $val;
                if (str_starts_with($str, 'data:image/')) {
                    $str = '[Firma digital]';
                }
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
                    $str = "'" . $str;
                }
                $line[] = $str;
            }

            fputcsv($out, $line);
        }

        fclose($out);
        exit;
    }
}
