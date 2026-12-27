<?php
/**
 * Sistema de auto-actualización conectado al repositorio público de GitHub.
 *
 * @package BoletinExpress\Updater
 */

declare(strict_types=1);

namespace BoletinExpress\Updater;

use BoletinExpress\Admin\AdminPage;

defined('ABSPATH') || exit;

final class GitHubUpdater
{
    public const TRANSIENT_KEY = 'bexp_github_update_info';
    public const CACHE_TTL = 43200; // 12 horas.

    private string $info_url;

    public function __construct(?string $info_url = null)
    {
        $this->info_url = $info_url ?? BEXP_UPDATE_INFO_URL;
    }

    /**
     * Registra los filtros nativos de actualización y el enlace "Buscar actualizaciones" en Plugins.
     */
    public function register(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_for_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
        add_action('upgrader_process_complete', [$this, 'purge_cache_on_upgrade'], 10, 2);

        if (is_admin()) {
            add_filter('plugin_action_links_' . BEXP_PLUGIN_BASENAME, [$this, 'add_plugin_action_links']);
            add_action('admin_post_bexp_check_updates_now', [$this, 'handle_manual_check_from_plugins']);
            add_action('admin_notices', [$this, 'render_plugins_screen_notice']);
        }
    }

    /**
     * Agrega los enlaces "Configuración" y "Buscar actualizaciones" en la lista de Plugins.
     *
     * @param list<string> $links Enlaces existentes.
     * @return list<string>
     */
    public function add_plugin_action_links(array $links): array
    {
        if (!current_user_can('manage_options')) {
            return $links;
        }

        $settings_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=settings');
        $check_url = wp_nonce_url(
            admin_url('admin-post.php?action=bexp_check_updates_now'),
            'bexp_plugins_check_updates_nonce',
            'bexp_nonce'
        );

        $custom_links = [
            '<a href="' . esc_url($settings_url) . '">' . esc_html__('Configuración', 'boletin-express') . '</a>',
            '<a href="' . esc_url($check_url) . '">' . esc_html__('Buscar actualizaciones', 'boletin-express') . '</a>',
        ];

        return array_merge($custom_links, $links);
    }

    /**
     * Procesa el clic en "Buscar actualizaciones" desde la pantalla de Plugins.
     */
    public function handle_manual_check_from_plugins(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para buscar actualizaciones.', 'boletin-express'), 403);
        }

        check_admin_referer('bexp_plugins_check_updates_nonce', 'bexp_nonce');

        $remote = $this->force_check();
        wp_update_plugins();

        if ($remote === null) {
            $notice = [
                'type'    => 'error',
                'message' => __('Boletin WP: No se pudo consultar el servidor de actualizaciones en GitHub.', 'boletin-express'),
            ];
        } else {
            $remote_version = sanitize_text_field((string) $remote->version);
            if (version_compare(BEXP_VERSION, $remote_version, '<')) {
                $notice = [
                    'type'    => 'info',
                    'message' => sprintf(
                        /* translators: %s: Nueva versión disponible. */
                        __('Boletin WP: ¡Nueva versión %s disponible! Ya puedes actualizar desde esta lista.', 'boletin-express'),
                        $remote_version
                    ),
                ];
            } else {
                $notice = [
                    'type'    => 'success',
                    'message' => sprintf(
                        /* translators: %s: Versión instalada actual. */
                        __('Boletin WP está actualizado (versión %s).', 'boletin-express'),
                        BEXP_VERSION
                    ),
                ];
            }
        }

        set_transient('bexp_plugins_update_notice_' . get_current_user_id(), $notice, 60);
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }

    /**
     * Muestra el resultado de la verificación manual en la pantalla de Plugins.
     */
    public function render_plugins_screen_notice(): void
    {
        $screen = get_current_screen();
        if ($screen === null || $screen->id !== 'plugins') {
            return;
        }

        $key = 'bexp_plugins_update_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }

        delete_transient($key);
        $type = in_array((string) ($notice['type'] ?? 'info'), ['success', 'error', 'warning', 'info'], true)
            ? (string) $notice['type']
            : 'info';

        echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible"><p>' . esc_html((string) $notice['message']) . '</p></div>';
    }

    /**
     * Consulta los metadatos remotos (info.json) usando transient y wp_remote_get().
     *
     * @param bool $force_refresh Si es true, omite la caché del transient.
     * @return object|null
     */
    public function fetch_remote_info(bool $force_refresh = false): ?object
    {
        if (!$force_refresh) {
            $cached = get_transient(self::TRANSIENT_KEY);
            if (is_object($cached) && !empty($cached->version)) {
                return $cached;
            }
            if ($cached === 'error') {
                return null;
            }
        }

        $response = wp_remote_get(
            $this->info_url,
            [
                'timeout' => 15,
                'headers' => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'BoletinWP/' . BEXP_VERSION . '; ' . home_url('/'),
                ],
            ]
        );

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_transient(self::TRANSIENT_KEY, 'error', 900);
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body);

        if (!is_object($data) || empty($data->version) || empty($data->download_url)) {
            set_transient(self::TRANSIENT_KEY, 'error', 900);
            return null;
        }

        set_transient(self::TRANSIENT_KEY, $data, self::CACHE_TTL);

        return $data;
    }

    /**
     * Inyecta la actualización disponible y los íconos en el transient nativo de WordPress.
     *
     * @param mixed $transient Objeto update_plugins de WordPress.
     * @return mixed
     */
    public function check_for_update(mixed $transient): mixed
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return $transient;
        }

        $remote = $this->fetch_remote_info();
        if ($remote === null) {
            return $transient;
        }

        $remote_version = sanitize_text_field((string) $remote->version);
        $download_url = esc_url_raw((string) $remote->download_url);

        if ($remote_version === '' || $download_url === '') {
            return $transient;
        }

        $plugin_data = (object) [
            'id'           => BEXP_PLUGIN_BASENAME,
            'slug'         => 'boletin-express',
            'plugin'       => BEXP_PLUGIN_BASENAME,
            'new_version'  => $remote_version,
            'url'          => isset($remote->homepage) ? esc_url_raw((string) $remote->homepage) : 'https://github.com/AbelDM/BoletinWP',
            'package'      => $download_url,
            'icons'        => $this->resolve_icons($remote),
            'tested'       => isset($remote->tested) ? sanitize_text_field((string) $remote->tested) : '',
            'requires'     => isset($remote->requires) ? sanitize_text_field((string) $remote->requires) : '6.2',
            'requires_php' => isset($remote->requires_php) ? sanitize_text_field((string) $remote->requires_php) : '8.1',
        ];

        if (version_compare(BEXP_VERSION, $remote_version, '<')) {
            $transient->response[BEXP_PLUGIN_BASENAME] = $plugin_data;
            unset($transient->no_update[BEXP_PLUGIN_BASENAME]);
        } else {
            $transient->no_update[BEXP_PLUGIN_BASENAME] = $plugin_data;
        }

        return $transient;
    }

    /**
     * Provee los detalles del plugin (incluyendo íconos) para el modal "Ver detalles" en WordPress.
     *
     * @param mixed  $result Resultado previo del filtro.
     * @param string $action Acción solicitada por plugins_api.
     * @param object $args   Argumentos de la solicitud.
     * @return mixed
     */
    public function plugin_info(mixed $result, string $action, object $args): mixed
    {
        if ($action !== 'plugin_information') {
            return $result;
        }

        if (empty($args->slug) || (string) $args->slug !== 'boletin-express') {
            return $result;
        }

        $remote = $this->fetch_remote_info();
        if ($remote === null) {
            return $result;
        }

        $sections = [];
        if (isset($remote->sections) && is_object($remote->sections)) {
            foreach (get_object_vars($remote->sections) as $key => $value) {
                $sections[sanitize_key((string) $key)] = wp_kses_post((string) $value);
            }
        }

        $info = new \stdClass();
        $info->name = isset($remote->name) ? sanitize_text_field((string) $remote->name) : 'Boletin WP';
        $info->slug = 'boletin-express';
        $info->version = sanitize_text_field((string) $remote->version);
        $info->author = isset($remote->author) ? wp_kses_post((string) $remote->author) : 'Abel Daza';
        $info->author_profile = isset($remote->author_profile) ? esc_url_raw((string) $remote->author_profile) : 'https://wa.me/51994447715';
        $info->homepage = isset($remote->homepage) ? esc_url_raw((string) $remote->homepage) : 'https://github.com/AbelDM/BoletinWP';
        $info->requires = isset($remote->requires) ? sanitize_text_field((string) $remote->requires) : '6.2';
        $info->tested = isset($remote->tested) ? sanitize_text_field((string) $remote->tested) : '6.7';
        $info->requires_php = isset($remote->requires_php) ? sanitize_text_field((string) $remote->requires_php) : '8.1';
        $info->last_updated = isset($remote->last_updated) ? sanitize_text_field((string) $remote->last_updated) : '';
        $info->download_link = esc_url_raw((string) $remote->download_url);
        $info->trunk = $info->download_link;
        $info->icons = $this->resolve_icons($remote);
        $info->sections = $sections;

        return $info;
    }

    /**
     * Limpia el transient al completar una actualización del plugin.
     *
     * @param mixed                $upgrader Instancia del actualizador.
     * @param array<string, mixed> $options  Detalles de la actualización.
     */
    public function purge_cache_on_upgrade(mixed $upgrader, array $options): void
    {
        if (
            isset($options['action'], $options['type'])
            && $options['action'] === 'update'
            && $options['type'] === 'plugin'
        ) {
            delete_transient(self::TRANSIENT_KEY);
        }
    }

    /**
     * Limpia manualmente la caché y fuerza una nueva comprobación.
     *
     * @return object|null
     */
    public function force_check(): ?object
    {
        delete_transient(self::TRANSIENT_KEY);
        delete_site_transient('update_plugins');

        return $this->fetch_remote_info(true);
    }

    /**
     * Retorna la URL configurada de info.json.
     */
    public function info_url(): string
    {
        return $this->info_url;
    }

    /**
     * Obtiene los íconos del plugin desde info.json o usa los archivos locales como respaldo.
     *
     * @return array<string, string>
     */
    private function resolve_icons(object $remote): array
    {
        $icons = [
            '1x'  => BEXP_PLUGIN_URL . 'assets/images/icon-128x128.png',
            '2x'  => BEXP_PLUGIN_URL . 'assets/images/icon-256x256.png',
            'svg' => BEXP_PLUGIN_URL . 'assets/images/icon.svg',
        ];

        if (isset($remote->icons) && is_object($remote->icons)) {
            foreach (['1x', '2x', 'svg', 'default'] as $size) {
                if (!empty($remote->icons->{$size})) {
                    $url = esc_url_raw((string) $remote->icons->{$size});
                    if ($url !== '') {
                        $icons[$size] = $url;
                    }
                }
            }
        }

        return $icons;
    }
}
