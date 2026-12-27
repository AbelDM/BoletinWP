<?php
/**
 * Servicio de envío de correos compatible con wp_mail() y captura de errores SMTP.
 *
 * @package BoletinExpress\Mail
 */

declare(strict_types=1);

namespace BoletinExpress\Mail;

use BoletinExpress\Core\Options;

defined('ABSPATH') || exit;

final class Mailer
{
    private Options $options;
    private EmailTemplate $template;

    public function __construct(
        Options $options,
        EmailTemplate $template
    ) {
        $this->options = $options;
        $this->template = $template;
    }

    /**
     * Envía el correo de una entrada a un suscriptor específico.
     *
     * @return array{success: bool, error: string}
     */
    public function send_post_to_subscriber(
        \WP_Post $post,
        string $subscriber_name,
        string $subscriber_email,
        string $subscriber_token,
        bool $is_test = false
    ): array {
        $email = sanitize_email($subscriber_email);
        if (!is_email($email)) {
            return [
                'success' => false,
                'error'   => __('Correo electrónico de destino inválido.', 'boletin-express'),
            ];
        }

        $unsubscribe_url = add_query_arg(
            [
                'bexp_action' => 'unsubscribe',
                'token'       => $subscriber_token,
            ],
            home_url('/')
        );

        $subject = $this->template->build_post_subject($post, $is_test);
        $body = $this->template->render_post_email($post, $subscriber_name, $unsubscribe_url, $is_test);
        $headers = $this->build_headers($unsubscribe_url);

        return $this->dispatch($email, $subject, $body, $headers);
    }

    /**
     * Envía el Resumen Mensual a un suscriptor específico.
     *
     * @param list<array<string, string>> $items
     * @return array{success: bool, error: string}
     */
    public function send_monthly_digest_to_subscriber(
        array $items,
        string $month_label,
        string $subject,
        string $subscriber_name,
        string $subscriber_email,
        string $subscriber_token
    ): array {
        $email = sanitize_email($subscriber_email);
        if (!is_email($email)) {
            return [
                'success' => false,
                'error'   => __('Correo electrónico de destino inválido.', 'boletin-express'),
            ];
        }

        $unsubscribe_url = add_query_arg(
            [
                'bexp_action' => 'unsubscribe',
                'token'       => $subscriber_token,
            ],
            home_url('/')
        );

        $body = $this->template->render_monthly_digest_email($items, $month_label, $subscriber_name, $unsubscribe_url, false);
        $headers = $this->build_headers($unsubscribe_url);

        return $this->dispatch($email, $subject, $body, $headers);
    }

    /**
     * Ejecuta wp_mail() capturando el detalle del error en caso de fallo.
     *
     * @param list<string> $headers Cabeceras HTTP/SMTP.
     * @return array{success: bool, error: string}
     */
    public function dispatch(string $to, string $subject, string $body, array $headers): array
    {
        $last_error = '';

        $error_listener = static function (\WP_Error $wp_error) use (&$last_error): void {
            $last_error = $wp_error->get_error_message();
        };

        add_action('wp_mail_failed', $error_listener, 10, 1);

        try {
            $sent = (bool) wp_mail($to, $subject, $body, $headers);
        } catch (\Throwable $e) {
            $sent = false;
            $last_error = $e->getMessage();
        } finally {
            remove_action('wp_mail_failed', $error_listener, 10);
        }

        if ($sent) {
            return ['success' => true, 'error' => ''];
        }

        return [
            'success' => false,
            'error'   => $last_error !== '' ? $last_error : __('wp_mail() devolvió false sin detalle de error.', 'boletin-express'),
        ];
    }

    /**
     * Construye cabeceras seguras (HTML UTF-8, remitente y List-Unsubscribe).
     *
     * @return list<string>
     */
    private function build_headers(string $unsubscribe_url): array
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $sender_email = sanitize_email((string) $this->options->get('sender_email', ''));
        $sender_name = str_replace(
            ["\r", "\n"],
            '',
            sanitize_text_field((string) $this->options->get('sender_name', $site_name))
        );

        if (is_email($sender_email)) {
            $headers[] = $sender_name !== ''
                ? sprintf('From: %s <%s>', $sender_name, $sender_email)
                : sprintf('From: %s', $sender_email);
        }

        if ($unsubscribe_url !== '') {
            $safe_unsub = str_replace(["\r", "\n"], '', esc_url_raw($unsubscribe_url));
            $headers[] = sprintf('List-Unsubscribe: <%s>', $safe_unsub);
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

        return $headers;
    }
}
