<?php
/**
 * Plugin Name:       Boletin WP
 * Plugin URI:        https://github.com/AbelDM/BoletinWP
 * Description:       Constructor Visual de Formularios Drag & Drop + Boletín Automático de Entradas con cola WP-Cron e importación/exportación CSV, JSON y TXT.
 * Version:           2.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * Text Domain:       boletin-wp
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Evita error fatal si existe una copia anterior activa en wp-content/plugins/.
if (defined('BEXP_VERSION')) {
    return;
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

define('BEXP_VERSION', '2.0.1');
define('BEXP_DB_VERSION', '2.0.0');
define('BEXP_PLUGIN_FILE', __FILE__);
define('BEXP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BEXP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BEXP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('BEXP_SUPPORT_WHATSAPP', '+51 994447715');
define('BEXP_UPDATE_INFO_URL', 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/boletin-wp/info.json');

require_once BEXP_PLUGIN_DIR . 'src/Autoloader.php';

\BoletinExpress\Autoloader::register();

register_activation_hook(BEXP_PLUGIN_FILE, [\BoletinExpress\Core\Activator::class, 'activate']);
register_deactivation_hook(BEXP_PLUGIN_FILE, [\BoletinExpress\Core\Deactivator::class, 'deactivate']);

add_action(
    'plugins_loaded',
    static function (): void {
        \BoletinExpress\Plugin::instance()->init();
    }
);
