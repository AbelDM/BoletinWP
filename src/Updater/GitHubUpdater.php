<?php
/**
 * Sistema de auto-actualización conectado al repositorio público de GitHub.
 *
 * @package BoletinExpress\Updater
 */

declare(strict_types=1);

namespace BoletinExpress\Updater;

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
     * Registra los filtros nativos de actualización de WordPress.
     */
    public function register(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_for_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
        add_action('upgrader_process_complete', [$this, 'purge_cache_on_upgrade'], 10, 2);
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
                    'User-Agent' => 'BoletinExpress/' . BEXP_VERSION . '; ' . home_url('/'),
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
     * Inyecta la actualización disponible en el transient nativo de WordPress.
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
     * Provee los detalles del plugin para el modal "Ver detalles" en WordPress.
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
        $info->name = isset($remote->name) ? sanitize_text_field((string) $remote->name) : 'Boletín Express';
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
}
