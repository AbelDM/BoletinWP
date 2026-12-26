<?php
/**
 * Rutina de activación del plugin.
 *
 * @package BoletinExpress\Core
 */

declare(strict_types=1);

namespace BoletinExpress\Core;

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
    }
}
