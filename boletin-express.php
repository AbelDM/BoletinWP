<?php
/**
 * Plugin Name:       Boletín Express
 * Plugin URI:        https://github.com/AbelDM/BoletinWP
 * Description:       Sistema ligero, seguro y autónomo de suscripción por correo y envío automático de nuevas entradas mediante cola WP-Cron.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * Text Domain:       boletin-express
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('BEXP_VERSION', '1.1.0');
define('BEXP_DB_VERSION', '1.0.0');
define('BEXP_PLUGIN_FILE', __FILE__);
define('BEXP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BEXP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BEXP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('BEXP_SUPPORT_WHATSAPP', '+51 994447715');
define('BEXP_UPDATE_INFO_URL', 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/boletin-express/info.json');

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
