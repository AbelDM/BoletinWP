<?php
/**
 * Autoloader PSR-4 nativo sin dependencia de Composer.
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

namespace BoletinExpress;

defined('ABSPATH') || exit;

final class Autoloader
{
    private const PREFIX = 'BoletinExpress\\';

    /**
     * Registra el autoloader en SPL.
     */
    public static function register(): void
    {
        spl_autoload_register([self::class, 'load']);
    }

    /**
     * Carga la clase correspondiente al namespace BoletinExpress\.
     *
     * @param string $class Nombre completo de la clase.
     */
    public static function load(string $class): void
    {
        $prefix_len = strlen(self::PREFIX);

        if (strncmp(self::PREFIX, $class, $prefix_len) !== 0) {
            return;
        }

        $relative_class = substr($class, $prefix_len);
        $file = BEXP_PLUGIN_DIR . 'src/' . str_replace('\\', '/', $relative_class) . '.php';

        if (is_readable($file)) {
            require_once $file;
        }
    }
}
