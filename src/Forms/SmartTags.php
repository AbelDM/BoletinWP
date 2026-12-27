<?php
/**
 * Motor de Smart Tags para notificaciones, confirmaciones y campos ocultos.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

defined('ABSPATH') || exit;

final class SmartTags
{
    /**
     * Reemplaza etiquetas inteligentes en una cadena de texto.
     *
     * Etiquetas soportadas:
     * - {field_id="slug"}
     * - {all_fields}
     * - {form_title}
     * - {entry_id}
     * - {page_url}
     * - {date}
     * - {site_name}
     * - {admin_email}
     *
     * @param string               $text    Texto con etiquetas.
     * @param array<string, mixed> $context Contexto del envío.
     */
    public static function resolve(string $text, array $context): string
    {
        if ($text === '' || !str_contains($text, '{')) {
            return $text;
        }

        $fields = is_array($context['fields'] ?? null) ? $context['fields'] : [];

        // Reemplaza {field_id="..."}
        $text = preg_replace_callback(
            '/\{field_id=["\']?([a-zA-Z0-9_-]+)["\']?\}/',
            static function (array $matches) use ($fields): string {
                $fid = $matches[1];
                if (!isset($fields[$fid])) {
                    return '';
                }
                $val = $fields[$fid]['value'] ?? '';

                return is_array($val) ? implode(', ', array_map('strval', $val)) : (string) $val;
            },
            $text
        ) ?? $text;

        $all_fields_lines = [];
        foreach ($fields as $entry_field) {
            if (!is_array($entry_field)) {
                continue;
            }
            $label = (string) ($entry_field['label'] ?? '');
            $val = $entry_field['value'] ?? '';
            $display = is_array($val) ? implode(', ', array_map('strval', $val)) : (string) $val;
            if (str_starts_with($display, 'data:image/')) {
                $display = __('[Firma digital adjunta]', 'boletin-express');
            }
            $all_fields_lines[] = sprintf('%s: %s', $label, $display);
        }

        $replacements = [
            '{all_fields}'  => implode("\n", $all_fields_lines),
            '{form_title}'  => (string) ($context['form_title'] ?? ''),
            '{entry_id}'    => (string) ($context['entry_id'] ?? ''),
            '{page_url}'    => (string) ($context['page_url'] ?? home_url('/')),
            '{date}'        => current_time('Y-m-d H:i'),
            '{site_name}'   => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
            '{admin_email}' => (string) get_option('admin_email', ''),
        ];

        return strtr($text, $replacements);
    }
}
