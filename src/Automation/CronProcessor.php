<?php
/**
 * Procesador de cola de correos por lotes mediante WP-Cron.
 *
 * @package BoletinExpress\Automation
 */

declare(strict_types=1);

namespace BoletinExpress\Automation;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Mail\Mailer;

defined('ABSPATH') || exit;

final class CronProcessor
{
    public const CRON_HOOK = 'bexp_process_email_queue';
    public const SCHEDULE_NAME = 'bexp_queue_interval';
    private const LOCK_TRANSIENT = 'bexp_queue_processing_lock';

    private Options $options;
    private QueueRepository $queue;
    private Mailer $mailer;

    public function __construct(
        Options $options,
        QueueRepository $queue,
        Mailer $mailer
    ) {
        $this->options = $options;
        $this->queue = $queue;
        $this->mailer = $mailer;
    }

    /**
     * Registra el intervalo personalizado y el callback de WP-Cron.
     */
    public function register(): void
    {
        add_filter('cron_schedules', [$this, 'add_cron_schedule']);
        add_action(self::CRON_HOOK, [$this, 'process_batch']);
        add_action('init', [$this, 'ensure_scheduled']);
    }

    /**
     * Añade el intervalo configurable (por defecto cada 5 minutos) a WP-Cron.
     *
     * @param array<string, array{interval: int, display: string}> $schedules Intervalos existentes.
     * @return array<string, array{interval: int, display: string}>
     */
    public function add_cron_schedule(array $schedules): array
    {
        $minutes = max(1, min(60, (int) $this->options->get('cron_interval_minutes', 5)));

        $schedules[self::SCHEDULE_NAME] = [
            'interval' => $minutes * MINUTE_IN_SECONDS,
            'display'  => sprintf(
                /* translators: %d: Cantidad de minutos del intervalo. */
                __('Cada %d minutos (Boletin WP)', 'boletin-express'),
                $minutes
            ),
        ];

        return $schedules;
    }

    /**
     * Garantiza que el evento programado exista en WP-Cron.
     */
    public function ensure_scheduled(): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 60, self::SCHEDULE_NAME, self::CRON_HOOK);
        }
    }

    /**
     * Reprograma el evento WP-Cron (útil al modificar el intervalo desde Ajustes).
     */
    public function reschedule(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_schedule_event(time() + 60, self::SCHEDULE_NAME, self::CRON_HOOK);
    }

    /**
     * Procesa un lote de correos pendientes de la tabla bexp_queue.
     *
     * @return array{processed: int, sent: int, failed: int, skipped: int}
     */
    public function process_batch(): array
    {
        $summary = [
            'processed' => 0,
            'sent'      => 0,
            'failed'    => 0,
            'skipped'   => 0,
        ];

        // Evita ejecuciones paralelas duplicadas.
        if (get_transient(self::LOCK_TRANSIENT) !== false) {
            return $summary;
        }

        set_transient(self::LOCK_TRANSIENT, (string) time(), 240);

        try {
            $batch_size = max(1, min(100, (int) $this->options->get('batch_size', 15)));
            $items = $this->queue->fetch_pending_batch($batch_size);

            if ($items === []) {
                return $summary;
            }

            $posts_cache = [];

            foreach ($items as $item) {
                $summary['processed']++;

                $queue_id = (int) $item->id;
                $post_id = (int) $item->post_id;
                $subscriber_status = (string) ($item->subscriber_status ?? '');

                // Si el suscriptor canceló su suscripción mientras estaba en cola, se omite y limpia.
                if ($subscriber_status !== SubscriberRepository::STATUS_ACTIVE) {
                    $this->queue->delete_item($queue_id);
                    $summary['skipped']++;
                    continue;
                }

                // Soporte para envíos de Resumen Mensual (Monthly Digest).
                if (MonthlyDigest::is_digest_post_id($post_id)) {
                    $payload = get_option('bexp_digest_payload_' . $post_id, null);
                    if (!is_array($payload) || empty($payload['items'])) {
                        $this->queue->mark_failed($queue_id, __('Los datos del resumen mensual ya no están disponibles.', 'boletin-express'));
                        $summary['failed']++;
                        continue;
                    }

                    $result = $this->mailer->send_monthly_digest_to_subscriber(
                        is_array($payload['items']) ? $payload['items'] : [],
                        (string) ($payload['month_label'] ?? MonthlyDigest::format_ym_from_id($post_id)),
                        (string) ($payload['subject'] ?? __('Resumen mensual', 'boletin-express')),
                        (string) ($item->subscriber_name ?? ''),
                        (string) ($item->subscriber_email ?? ''),
                        (string) ($item->subscriber_token ?? '')
                    );

                    if ($result['success']) {
                        $this->queue->mark_sent($queue_id);
                        $summary['sent']++;
                    } else {
                        $this->queue->mark_failed($queue_id, $result['error']);
                        $summary['failed']++;
                    }
                    continue;
                }

                if (!array_key_exists($post_id, $posts_cache)) {
                    $post = get_post($post_id);
                    $posts_cache[$post_id] = ($post instanceof \WP_Post && $post->post_status === 'publish') ? $post : null;
                }

                $post = $posts_cache[$post_id];
                if ($post === null) {
                    $this->queue->mark_failed($queue_id, __('La entrada ya no existe o dejó de estar publicada.', 'boletin-express'));
                    $summary['failed']++;
                    continue;
                }

                $result = $this->mailer->send_post_to_subscriber(
                    $post,
                    (string) ($item->subscriber_name ?? ''),
                    (string) ($item->subscriber_email ?? ''),
                    (string) ($item->subscriber_token ?? ''),
                    false
                );

                if ($result['success']) {
                    $this->queue->mark_sent($queue_id);
                    $summary['sent']++;
                } else {
                    $this->queue->mark_failed($queue_id, $result['error']);
                    $summary['failed']++;
                }
            }
        } finally {
            delete_transient(self::LOCK_TRANSIENT);
        }

        /**
         * Se dispara al finalizar el procesamiento de un lote de correos.
         *
         * @param array{processed: int, sent: int, failed: int, skipped: int} $summary Resumen del lote.
         */
        do_action('bexp_queue_batch_processed', $summary);

        return $summary;
    }
}
