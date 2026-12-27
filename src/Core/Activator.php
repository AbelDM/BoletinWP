<?php
/**
 * Rutina de activación del plugin.
 *
 * @package BoletinExpress\Core
 */

declare(strict_types=1);

namespace BoletinExpress\Core;

use BoletinExpress\Automation\CronProcessor;
use BoletinExpress\Database\Schema;

defined('ABSPATH') || exit;

final class Activator
{
    /**
     * Ejecutado al activar el plugin.
     */
    public static function activate(): void
    {
        Schema::create_tables();
        update_option('bexp_db_version', BEXP_DB_VERSION, false);

        $options = new Options();
        $options->ensure_defaults();

        add_filter(
            'cron_schedules',
            static function (array $schedules) use ($options): array {
                $minutes = max(1, min(60, (int) $options->get('cron_interval_minutes', 5)));
                $schedules[CronProcessor::SCHEDULE_NAME] = [
                    'interval' => $minutes * MINUTE_IN_SECONDS,
                    'display'  => sprintf(__('Cada %d minutos (Boletín Express)', 'boletin-express'), $minutes),
                ];

                return $schedules;
            }
        );

        if (!wp_next_scheduled(CronProcessor::CRON_HOOK)) {
            wp_schedule_event(time() + 60, CronProcessor::SCHEDULE_NAME, CronProcessor::CRON_HOOK);
        }
    }
}
