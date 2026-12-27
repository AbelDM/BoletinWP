<?php
/**
 * Manejador de acciones públicas por token (?bexp_action=confirm|unsubscribe&token=XXX).
 *
 * @package BoletinExpress\Frontend
 */

declare(strict_types=1);

namespace BoletinExpress\Frontend;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\SubscriberRepository;

defined('ABSPATH') || exit;

final class ActionHandler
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
     * Engancha la intercepción de peticiones públicas en template_redirect.
     */
    public function register(): void
    {
        add_action('template_redirect', [$this, 'handle_request'], 5);
    }

    /**
     * Procesa confirmación de doble opt-in o desuscripción en 1 clic.
     */
    public function handle_request(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET['bexp_action'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $action = sanitize_key((string) wp_unslash($_GET['bexp_action']));
        if (!in_array($action, ['confirm', 'unsubscribe'], true)) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $token = isset($_GET['token']) ? sanitize_text_field((string) wp_unslash($_GET['token'])) : '';
        $subscriber = $this->subscribers->find_by_token($token);

        nocache_headers();

        if ($subscriber === null) {
            $this->render_status_page(
                __('Enlace inválido o expirado', 'boletin-express'),
                __('No pudimos encontrar una suscripción asociada a este enlace. Es posible que haya expirado o ya haya sido reemplazado.', 'boletin-express'),
                false,
                404
            );
            return;
        }

        if ($action === 'confirm') {
            $this->process_confirmation($subscriber);
            return;
        }

        $this->process_unsubscription($subscriber);
    }

    /**
     * Activa al suscriptor que confirma su correo.
     */
    private function process_confirmation(object $subscriber): void
    {
        $subscriber_id = (int) $subscriber->id;
        $status = (string) $subscriber->status;

        if ($status === SubscriberRepository::STATUS_ACTIVE) {
            $this->render_status_page(
                __('Suscripción ya confirmada', 'boletin-express'),
                __('Tu correo ya se encontraba activo en nuestro boletín. ¡Gracias por seguir con nosotros!', 'boletin-express'),
                true
            );
            return;
        }

        $this->subscribers->update_status($subscriber_id, SubscriberRepository::STATUS_ACTIVE);

        $this->render_status_page(
            __('¡Suscripción confirmada!', 'boletin-express'),
            __('Tu correo ha sido verificado correctamente. A partir de ahora recibirás nuestras nuevas publicaciones.', 'boletin-express'),
            true
        );
    }

    /**
     * Cancela la suscripción en 1 clic sin requerir inicio de sesión.
     */
    private function process_unsubscription(object $subscriber): void
    {
        $subscriber_id = (int) $subscriber->id;
        $status = (string) $subscriber->status;

        if ($status !== SubscriberRepository::STATUS_UNSUBSCRIBED) {
            $this->subscribers->update_status($subscriber_id, SubscriberRepository::STATUS_UNSUBSCRIBED);
        }

        $this->render_status_page(
            __('Suscripción cancelada', 'boletin-express'),
            __('Has sido dado de baja del boletín correctamente. Ya no recibirás nuevos correos de nuestras publicaciones.', 'boletin-express'),
            true
        );
    }

    /**
     * Renderiza una pantalla limpia y responsive de confirmación.
     */
    private function render_status_page(string $heading, string $message, bool $is_success, int $http_code = 200): void
    {
        status_header($http_code);
        header('Content-Type: text/html; charset=UTF-8');

        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $home_url = home_url('/');
        $accent = sanitize_hex_color((string) $this->options->get('accent_color', '#2563eb')) ?: '#2563eb';
        $badge_bg = $is_success ? '#ecfdf5' : '#fef2f2';
        $badge_color = $is_success ? '#047857' : '#b91c1c';
        $icon = $is_success ? '&#10003;' : '&#33;';

        echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head>';
        echo '<meta charset="UTF-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
        echo '<meta name="robots" content="noindex, nofollow">';
        echo '<title>' . esc_html($heading . ' — ' . $site_name) . '</title>';
        echo '<style>';
        echo 'body{margin:0;padding:24px;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#111827;box-sizing:border-box;}';
        echo '.bexp-status-card{width:100%;max-width:480px;background:#ffffff;border-radius:14px;padding:36px 28px;text-align:center;box-shadow:0 10px 25px rgba(15,23,42,0.08);border:1px solid #e5e7eb;}';
        echo '.bexp-status-icon{width:56px;height:56px;margin:0 auto 20px;border-radius:9999px;display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;background:' . esc_attr($badge_bg) . ';color:' . esc_attr($badge_color) . ';}';
        echo 'h1{margin:0 0 12px;font-size:22px;line-height:1.3;color:#111827;}';
        echo 'p{margin:0 0 28px;font-size:15px;line-height:1.6;color:#4b5563;}';
        echo '.bexp-home-btn{display:inline-block;padding:12px 24px;border-radius:8px;background:' . esc_attr($accent) . ';color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;}';
        echo '.bexp-home-btn:hover{opacity:0.92;}';
        echo '</style></head><body>';
        echo '<main class="bexp-status-card">';
        echo '<div class="bexp-status-icon" aria-hidden="true">' . $icon . '</div>';
        echo '<h1>' . esc_html($heading) . '</h1>';
        echo '<p>' . esc_html($message) . '</p>';
        echo '<a class="bexp-home-btn" href="' . esc_url($home_url) . '">' . sprintf(esc_html__('Volver a %s', 'boletin-express'), esc_html($site_name)) . '</a>';
        echo '</main></body></html>';
        exit;
    }
}
