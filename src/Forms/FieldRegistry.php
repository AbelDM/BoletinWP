<?php
/**
 * Registro de los 20 tipos de campos estilo WPForms Pro y sanitizador de esquemas.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

defined('ABSPATH') || exit;

final class FieldRegistry
{
    /**
     * Definición de todos los tipos de campos disponibles en el constructor visual.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function types(): array
    {
        return [
            // Campos Estándar.
            'text' => [
                'label'    => __('Texto corto', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-editor-textcolor',
                'has_opts' => false,
                'default'  => ['label' => __('Texto corto', 'boletin-express'), 'placeholder' => '', 'required' => false, 'width' => 'full'],
            ],
            'textarea' => [
                'label'    => __('Párrafo', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-editor-paragraph',
                'has_opts' => false,
                'default'  => ['label' => __('Mensaje', 'boletin-express'), 'placeholder' => '', 'required' => false, 'width' => 'full'],
            ],
            'name' => [
                'label'    => __('Nombre', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-admin-users',
                'has_opts' => false,
                'default'  => ['label' => __('Nombre completo', 'boletin-express'), 'placeholder' => __('Tu nombre', 'boletin-express'), 'required' => true, 'width' => 'full'],
            ],
            'email' => [
                'label'    => __('Correo electrónico', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-email',
                'has_opts' => false,
                'default'  => ['label' => __('Correo electrónico', 'boletin-express'), 'placeholder' => __('tu@correo.com', 'boletin-express'), 'required' => true, 'width' => 'full'],
            ],
            'select' => [
                'label'    => __('Desplegable', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-arrow-down-alt2',
                'has_opts' => true,
                'default'  => ['label' => __('Selecciona una opción', 'boletin-express'), 'options' => ['Opción 1', 'Opción 2', 'Opción 3'], 'required' => false, 'width' => 'full'],
            ],
            'radio' => [
                'label'    => __('Opción múltiple', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-marker',
                'has_opts' => true,
                'default'  => ['label' => __('Elige una opción', 'boletin-express'), 'options' => ['Primera opción', 'Segunda opción', 'Tercera opción'], 'required' => false, 'width' => 'full'],
            ],
            'checkbox' => [
                'label'    => __('Casillas', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-yes-alt',
                'has_opts' => true,
                'default'  => [
                    'label'       => __('Selecciona las que apliquen', 'boletin-express'),
                    'options'     => ['Opción A', 'Opción B', 'Opción C'],
                    'allow_other' => true,
                    'other_label' => __('Otro', 'boletin-express'),
                    'required'    => false,
                    'width'       => 'full',
                ],
            ],
            'number' => [
                'label'    => __('Número', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-calculator',
                'has_opts' => false,
                'default'  => ['label' => __('Número', 'boletin-express'), 'placeholder' => '0', 'required' => false, 'width' => 'half'],
            ],
            'phone' => [
                'label'    => __('Teléfono', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-phone',
                'has_opts' => false,
                'default'  => ['label' => __('Teléfono / WhatsApp', 'boletin-express'), 'placeholder' => '+51 999 999 999', 'required' => false, 'width' => 'half'],
            ],
            'url' => [
                'label'    => __('Sitio web', 'boletin-express'),
                'category' => 'standard',
                'icon'     => 'dashicons-admin-links',
                'has_opts' => false,
                'default'  => ['label' => __('Sitio web', 'boletin-express'), 'placeholder' => 'https://', 'required' => false, 'width' => 'full'],
            ],
            // Campos Avanzados / Pro.
            'date' => [
                'label'    => __('Fecha', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-calendar-alt',
                'has_opts' => false,
                'default'  => ['label' => __('Fecha', 'boletin-express'), 'required' => false, 'width' => 'half'],
            ],
            'file' => [
                'label'    => __('Subida de archivo', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-upload',
                'has_opts' => false,
                'default'  => ['label' => __('Adjuntar archivo', 'boletin-express'), 'description' => __('PDF, JPG, PNG o DOCX (máx. 5 MB)', 'boletin-express'), 'required' => false, 'width' => 'full'],
            ],
            'rating' => [
                'label'    => __('Calificación (Estrellas)', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-star-filled',
                'has_opts' => false,
                'default'  => ['label' => __('¿Cómo calificarías tu experiencia?', 'boletin-express'), 'required' => false, 'width' => 'full'],
            ],
            'nps' => [
                'label'    => __('Net Promoter Score', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-chart-bar',
                'has_opts' => false,
                'default'  => ['label' => __('¿Qué tan probable es que nos recomiendes? (0–10)', 'boletin-express'), 'required' => false, 'width' => 'full'],
            ],
            'likert' => [
                'label'    => __('Escala Likert', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-editor-table',
                'has_opts' => true,
                'default'  => ['label' => __('Evalúa los siguientes aspectos', 'boletin-express'), 'options' => ['Calidad del servicio', 'Tiempo de respuesta', 'Atención al cliente'], 'required' => false, 'width' => 'full'],
            ],
            'signature' => [
                'label'    => __('Firma digital', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-edit',
                'has_opts' => false,
                'default'  => ['label' => __('Firma aquí', 'boletin-express'), 'required' => false, 'width' => 'full'],
            ],
            'hidden' => [
                'label'    => __('Campo oculto', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-hidden',
                'has_opts' => false,
                'default'  => ['label' => __('Origen', 'boletin-express'), 'default_value' => '{page_url}', 'required' => false, 'width' => 'full'],
            ],
            'html' => [
                'label'    => __('Bloque HTML', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-editor-code',
                'has_opts' => false,
                'default'  => ['label' => __('Contenido HTML', 'boletin-express'), 'default_value' => '<p>Texto informativo personalizado.</p>', 'required' => false, 'width' => 'full'],
            ],
            'divider' => [
                'label'    => __('Separador de sección', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-minus',
                'has_opts' => false,
                'default'  => ['label' => __('Nueva sección', 'boletin-express'), 'description' => '', 'required' => false, 'width' => 'full'],
            ],
            'page_break' => [
                'label'    => __('Salto de página', 'boletin-express'),
                'category' => 'pro',
                'icon'     => 'dashicons-media-default',
                'has_opts' => false,
                'default'  => ['label' => __('Siguiente paso', 'boletin-express'), 'required' => false, 'width' => 'full'],
            ],
        ];
    }

    /**
     * Ajustes por defecto para cualquier formulario nuevo.
     *
     * @return array<string, mixed>
     */
    public static function default_settings(): array
    {
        return [
            'submit_text'         => __('Enviar', 'boletin-express'),
            'theme'               => 'modern',
            'accent_color'        => '#2563eb',
            'layout_mode'         => 'standard',
            'show_title'          => true,
            'show_labels'         => true,
            'title_color'         => '#111827',
            'title_size'          => 22,
            'title_weight'        => '700',
            'btn_bg_color'        => '#2563eb',
            'btn_hover_bg_color'  => '#1d4ed8',
            'btn_text_color'      => '#ffffff',
            'btn_hover_text_color'=> '#ffffff',
            'btn_font_size'       => 15,
            'btn_font_weight'     => '600',
            'btn_animation'       => 'lift',
            'confirmation_type'   => 'message',
            'confirmation_msg'    => __('¡Gracias! Hemos recibido tu envío correctamente.', 'boletin-express'),
            'confirmation_url'    => '',
            'notifications'       => [
                [
                    'enabled' => true,
                    'name'    => __('Notificación al Administrador', 'boletin-express'),
                    'to'      => '{admin_email}',
                    'subject' => __('Nuevo envío en {form_title}', 'boletin-express'),
                    'body'    => "Has recibido una nueva entrada desde {form_title}:\n\n{all_fields}",
                ],
            ],
            'newsletter_sync'     => [
                'enabled'     => true,
                'status'      => 'active',
                'email_field' => '',
                'name_field'  => '',
            ],
            'antispam'            => [
                'honeypot'        => true,
                'min_seconds'     => 2,
                'blocked_words'   => '',
                'captcha_type'    => 'none',
                'captcha_site'    => '',
                'captcha_secret'  => '',
            ],
            'webhook'             => [
                'enabled' => false,
                'url'     => '',
                'secret'  => '',
            ],
            'user_registration'   => [
                'enabled'     => false,
                'role'        => 'subscriber',
                'email_field' => '',
                'name_field'  => '',
            ],
            'post_submission'     => [
                'enabled'       => false,
                'post_status'   => 'pending',
                'title_field'   => '',
                'content_field' => '',
            ],
            'payment'             => [
                'enabled'  => false,
                'provider' => 'stripe',
                'currency' => 'USD',
                'amount'   => '0.00',
                'pay_url'  => '',
            ],
        ];
    }

    /**
     * Sanitiza un arreglo de campos enviados desde el constructor visual.
     *
     * @param array<int, mixed> $raw_fields
     * @return list<array<string, mixed>>
     */
    public static function sanitize_fields(array $raw_fields): array
    {
        $valid_types = array_keys(self::types());
        $clean = [];

        foreach ($raw_fields as $index => $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $type = sanitize_key((string) ($raw['type'] ?? 'text'));
            if (!in_array($type, $valid_types, true)) {
                continue;
            }

            $id = sanitize_key((string) ($raw['id'] ?? ('field_' . ($index + 1))));
            if ($id === '') {
                $id = 'field_' . ($index + 1);
            }

            $options = [];
            if (isset($raw['options']) && is_array($raw['options'])) {
                foreach ($raw['options'] as $opt) {
                    $txt = trim(sanitize_text_field((string) $opt));
                    if ($txt !== '') {
                        $options[] = $txt;
                    }
                }
            }

            $cl = is_array($raw['conditional_logic'] ?? null) ? $raw['conditional_logic'] : [];
            $clean_cl = [
                'enabled'  => !empty($cl['enabled']),
                'action'   => ($cl['action'] ?? 'show') === 'hide' ? 'hide' : 'show',
                'field_id' => sanitize_key((string) ($cl['field_id'] ?? '')),
                'operator' => in_array((string) ($cl['operator'] ?? 'equals'), ['equals', 'not_equals', 'contains', 'not_empty'], true)
                    ? (string) $cl['operator']
                    : 'equals',
                'value'    => sanitize_text_field((string) ($cl['value'] ?? '')),
            ];

            $default_value = $type === 'html'
                ? wp_kses_post((string) ($raw['default_value'] ?? ''))
                : sanitize_text_field((string) ($raw['default_value'] ?? ''));

            $clean[] = [
                'id'                => $id,
                'type'              => $type,
                'label'             => sanitize_text_field((string) ($raw['label'] ?? '')),
                'placeholder'       => sanitize_text_field((string) ($raw['placeholder'] ?? '')),
                'description'       => sanitize_text_field((string) ($raw['description'] ?? '')),
                'required'          => !empty($raw['required']),
                'width'             => ($raw['width'] ?? 'full') === 'half' ? 'half' : 'full',
                'options'           => $options,
                'allow_other'       => array_key_exists('allow_other', $raw) ? !empty($raw['allow_other']) : ($type === 'checkbox'),
                'other_label'       => sanitize_text_field((string) ($raw['other_label'] ?? __('Otro', 'boletin-express'))),
                'default_value'     => $default_value,
                'conditional_logic' => $clean_cl,
            ];
        }

        return $clean;
    }

    /**
     * Sanitiza el objeto de configuración de un formulario.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize_settings(array $raw): array
    {
        $defaults = self::default_settings();
        $merged = wp_parse_args($raw, $defaults);

        $accent = sanitize_hex_color((string) ($merged['accent_color'] ?? '#2563eb')) ?: '#2563eb';
        $title_color = sanitize_hex_color((string) ($merged['title_color'] ?? '#111827')) ?: '#111827';
        $btn_bg = sanitize_hex_color((string) ($merged['btn_bg_color'] ?? $accent)) ?: $accent;
        $btn_hover_bg = sanitize_hex_color((string) ($merged['btn_hover_bg_color'] ?? '#1d4ed8')) ?: '#1d4ed8';
        $btn_text = sanitize_hex_color((string) ($merged['btn_text_color'] ?? '#ffffff')) ?: '#ffffff';
        $btn_hover_text = sanitize_hex_color((string) ($merged['btn_hover_text_color'] ?? '#ffffff')) ?: '#ffffff';
        $valid_weights = ['400', '500', '600', '700', '800'];
        $title_weight = in_array((string) ($merged['title_weight'] ?? '700'), $valid_weights, true) ? (string) $merged['title_weight'] : '700';
        $btn_font_weight = in_array((string) ($merged['btn_font_weight'] ?? '600'), $valid_weights, true) ? (string) $merged['btn_font_weight'] : '600';
        $valid_anims = ['none', 'lift', 'pulse', 'shine', 'glow', 'scale'];
        $btn_animation = in_array((string) ($merged['btn_animation'] ?? 'lift'), $valid_anims, true) ? (string) $merged['btn_animation'] : 'lift';
        $theme = in_array((string) ($merged['theme'] ?? 'modern'), ['modern', 'minimal', 'classic', 'dark'], true)
            ? (string) $merged['theme']
            : 'modern';
        $layout = ($merged['layout_mode'] ?? 'standard') === 'conversational' ? 'conversational' : 'standard';
        $conf_type = in_array((string) ($merged['confirmation_type'] ?? 'message'), ['message', 'redirect'], true)
            ? (string) $merged['confirmation_type']
            : 'message';

        $notifications = [];
        if (is_array($merged['notifications'] ?? null)) {
            foreach ($merged['notifications'] as $notif) {
                if (!is_array($notif)) {
                    continue;
                }
                $notifications[] = [
                    'enabled' => !empty($notif['enabled']),
                    'name'    => sanitize_text_field((string) ($notif['name'] ?? __('Notificación', 'boletin-express'))),
                    'to'      => sanitize_text_field((string) ($notif['to'] ?? '{admin_email}')),
                    'subject' => sanitize_text_field((string) ($notif['subject'] ?? '')),
                    'body'    => sanitize_textarea_field((string) ($notif['body'] ?? '')),
                ];
            }
        }
        if ($notifications === []) {
            $notifications = $defaults['notifications'];
        }

        $ns = is_array($merged['newsletter_sync'] ?? null) ? $merged['newsletter_sync'] : [];
        $anti = is_array($merged['antispam'] ?? null) ? $merged['antispam'] : [];
        $wh = is_array($merged['webhook'] ?? null) ? $merged['webhook'] : [];
        $ur = is_array($merged['user_registration'] ?? null) ? $merged['user_registration'] : [];
        $ps = is_array($merged['post_submission'] ?? null) ? $merged['post_submission'] : [];
        $pay = is_array($merged['payment'] ?? null) ? $merged['payment'] : [];

        return [
            'submit_text'          => sanitize_text_field((string) ($merged['submit_text'] ?? __('Enviar', 'boletin-express'))),
            'theme'                => $theme,
            'accent_color'         => $accent,
            'layout_mode'          => $layout,
            'show_title'           => array_key_exists('show_title', $raw) ? !empty($raw['show_title']) : true,
            'show_labels'          => array_key_exists('show_labels', $raw) ? !empty($raw['show_labels']) : true,
            'title_color'          => $title_color,
            'title_size'           => max(12, min(48, (int) ($merged['title_size'] ?? 22))),
            'title_weight'         => $title_weight,
            'btn_bg_color'         => $btn_bg,
            'btn_hover_bg_color'   => $btn_hover_bg,
            'btn_text_color'       => $btn_text,
            'btn_hover_text_color' => $btn_hover_text,
            'btn_font_size'        => max(11, min(28, (int) ($merged['btn_font_size'] ?? 15))),
            'btn_font_weight'      => $btn_font_weight,
            'btn_animation'        => $btn_animation,
            'confirmation_type' => $conf_type,
            'confirmation_msg'  => sanitize_textarea_field((string) ($merged['confirmation_msg'] ?? $defaults['confirmation_msg'])),
            'confirmation_url'  => esc_url_raw((string) ($merged['confirmation_url'] ?? '')),
            'notifications'     => $notifications,
            'newsletter_sync'   => [
                'enabled'     => !empty($ns['enabled']),
                'status'      => ($ns['status'] ?? 'active') === 'pending' ? 'pending' : 'active',
                'email_field' => sanitize_key((string) ($ns['email_field'] ?? '')),
                'name_field'  => sanitize_key((string) ($ns['name_field'] ?? '')),
            ],
            'antispam'          => [
                'honeypot'       => !empty($anti['honeypot']),
                'min_seconds'    => max(0, min(60, (int) ($anti['min_seconds'] ?? 2))),
                'blocked_words'  => sanitize_textarea_field((string) ($anti['blocked_words'] ?? '')),
                'captcha_type'   => in_array((string) ($anti['captcha_type'] ?? 'none'), ['none', 'turnstile', 'recaptcha'], true)
                    ? (string) $anti['captcha_type']
                    : 'none',
                'captcha_site'   => sanitize_text_field((string) ($anti['captcha_site'] ?? '')),
                'captcha_secret' => sanitize_text_field((string) ($anti['captcha_secret'] ?? '')),
            ],
            'webhook'           => [
                'enabled' => !empty($wh['enabled']),
                'url'     => esc_url_raw((string) ($wh['url'] ?? '')),
                'secret'  => sanitize_text_field((string) ($wh['secret'] ?? '')),
            ],
            'user_registration' => [
                'enabled'     => !empty($ur['enabled']),
                'role'        => sanitize_key((string) ($ur['role'] ?? 'subscriber')),
                'email_field' => sanitize_key((string) ($ur['email_field'] ?? '')),
                'name_field'  => sanitize_key((string) ($ur['name_field'] ?? '')),
            ],
            'post_submission'   => [
                'enabled'       => !empty($ps['enabled']),
                'post_status'   => in_array((string) ($ps['post_status'] ?? 'pending'), ['draft', 'pending', 'publish'], true)
                    ? (string) $ps['post_status']
                    : 'pending',
                'title_field'   => sanitize_key((string) ($ps['title_field'] ?? '')),
                'content_field' => sanitize_key((string) ($ps['content_field'] ?? '')),
            ],
            'payment'           => [
                'enabled'  => !empty($pay['enabled']),
                'provider' => in_array((string) ($pay['provider'] ?? 'stripe'), ['stripe', 'paypal', 'custom'], true)
                    ? (string) $pay['provider']
                    : 'stripe',
                'currency' => strtoupper(substr(sanitize_text_field((string) ($pay['currency'] ?? 'USD')), 0, 5)),
                'amount'   => number_format(max(0, (float) ($pay['amount'] ?? 0)), 2, '.', ''),
                'pay_url'  => esc_url_raw((string) ($pay['pay_url'] ?? '')),
            ],
        ];
    }
}
