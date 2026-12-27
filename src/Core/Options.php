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
            'allowed_categories'       => [],
            'excluded_categories'      => [],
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
