<?php
/**
 * Motor de Recopilación y Resumen Mensual Automático (Monthly Digest) vía WP-Cron.
 *
 * @package BoletinExpress\Automation
 */

declare(strict_types=1);

namespace BoletinExpress\Automation;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Mail\EmailTemplate;
use BoletinExpress\Mail\Mailer;

defined('ABSPATH') || exit;

final class MonthlyDigest
{
    public const CRON_HOOK = 'bexp_check_monthly_digest';
    public const DIGEST_ID_OFFSET = 900000000;

    private Options $options;
    private QueueRepository $queue;
    private EmailTemplate $template;
    private Mailer $mailer;
    private CronProcessor $cron;

    public function __construct(
        Options $options,
        QueueRepository $queue,
        EmailTemplate $template,
        Mailer $mailer,
        CronProcessor $cron
    ) {
        $this->options = $options;
        $this->queue = $queue;
        $this->template = $template;
        $this->mailer = $mailer;
        $this->cron = $cron;
    }

    /**
     * Registra la comprobación diaria del resumen mensual en WP-Cron.
     */
    public function register(): void
    {
        add_action(self::CRON_HOOK, [$this, 'maybe_enqueue_previous_month']);
        add_action('init', [$this, 'ensure_scheduled']);
    }

    /**
     * Garantiza que el evento diario esté programado en WP-Cron.
     */
    public function ensure_scheduled(): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 300, 'daily', self::CRON_HOOK);
        }
    }

    /**
     * Determina si un post_id de la cola corresponde a un Resumen Mensual.
     */
    public static function is_digest_post_id(int $post_id): bool
    {
        return $post_id >= self::DIGEST_ID_OFFSET;
    }

    /**
     * Convierte (año, mes) en un identificador numérico único para la tabla bexp_queue.
     */
    public static function make_synthetic_id(int $year, int $month): int
    {
        return self::DIGEST_ID_OFFSET + ($year * 100) + $month;
    }

    /**
     * Convierte un synthetic_id en clave legible YYYY-MM.
     */
    public static function format_ym_from_id(int $post_id): string
    {
        $ym = max(0, $post_id - self::DIGEST_ID_OFFSET);
        $year = intdiv($ym, 100);
        $month = $ym % 100;

        return sprintf('%04d-%02d', $year, $month);
    }

    /**
     * Comprueba diariamente si corresponde encolar la recopilación del mes anterior.
     */
    public function maybe_enqueue_previous_month(): void
    {
        if (empty($this->options->get('monthly_digest_enabled', false))) {
            return;
        }

        $target_day = max(1, min(28, (int) $this->options->get('monthly_digest_day', 1)));
        $now_ts = (int) current_time('timestamp');
        $current_day = (int) gmdate('j', $now_ts);

        if ($current_day < $target_day) {
            return;
        }

        $prev_ts = strtotime('first day of last month', $now_ts);
        if ($prev_ts === false) {
            return;
        }

        $year = (int) gmdate('Y', $prev_ts);
        $month = (int) gmdate('n', $prev_ts);
        $ym_key = sprintf('%04d-%02d', $year, $month);

        $last_sent = (string) $this->options->get('monthly_digest_last_sent', '');
        if ($last_sent === $ym_key) {
            return;
        }

        $this->enqueue_digest($year, $month, false);
    }

    /**
     * Recopila todo lo publicado en el mes indicado y encola el resumen para todos los suscriptores activos.
     *
     * @return array{success: bool, message: string, enqueued: int, items_count: int}
     */
    public function enqueue_digest(int $year, int $month, bool $force = false): array
    {
        $items = $this->collect_items_for_month($year, $month);
        $month_label = $this->format_month_label($year, $month);
        $ym_key = sprintf('%04d-%02d', $year, $month);

        if ($items === []) {
            return [
                'success'     => false,
                'message'     => sprintf(__('No hay publicaciones registradas en %s para recopilar.', 'boletin-express'), $month_label),
                'enqueued'    => 0,
                'items_count' => 0,
            ];
        }

        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $subject_tpl = (string) $this->options->get('monthly_digest_subject', __('Resumen mensual de {mes} — {sitio}', 'boletin-express'));
        $subject = strtr($subject_tpl, ['{mes}' => $month_label, '{sitio}' => $site_name]);

        $synthetic_id = self::make_synthetic_id($year, $month);

        update_option(
            'bexp_digest_payload_' . $synthetic_id,
            [
                'ym'          => $ym_key,
                'month_label' => $month_label,
                'subject'     => $subject,
                'items'       => $items,
                'created_at'  => current_time('mysql'),
            ],
            false
        );

        $enqueued = $this->queue->enqueue_post_for_active_subscribers($synthetic_id);

        if (!$force) {
            $this->options->update(['monthly_digest_last_sent' => $ym_key]);
        }

        if ($enqueued > 0) {
            $this->cron->ensure_scheduled();
        }

        return [
            'success'     => true,
            'message'     => sprintf(
                /* translators: 1: Mes, 2: Cantidad de publicaciones, 3: Cantidad de suscriptores encolados. */
                __('Resumen mensual de %1$s (%2$d publicaciones) encolado para %3$d suscriptores activos.', 'boletin-express'),
                $month_label,
                count($items),
                $enqueued
            ),
            'enqueued'    => $enqueued,
            'items_count' => count($items),
        ];
    }

    /**
     * Envía un correo de prueba del resumen mensual al correo indicado.
     *
     * @return array{success: bool, message: string}
     */
    public function send_test_digest(string $to_email, int $year, int $month): array
    {
        $email = sanitize_email($to_email);
        if (!is_email($email)) {
            return ['success' => false, 'message' => __('Correo de destino inválido.', 'boletin-express')];
        }

        $items = $this->collect_items_for_month($year, $month);
        $month_label = $this->format_month_label($year, $month);

        if ($items === []) {
            return [
                'success' => false,
                'message' => sprintf(__('No se encontraron publicaciones en %s para enviar prueba.', 'boletin-express'), $month_label),
            ];
        }

        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $subject_tpl = (string) $this->options->get('monthly_digest_subject', __('Resumen mensual de {mes} — {sitio}', 'boletin-express'));
        $subject = '[PRUEBA] ' . strtr($subject_tpl, ['{mes}' => $month_label, '{sitio}' => $site_name]);

        $unsubscribe_url = add_query_arg(['bexp_action' => 'unsubscribe', 'token' => str_repeat('0', 64)], home_url('/'));
        $html = $this->template->render_monthly_digest_email($items, $month_label, 'Administrador', $unsubscribe_url, true);

        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $sender_email = sanitize_email((string) $this->options->get('sender_email', ''));
        $sender_name = str_replace(["\r", "\n"], '', sanitize_text_field((string) $this->options->get('sender_name', $site_name)));
        if (is_email($sender_email)) {
            $headers[] = $sender_name !== ''
                ? sprintf('From: %s <%s>', $sender_name, $sender_email)
                : sprintf('From: %s', $sender_email);
        }

        $res = $this->mailer->dispatch($email, $subject, $html, $headers);
        if (!$res['success']) {
            return ['success' => false, 'message' => sprintf(__('Error al enviar prueba: %s', 'boletin-express'), $res['error'])];
        }

        return [
            'success' => true,
            'message' => sprintf(__('Prueba del resumen mensual (%1$s, %2$d publicaciones) enviada a %3$s.', 'boletin-express'), $month_label, count($items), $email),
        ];
    }

    /**
     * Recopila las publicaciones publicadas durante un mes específico en todos los CPTs habilitados.
     *
     * @return list<array<string, string>>
     */
    public function collect_items_for_month(int $year, int $month): array
    {
        $post_types = PostPublisher::resolve_enabled_post_types($this->options);
        $max_items = max(5, min(50, (int) $this->options->get('monthly_digest_max_items', 20)));

        $posts = get_posts([
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => $max_items,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'date_query'     => [
                [
                    'year'  => $year,
                    'month' => $month,
                ],
            ],
        ]);

        $items = [];
        foreach ($posts as $post) {
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $pto = get_post_type_object($post->post_type);
            $type_label = ($pto && !empty($pto->labels->singular_name)) ? (string) $pto->labels->singular_name : $post->post_type;
            $raw_excerpt = trim((string) $post->post_excerpt) !== '' ? (string) $post->post_excerpt : strip_shortcodes((string) $post->post_content);
            $excerpt = wp_trim_words(wp_strip_all_tags($raw_excerpt, true), 22, '...');
            $thumb = has_post_thumbnail($post->ID) ? (string) get_the_post_thumbnail_url($post->ID, 'medium') : '';

            $items[] = [
                'type_label' => $type_label,
                'title'      => wp_specialchars_decode(get_the_title($post), ENT_QUOTES),
                'url'        => (string) get_permalink($post),
                'excerpt'    => $excerpt,
                'image'      => $thumb,
                'date'       => get_the_date('', $post) ?: '',
            ];
        }

        /**
         * Permite que plugins con tablas SQL propias (ej. Biblioteca o Podcast sin CPT)
         * agreguen elementos a la recopilación mensual.
         *
         * @param list<array<string, string>> $items Lista de ítems recopilados.
         * @param int                         $year  Año recopilado.
         * @param int                         $month Mes recopilado (1-12).
         */
        $items = apply_filters('bexp_digest_extra_items', $items, $year, $month);

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * Formatea el nombre del mes y año en español (ej. "noviembre 2026").
     */
    private function format_month_label(int $year, int $month): string
    {
        $ts = gmmktime(12, 0, 0, $month, 1, $year);

        return $ts !== false ? wp_date('F Y', $ts) : sprintf('%04d-%02d', $year, $month);
    }
}
