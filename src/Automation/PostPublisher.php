<?php
/**
 * Automatización de encolado al publicar nuevas entradas (transition_post_status).
 *
 * @package BoletinExpress\Automation
 */

declare(strict_types=1);

namespace BoletinExpress\Automation;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\QueueRepository;

defined('ABSPATH') || exit;

final class PostPublisher
{
    public const META_SENT = '_bexp_sent_to_newsletter';
    public const META_SKIP = '_bexp_skip_newsletter';

    private Options $options;
    private QueueRepository $queue;
    private CronProcessor $cron;

    public function __construct(
        Options $options,
        QueueRepository $queue,
        CronProcessor $cron
    ) {
        $this->options = $options;
        $this->queue = $queue;
        $this->cron = $cron;
    }

    /**
     * Registra el hook de transición de estado y los metadatos de entrada.
     */
    public function register(): void
    {
        add_action('init', [$this, 'register_post_meta']);
        add_action('transition_post_status', [$this, 'on_transition_post_status'], 20, 3);
    }

    /**
     * Retorna los tipos de contenido (CPTs) habilitados para envío automático.
     *
     * @return list<string>
     */
    public function enabled_post_types(): array
    {
        return self::resolve_enabled_post_types($this->options);
    }

    /**
     * Resuelve la lista combinada de CPTs seleccionados y slugs manuales.
     *
     * @return list<string>
     */
    public static function resolve_enabled_post_types(Options $options): array
    {
        $raw = $options->get('enabled_post_types', ['post']);
        $list = is_array($raw) ? array_map('sanitize_key', $raw) : ['post'];

        $extra_raw = trim((string) $options->get('extra_post_types', ''));
        if ($extra_raw !== '') {
            $extra = preg_split('/[\s,;]+/', $extra_raw) ?: [];
            foreach ($extra as $slug) {
                $clean_slug = sanitize_key($slug);
                if ($clean_slug !== '') {
                    $list[] = $clean_slug;
                }
            }
        }

        $clean = array_values(array_unique(array_filter($list)));

        return $clean !== [] ? $clean : ['post'];
    }

    /**
     * Detecta todos los CPTs relevantes del sitio (públicos y con interfaz en el admin).
     *
     * @return array<string, \WP_Post_Type>
     */
    public static function discover_post_types(): array
    {
        $public = get_post_types(['public' => true], 'objects');
        $ui = get_post_types(['show_ui' => true], 'objects');
        $all = array_merge(is_array($public) ? $public : [], is_array($ui) ? $ui : []);

        $excluded = [
            'attachment',
            'revision',
            'nav_menu_item',
            'custom_css',
            'customize_changeset',
            'oembed_cache',
            'user_request',
            'wp_block',
            'wp_template',
            'wp_template_part',
            'wp_global_styles',
            'wp_navigation',
            'wp_font_family',
            'wp_font_face',
            'acf-field-group',
            'acf-field',
        ];

        foreach ($excluded as $slug) {
            unset($all[$slug]);
        }

        return $all;
    }

    /**
     * Registra los post meta para compatibilidad con el editor de bloques y REST API.
     */
    public function register_post_meta(): void
    {
        foreach ($this->enabled_post_types() as $post_type) {
            register_post_meta(
                $post_type,
                self::META_SKIP,
                [
                    'show_in_rest'  => true,
                    'single'        => true,
                    'type'          => 'boolean',
                    'default'       => false,
                    'auth_callback' => static fn (): bool => current_user_can('edit_posts'),
                ]
            );
        }
    }

    /**
     * Detecta la primera publicación de un contenido habilitado y encola los correos para suscriptores activos.
     */
    public function on_transition_post_status(string $new_status, string $old_status, \WP_Post $post): void
    {
        if (!in_array($post->post_type, $this->enabled_post_types(), true)) {
            return;
        }

        if ($new_status !== 'publish' || $old_status === 'publish') {
            return;
        }

        if (wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
            return;
        }

        // Evita reenvíos si la entrada ya fue procesada anteriormente.
        if ((string) get_post_meta($post->ID, self::META_SENT, true) !== '') {
            return;
        }

        // Respeta el checkbox "No enviar esta nota al boletín".
        if ($this->should_skip_post($post->ID)) {
            return;
        }

        // Verifica filtros de categorías permitidas/excluidas.
        if (!$this->matches_category_rules($post->ID)) {
            return;
        }

        // Marca la entrada como procesada para impedir reenvíos futuros al editarla.
        update_post_meta($post->ID, self::META_SENT, current_time('mysql'));

        $enqueued = $this->queue->enqueue_post_for_active_subscribers($post->ID);

        if ($enqueued > 0) {
            $this->cron->ensure_scheduled();
        }

        /**
         * Se dispara tras encolar una entrada publicada para el boletín.
         *
         * @param int $post_id  ID de la entrada publicada.
         * @param int $enqueued Cantidad de correos agregados a la cola.
         */
        do_action('bexp_post_enqueued', $post->ID, $enqueued);
    }

    /**
     * Determina si el editor marcó la entrada para omitir el envío al boletín.
     */
    private function should_skip_post(int $post_id): bool
    {
        if ((bool) get_post_meta($post_id, self::META_SKIP, true)) {
            return true;
        }

        // Cobertura para editor clásico donde transition_post_status se ejecuta antes de save_post.
        if (
            isset($_POST['bexp_metabox_nonce'])
            && wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['bexp_metabox_nonce'])), 'bexp_save_post_metabox')
        ) {
            return !empty($_POST['bexp_skip_newsletter']);
        }

        return false;
    }

    /**
     * Evalúa si el contenido pertenece a las categorías permitidas y no a las excluidas.
     * Solo se aplica a tipos de contenido que usan la taxonomía estándar "category".
     */
    public function matches_category_rules(int $post_id): bool
    {
        $post_type = get_post_type($post_id);
        if (!is_string($post_type) || !is_object_in_taxonomy($post_type, 'category')) {
            return true;
        }

        $post_categories = wp_get_post_categories($post_id, ['fields' => 'ids']);
        $post_categories = array_map('intval', is_array($post_categories) ? $post_categories : []);

        $allowed = $this->normalize_category_ids($this->options->get('allowed_categories', []));
        $excluded = $this->normalize_category_ids($this->options->get('excluded_categories', []));

        if ($allowed !== [] && array_intersect($post_categories, $allowed) === []) {
            return false;
        }

        if ($excluded !== [] && array_intersect($post_categories, $excluded) !== []) {
            return false;
        }

        return true;
    }

    /**
     * Normaliza un arreglo de IDs de categoría a enteros positivos únicos.
     *
     * @param mixed $raw Valor almacenado en opciones.
     * @return list<int>
     */
    private function normalize_category_ids($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $id): bool => $id > 0)));

        return $ids;
    }
}
