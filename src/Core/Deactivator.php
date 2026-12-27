<?php
/**
 * Rutina de desactivación del plugin.
 *
 * @package BoletinExpress\Core
 */

declare(strict_types=1);

namespace BoletinExpress\Core;

defined('ABSPATH') || exit;

final class Deactivator
{
    /**
     * Ejecutado al desactivar el plugin.
     */
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('bexp_process_email_queue');
        wp_clear_scheduled_hook('bexp_check_monthly_digest');
    }
}
