<?php
/**
 * Gestión centralizada de opciones y valores por defecto.
 *
 * @package BoletinExpress\Core
 */

declare(strict_types=1);

namespace BoletinExpress\Core;

defined('ABSPATH') || exit;

final class Options
{
    public const OPTION_NAME = 'bexp_settings';

    /**
     * Retorna los valores por defecto del plugin.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $admin_email = (string) get_option('admin_email', '');

        return [
            'double_opt_in'            => false,
            'accent_color'             => '#2563eb',
            'logo_url'                 => '',
            'show_form_title'          => true,
            'show_field_labels'        => true,
            'title_color'              => '#111827',
            'title_size'               => 20,
            'title_weight'             => '700',
            'btn_bg_color'             => '#2563eb',
            'btn_hover_bg_color'       => '#1d4ed8',
            'btn_text_color'           => '#ffffff',
            'btn_hover_text_color'     => '#ffffff',
            'btn_font_size'            => 15,
            'btn_font_weight'          => '600',
            'btn_animation'            => 'lift',
            'email_logo_height'        => 48,
            'email_header_bg'          => '#2563eb',
            'email_header_text_color'  => '#ffffff',
            'email_header_align'       => 'left',
            'email_header_title'       => '',
            'email_header_title_color' => '#ffffff',
            'email_header_title_size'  => 22,
            'email_header_title_weight'=> '700',
            'email_header_subtitle'    => '',
            'email_header_desc_color'  => '#e0e7ff',
            'email_header_desc_size'   => 14,
            'email_header_desc_weight' => '400',
            'email_show_type_badge'    => true,
            'email_outer_bg'           => '#f3f4f6',
            'email_card_bg'            => '#ffffff',
            'email_card_radius'        => 12,
            'email_greeting'           => __('Hola {nombre}, tenemos una nueva nota en {sitio}:', 'boletin-express'),
            'email_show_featured_image'=> true,
            'email_title_color'        => '#111827',
            'email_title_size'         => 23,
            'email_text_color'         => '#4b5563',
            'email_btn_text'           => __('Leer nota completa', 'boletin-express'),
            'email_btn_bg'             => '#2563eb',
            'email_btn_color'          => '#ffffff',
            'email_btn_radius'         => 8,
            'email_btn_align'          => 'left',
            'email_footer_bg'          => '#f9fafb',
            'email_footer_text_color'  => '#6b7280',
            'email_footer_text'        => __('Recibiste este correo porque te suscribiste al boletín de {sitio}.', 'boletin-express'),
            'email_unsubscribe_text'   => __('Cancelar suscripción en 1 clic', 'boletin-express'),
            'form_title'               => __('Suscríbete a nuestro boletín', 'boletin-express'),
            'form_description'         => __('Recibe nuestras nuevas publicaciones directamente en tu correo.', 'boletin-express'),
            'form_name_placeholder'    => __('Tu nombre', 'boletin-express'),
            'form_email_placeholder'   => __('tu@correo.com', 'boletin-express'),
            'form_button_text'         => __('Suscribirme', 'boletin-express'),
            'sender_name'              => $site_name !== '' ? $site_name : 'Boletin WP',
            'sender_email'             => is_email($admin_email) ? $admin_email : '',
            'excerpt_words'            => 35,
            'batch_size'               => 15,
            'cron_interval_minutes'    => 5,
            'enabled_post_types'       => ['post'],
            'extra_post_types'         => '',
            'allowed_categories'       => [],
            'excluded_categories'      => [],
            'monthly_digest_enabled'   => false,
            'monthly_digest_day'       => 1,
            'monthly_digest_subject'   => __('Resumen mensual de {mes} — {sitio}', 'boletin-express'),
            'monthly_digest_intro'     => __('Hola {nombre}, aquí tienes la recopilación de todo lo que publicamos durante {mes} en {sitio}:', 'boletin-express'),
            'monthly_digest_max_items' => 20,
            'monthly_digest_last_sent' => '',
            'rate_limit_max_attempts'  => 5,
            'rate_limit_window_secs'   => 600,
            'delete_data_on_uninstall' => false,
        ];
    }

    /**
     * Retorna todas las opciones combinadas con los valores por defecto.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $saved = get_option(self::OPTION_NAME, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        return wp_parse_args($saved, $this->defaults());
    }

    /**
     * Obtiene una opción puntual por clave.
     *
     * @param string $key     Clave de la opción.
     * @param mixed  $default Valor de respaldo si no existe.
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default;
    }

    /**
     * Actualiza las opciones del plugin.
     *
     * @param array<string, mixed> $values Nuevos valores.
     */
    public function update(array $values): bool
    {
        $merged = wp_parse_args($values, $this->all());

        return update_option(self::OPTION_NAME, $merged, false);
    }

    /**
     * Asegura que existan las opciones por defecto en la base de datos.
     */
    public function ensure_defaults(): void
    {
        if (get_option(self::OPTION_NAME, null) === null) {
            add_option(self::OPTION_NAME, $this->defaults(), '', false);
        }
    }
}
