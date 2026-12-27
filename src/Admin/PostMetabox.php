<?php
/**
 * Metabox en la barra lateral del editor de entradas para controlar envíos y pruebas.
 *
 * @package BoletinExpress\Admin
 */

declare(strict_types=1);

namespace BoletinExpress\Admin;

use BoletinExpress\Automation\PostPublisher;
use BoletinExpress\Core\Options;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Mail\Mailer;

defined('ABSPATH') || exit;

final class PostMetabox
{
    private Options $options;
    private SubscriberRepository $subscribers;
    private QueueRepository $queue;
    private Mailer $mailer;

    public function __construct(
        Options $options,
        SubscriberRepository $subscribers,
        QueueRepository $queue,
        Mailer $mailer
    ) {
        $this->options = $options;
        $this->subscribers = $subscribers;
        $this->queue = $queue;
        $this->mailer = $mailer;
    }

    /**
     * Retorna los tipos de contenido habilitados para mostrar el metabox.
     *
     * @return list<string>
     */
    private function enabled_post_types(): array
    {
        $raw = $this->options->get('enabled_post_types', ['post']);
        if (!is_array($raw) || $raw === []) {
            return ['post'];
        }

        $clean = array_values(array_unique(array_filter(array_map('sanitize_key', $raw))));

        return $clean !== [] ? $clean : ['post'];
    }

    /**
     * Registra el metabox, guardado de metadatos, assets del editor y AJAX de prueba.
     */
    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post', [$this, 'save_meta_box'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_bexp_send_test_email', [$this, 'handle_send_test_email']);
    }

    /**
     * Registra el metabox en la barra lateral de todos los tipos de contenido habilitados.
     */
    public function add_meta_box(): void
    {
        add_meta_box(
            'bexp_post_metabox',
            __('Boletin WP', 'boletin-express'),
            [$this, 'render_meta_box'],
            $this->enabled_post_types(),
            'side',
            'default'
        );
    }

    /**
     * Encola los assets del metabox en las pantallas de edición de los tipos habilitados.
     */
    public function enqueue_assets(string $hook_suffix): void
    {
        if (!in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if ($screen === null || !in_array($screen->post_type, $this->enabled_post_types(), true)) {
            return;
        }

        wp_enqueue_style(
            'bexp-metabox',
            BEXP_PLUGIN_URL . 'assets/css/metabox.css',
            [],
            BEXP_VERSION
        );

        wp_enqueue_script(
            'bexp-metabox',
            BEXP_PLUGIN_URL . 'assets/js/metabox.js',
            [],
            BEXP_VERSION,
            true
        );

        wp_localize_script(
            'bexp-metabox',
            'bexpMetabox',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('bexp_send_test_email_nonce'),
                'i18n'    => [
                    'sending'      => __('Enviando prueba...', 'boletin-express'),
                    'defaultLabel' => __('Enviar correo de prueba', 'boletin-express'),
                    'networkError' => __('No se pudo conectar con el servidor para enviar la prueba.', 'boletin-express'),
                ],
            ]
        );
    }

    /**
     * Renderiza el contenido del metabox en la barra lateral.
     */
    public function render_meta_box(\WP_Post $post): void
    {
        wp_nonce_field('bexp_save_post_metabox', 'bexp_metabox_nonce');

        $skip = (bool) get_post_meta($post->ID, PostPublisher::META_SKIP, true);
        $sent_at = (string) get_post_meta($post->ID, PostPublisher::META_SENT, true);
        $admin_email = (string) get_option('admin_email', '');
        $counts = $this->subscribers->count_by_status();
        $post_stats = $sent_at !== '' ? $this->queue->get_post_stats($post->ID) : null;
        ?>
        <div class="bexp-metabox">
            <label class="bexp-metabox-checkbox">
                <input
                    type="checkbox"
                    name="bexp_skip_newsletter"
                    value="1"
                    <?php checked($skip); ?>
                    <?php disabled($sent_at !== ''); ?>
                />
                <span><?php esc_html_e('No enviar esta nota al boletín', 'boletin-express'); ?></span>
            </label>

            <div class="bexp-metabox-status">
                <?php if ($sent_at !== '') : ?>
                    <p class="bexp-status-badge is-sent">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: Fecha y hora de encolado. */
                                __('Procesada para el boletín el %s.', 'boletin-express'),
                                $sent_at
                            )
                        );
                        ?>
                    </p>
                    <?php if ($post_stats !== null && $post_stats['total'] > 0) : ?>
                        <ul class="bexp-status-metrics">
                            <li><?php echo esc_html(sprintf(__('En cola: %d', 'boletin-express'), $post_stats['queued'])); ?></li>
                            <li><?php echo esc_html(sprintf(__('Enviados: %d', 'boletin-express'), $post_stats['sent'])); ?></li>
                            <li><?php echo esc_html(sprintf(__('Fallidos: %d', 'boletin-express'), $post_stats['failed'])); ?></li>
                        </ul>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="bexp-status-note">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %d: Número de suscriptores activos. */
                                _n(
                                    'Al publicar, se encolará para %d suscriptor activo.',
                                    'Al publicar, se encolará para %d suscriptores activos.',
                                    $counts['active'],
                                    'boletin-express'
                                ),
                                $counts['active']
                            )
                        );
                        ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="bexp-metabox-test">
                <button
                    type="button"
                    class="button button-secondary bexp-test-btn"
                    data-post-id="<?php echo esc_attr((string) $post->ID); ?>"
                >
                    <?php esc_html_e('Enviar correo de prueba', 'boletin-express'); ?>
                </button>
                <p class="description">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: Correo del administrador. */
                            __('Se enviará una vista previa a %s.', 'boletin-express'),
                            $admin_email
                        )
                    );
                    ?>
                </p>
                <div class="bexp-test-feedback" role="status" aria-live="polite"></div>
            </div>
        </div>
        <?php
    }

    /**
     * Guarda la preferencia de omitir el boletín al guardar la entrada.
     */
    public function save_meta_box(int $post_id, \WP_Post $post): void
    {
        if (!in_array($post->post_type, $this->enabled_post_types(), true)) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (wp_is_post_revision($post_id)) {
            return;
        }

        if (
            !isset($_POST['bexp_metabox_nonce'])
            || !wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST['bexp_metabox_nonce'])), 'bexp_save_post_metabox')
        ) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $skip = !empty($_POST['bexp_skip_newsletter']);
        update_post_meta($post_id, PostPublisher::META_SKIP, $skip ? '1' : '0');
    }

    /**
     * Endpoint AJAX para enviar un correo de prueba al administrador.
     */
    public function handle_send_test_email(): void
    {
        if (!check_ajax_referer('bexp_send_test_email_nonce', 'nonce', false)) {
            wp_send_json_error(
                ['message' => __('Token de seguridad inválido. Recarga el editor e inténtalo nuevamente.', 'boletin-express')],
                403
            );
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(
                ['message' => __('No tienes permisos para enviar una prueba de esta entrada.', 'boletin-express')],
                403
            );
        }

        $post = get_post($post_id);
        if (!$post instanceof \WP_Post || !in_array($post->post_type, $this->enabled_post_types(), true)) {
            wp_send_json_error(
                ['message' => __('Guarda primero un borrador antes de enviar el correo de prueba.', 'boletin-express')],
                404
            );
        }

        $admin_email = sanitize_email((string) get_option('admin_email', ''));
        if (!is_email($admin_email)) {
            wp_send_json_error(
                ['message' => __('El correo del administrador configurado en WordPress no es válido.', 'boletin-express')],
                422
            );
        }

        $current_user = wp_get_current_user();
        $recipient_name = $current_user instanceof \WP_User && $current_user->display_name !== ''
            ? $current_user->display_name
            : __('Administrador', 'boletin-express');

        $result = $this->mailer->send_post_to_subscriber(
            $post,
            $recipient_name,
            $admin_email,
            str_repeat('0', 64),
            true
        );

        if (!$result['success']) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: Detalle del error SMTP/wp_mail. */
                        __('No se pudo enviar el correo de prueba: %s', 'boletin-express'),
                        $result['error']
                    ),
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'message' => sprintf(
                    /* translators: %s: Correo del administrador. */
                    __('Correo de prueba enviado correctamente a %s.', 'boletin-express'),
                    $admin_email
                ),
            ]
        );
    }
}
