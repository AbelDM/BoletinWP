<?php
/**
 * Endpoints AJAX para la vista previa en vivo y envío de prueba del Diseñador de Boletín.
 *
 * @package BoletinExpress\Admin
 */

declare(strict_types=1);

namespace BoletinExpress\Admin;

use BoletinExpress\Core\Options;
use BoletinExpress\Mail\EmailTemplate;
use BoletinExpress\Mail\Mailer;

defined('ABSPATH') || exit;

final class NewsletterDesignerAjax
{
    private Options $options;
    private EmailTemplate $template;
    private Mailer $mailer;

    public function __construct(
        Options $options,
        EmailTemplate $template,
        Mailer $mailer
    ) {
        $this->options = $options;
        $this->template = $template;
        $this->mailer = $mailer;
    }

    /**
     * Registra endpoints AJAX del diseñador visual de boletín.
     */
    public function register(): void
    {
        add_action('wp_ajax_bexp_preview_newsletter_email', [$this, 'handle_preview']);
        add_action('wp_ajax_bexp_send_designer_test_email', [$this, 'handle_send_test']);
    }

    /**
     * Retorna el HTML exacto del correo para el iframe de vista previa en vivo.
     */
    public function handle_preview(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Sin permisos.', 'boletin-express')], 403);
        }

        if (!check_ajax_referer('bexp_newsletter_designer_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Token inválido.', 'boletin-express')], 403);
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $post = $this->resolve_preview_post($post_id);
        $overrides = $this->extract_overrides_from_post();

        $unsubscribe_url = add_query_arg(
            ['bexp_action' => 'unsubscribe', 'token' => str_repeat('0', 64)],
            home_url('/')
        );

        $html = $this->template->render_post_email($post, 'María López', $unsubscribe_url, false, $overrides);
        $subject = $this->template->build_post_subject($post, false);

        wp_send_json_success([
            'subject'    => $subject,
            'from_name'  => (string) $this->options->get('sender_name', get_bloginfo('name')),
            'from_email' => (string) $this->options->get('sender_email', get_option('admin_email')),
            'html'       => $html,
        ]);
    }

    /**
     * Envía un correo de prueba con el diseño actual del diseñador al correo indicado.
     */
    public function handle_send_test(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Sin permisos.', 'boletin-express')], 403);
        }

        if (!check_ajax_referer('bexp_newsletter_designer_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Token inválido.', 'boletin-express')], 403);
        }

        $test_email = isset($_POST['test_email']) ? sanitize_email((string) wp_unslash($_POST['test_email'])) : '';
        if (!is_email($test_email)) {
            wp_send_json_error(['message' => __('Ingresa un correo electrónico de destino válido.', 'boletin-express')], 422);
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $post = $this->resolve_preview_post($post_id);
        $overrides = $this->extract_overrides_from_post();

        $unsubscribe_url = add_query_arg(
            ['bexp_action' => 'unsubscribe', 'token' => str_repeat('0', 64)],
            home_url('/')
        );

        $subject = $this->template->build_post_subject($post, true);
        $html = $this->template->render_post_email($post, 'María López', $unsubscribe_url, true, $overrides);

        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $sender_email = sanitize_email((string) $this->options->get('sender_email', ''));
        $sender_name = str_replace(["\r", "\n"], '', sanitize_text_field((string) $this->options->get('sender_name', get_bloginfo('name'))));
        if (is_email($sender_email)) {
            $headers[] = $sender_name !== ''
                ? sprintf('From: %s <%s>', $sender_name, $sender_email)
                : sprintf('From: %s', $sender_email);
        }

        $result = $this->mailer->dispatch($test_email, $subject, $html, $headers);
        if (!$result['success']) {
            wp_send_json_error([
                'message' => sprintf(__('Error al enviar prueba: %s', 'boletin-express'), $result['error']),
            ], 500);
        }

        wp_send_json_success([
            'message' => sprintf(__('Correo de prueba enviado correctamente a %s.', 'boletin-express'), $test_email),
        ]);
    }

    /**
     * Obtiene una entrada publicada real o genera una entrada de ejemplo para la vista previa.
     */
    private function resolve_preview_post(int $post_id): \WP_Post
    {
        if ($post_id > 0) {
            $real = get_post($post_id);
            if ($real instanceof \WP_Post) {
                return $real;
            }
        }

        $sample = new \stdClass();
        $sample->ID = 0;
        $sample->post_type = 'post';
        $sample->post_status = 'publish';
        $sample->post_title = __('Cómo mejorar la entregabilidad de tus correos en WordPress', 'boletin-express');
        $sample->post_excerpt = __('Descubre las mejores prácticas de configuración SMTP, diseño limpio compatible con Gmail y Outlook, y envíos por lotes para que tus lectores siempre reciban cada nueva publicación en su bandeja principal.', 'boletin-express');
        $sample->post_content = $sample->post_excerpt;

        return new \WP_Post($sample);
    }

    /**
     * Extrae los valores actuales del formulario del diseñador para vista previa instantánea.
     *
     * @return array<string, mixed>
     */
    private function extract_overrides_from_post(): array
    {
        $keys = [
            'logo_url',
            'email_logo_height',
            'email_header_bg',
            'email_header_text_color',
            'email_header_align',
            'email_header_title',
            'email_header_title_color',
            'email_header_title_size',
            'email_header_title_weight',
            'email_header_subtitle',
            'email_header_desc_color',
            'email_header_desc_size',
            'email_header_desc_weight',
            'email_show_type_badge',
            'email_outer_bg',
            'email_card_bg',
            'email_card_radius',
            'email_greeting',
            'email_show_featured_image',
            'email_title_color',
            'email_title_size',
            'email_text_color',
            'excerpt_words',
            'email_btn_text',
            'email_btn_bg',
            'email_btn_color',
            'email_btn_radius',
            'email_btn_align',
            'email_footer_bg',
            'email_footer_text_color',
            'email_footer_text',
            'email_unsubscribe_text',
        ];

        $overrides = [];
        foreach ($keys as $key) {
            if (isset($_POST[$key])) {
                $val = wp_unslash($_POST[$key]);
                $overrides[$key] = in_array($key, ['email_show_featured_image', 'email_show_type_badge'], true)
                    ? ($val === '1' || $val === 'true')
                    : sanitize_text_field((string) $val);
            }
        }

        return $overrides;
    }
}
