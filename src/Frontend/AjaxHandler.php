<?php
/**
 * Manejador AJAX para la suscripción desde el frontend.
 *
 * @package BoletinExpress\Frontend
 */

declare(strict_types=1);

namespace BoletinExpress\Frontend;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\SubscriberRepository;

defined('ABSPATH') || exit;

final class AjaxHandler
{
    private Options $options;
    private SubscriberRepository $subscribers;

    public function __construct(
        Options $options,
        SubscriberRepository $subscribers
    ) {
        $this->options = $options;
        $this->subscribers = $subscribers;
    }

    /**
     * Registra los endpoints AJAX (autenticados y visitantes).
     */
    public function register(): void
    {
        add_action('wp_ajax_bexp_subscribe', [$this, 'handle_subscribe']);
        add_action('wp_ajax_nopriv_bexp_subscribe', [$this, 'handle_subscribe']);
    }

    /**
     * Procesa la solicitud de suscripción vía AJAX.
     */
    public function handle_subscribe(): void
    {
        if (!check_ajax_referer('bexp_subscribe_nonce', 'nonce', false)) {
            wp_send_json_error(
                ['message' => __('Tu sesión de seguridad expiró. Recarga la página e inténtalo de nuevo.', 'boletin-express')],
                403
            );
        }

        // Protección anti-spam 1: Campo honeypot oculto.
        $honeypot = isset($_POST['bexp_website']) ? trim((string) wp_unslash($_POST['bexp_website'])) : '';
        if ($honeypot !== '') {
            wp_send_json_error(
                ['message' => __('No se pudo procesar tu solicitud.', 'boletin-express')],
                400
            );
        }

        // Protección anti-spam 2: Límite de peticiones por IP con transients.
        if ($this->is_rate_limited()) {
            wp_send_json_error(
                ['message' => __('Has realizado demasiados intentos. Por favor espera unos minutos e inténtalo nuevamente.', 'boletin-express')],
                429
            );
        }

        $raw_name = isset($_POST['name']) ? (string) wp_unslash($_POST['name']) : '';
        $raw_email = isset($_POST['email']) ? (string) wp_unslash($_POST['email']) : '';

        $name = trim(sanitize_text_field($raw_name));
        $email = strtolower(trim(sanitize_email($raw_email)));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            wp_send_json_error(
                ['message' => __('Por favor ingresa un nombre válido (entre 2 y 150 caracteres).', 'boletin-express')],
                422
            );
        }

        if ($email === '' || mb_strlen($email) > 190 || !is_email($email)) {
            wp_send_json_error(
                ['message' => __('Por favor ingresa un correo electrónico válido.', 'boletin-express')],
                422
            );
        }

        $double_opt_in = (bool) $this->options->get('double_opt_in', false);
        $existing = $this->subscribers->find_by_email($email);

        if ($existing !== null) {
            $this->handle_existing_subscriber($existing, $name, $double_opt_in);
            return;
        }

        $initial_status = $double_opt_in
            ? SubscriberRepository::STATUS_PENDING
            : SubscriberRepository::STATUS_ACTIVE;

        $token = $this->subscribers->generate_token();

        $subscriber_id = $this->subscribers->create(
            $name,
            $email,
            $initial_status,
            SubscriberRepository::SOURCE_FORM,
            $token
        );

        if ($subscriber_id <= 0) {
            wp_send_json_error(
                ['message' => __('No pudimos registrar tu suscripción en este momento. Inténtalo más tarde.', 'boletin-express')],
                500
            );
        }

        if ($double_opt_in) {
            $sent = $this->send_confirmation_email($name, $email, $token);
            if (!$sent) {
                wp_send_json_error(
                    ['message' => __('Te registramos, pero no pudimos enviar el correo de confirmación. Verifica la configuración de correo del sitio.', 'boletin-express')],
                    500
                );
            }

            wp_send_json_success(
                [
                    'status'  => 'pending',
                    'message' => __('¡Casi listo! Revisa tu bandeja de entrada y haz clic en el enlace para confirmar tu suscripción.', 'boletin-express'),
                ]
            );
        }

        wp_send_json_success(
            [
                'status'  => 'active',
                'message' => __('¡Gracias por suscribirte! Recibirás nuestras próximas publicaciones en tu correo.', 'boletin-express'),
            ]
        );
    }

    /**
     * Maneja intentos de suscripción de correos ya existentes en la tabla.
     */
    private function handle_existing_subscriber(object $subscriber, string $name, bool $double_opt_in): void
    {
        $subscriber_id = (int) $subscriber->id;
        $email = (string) $subscriber->email;
        $status = (string) $subscriber->status;

        if ($status === SubscriberRepository::STATUS_ACTIVE) {
            wp_send_json_success(
                [
                    'status'  => 'already_active',
                    'message' => __('Este correo ya está suscrito a nuestro boletín.', 'boletin-express'),
                ]
            );
        }

        $new_token = $this->subscribers->generate_token();

        if ($double_opt_in) {
            $this->subscribers->update(
                $subscriber_id,
                [
                    'name'   => $name,
                    'status' => SubscriberRepository::STATUS_PENDING,
                    'token'  => $new_token,
                ]
            );

            $sent = $this->send_confirmation_email($name, $email, $new_token);
            if (!$sent) {
                wp_send_json_error(
                    ['message' => __('No pudimos reenviar el correo de confirmación en este momento. Inténtalo más tarde.', 'boletin-express')],
                    500
                );
            }

            wp_send_json_success(
                [
                    'status'  => 'pending',
                    'message' => __('Te hemos enviado un nuevo correo de confirmación. Revisa tu bandeja de entrada.', 'boletin-express'),
                ]
            );
        }

        $this->subscribers->update(
            $subscriber_id,
            [
                'name'   => $name,
                'status' => SubscriberRepository::STATUS_ACTIVE,
                'token'  => $new_token,
            ]
        );

        wp_send_json_success(
            [
                'status'  => 'active',
                'message' => __('¡Bienvenido de nuevo! Tu suscripción al boletín está activa.', 'boletin-express'),
            ]
        );
    }

    /**
     * Envía el correo de confirmación para doble opt-in usando wp_mail().
     */
    private function send_confirmation_email(string $name, string $email, string $token): bool
    {
        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $accent = sanitize_hex_color((string) $this->options->get('accent_color', '#2563eb')) ?: '#2563eb';
        $confirm_url = add_query_arg(
            [
                'bexp_action' => 'confirm',
                'token'       => $token,
            ],
            home_url('/')
        );

        /* translators: %s: Nombre del sitio web. */
        $subject = sprintf(__('Confirma tu suscripción a %s', 'boletin-express'), $site_name);

        $safe_name = esc_html($name);
        $safe_site = esc_html($site_name);
        $safe_url = esc_url($confirm_url);
        $safe_accent = esc_attr($accent);

        $body = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
            . '<body style="margin:0;padding:0;background-color:#f4f6f8;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f6f8;padding:32px 16px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">'
            . '<tr><td style="background-color:' . $safe_accent . ';padding:24px 32px;color:#ffffff;font-size:20px;font-weight:700;">' . $safe_site . '</td></tr>'
            . '<tr><td style="padding:32px;color:#1f2937;font-size:16px;line-height:1.6;">'
            . '<p style="margin:0 0 16px;">' . sprintf(esc_html__('Hola %s,', 'boletin-express'), $safe_name) . '</p>'
            . '<p style="margin:0 0 24px;">' . sprintf(esc_html__('Gracias por suscribirte al boletín de %s. Para activar tu suscripción, haz clic en el siguiente botón:', 'boletin-express'), $safe_site) . '</p>'
            . '<p style="margin:0 0 24px;text-align:center;">'
            . '<a href="' . $safe_url . '" style="display:inline-block;background-color:' . $safe_accent . ';color:#ffffff;text-decoration:none;font-weight:600;padding:12px 28px;border-radius:6px;">'
            . esc_html__('Confirmar mi suscripción', 'boletin-express')
            . '</a></p>'
            . '<p style="margin:0;font-size:13px;color:#6b7280;">' . esc_html__('Si no solicitaste esta suscripción, puedes ignorar este mensaje con tranquilidad.', 'boletin-express') . '</p>'
            . '</td></tr></table></td></tr></table></body></html>';

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $sender_email = sanitize_email((string) $this->options->get('sender_email', ''));
        $sender_name = str_replace(["\r", "\n"], '', sanitize_text_field((string) $this->options->get('sender_name', $site_name)));

        if (is_email($sender_email)) {
            $headers[] = $sender_name !== ''
                ? sprintf('From: %s <%s>', $sender_name, $sender_email)
                : sprintf('From: %s', $sender_email);
        }

        return (bool) wp_mail($email, $subject, $body, $headers);
    }

    /**
     * Evalúa y actualiza el contador de límite de peticiones por IP.
     */
    private function is_rate_limited(): bool
    {
        $max_attempts = max(1, (int) $this->options->get('rate_limit_max_attempts', 5));
        $window_secs = max(60, (int) $this->options->get('rate_limit_window_secs', 600));

        $ip = $this->get_client_ip();
        $transient_key = 'bexp_rl_' . md5($ip);

        $attempts = (int) get_transient($transient_key);
        if ($attempts >= $max_attempts) {
            return true;
        }

        set_transient($transient_key, $attempts + 1, $window_secs);

        return false;
    }

    /**
     * Obtiene la IP del cliente de forma segura.
     */
    private function get_client_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';

        /**
         * Permite adaptar la detección de IP detrás de proxies confiables (ej. Cloudflare).
         *
         * @param string $ip Dirección IP detectada.
         */
        $filtered_ip = (string) apply_filters('bexp_client_ip', $ip);

        return filter_var($filtered_ip, FILTER_VALIDATE_IP) ? $filtered_ip : '0.0.0.0';
    }
}
