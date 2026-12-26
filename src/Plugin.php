<?php
/**
 * Orquestador principal del plugin Boletín Express.
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

namespace BoletinExpress;

use BoletinExpress\Core\Options;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Database\Schema;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Frontend\ActionHandler;
use BoletinExpress\Frontend\AjaxHandler;
use BoletinExpress\Frontend\Block;
use BoletinExpress\Frontend\Shortcode;
use BoletinExpress\Updater\GitHubUpdater;

defined('ABSPATH') || exit;

final class Plugin
{
    private static ?self $instance = null;

    private bool $initialized = false;

    private Options $options;

    private SubscriberRepository $subscribers;

    private QueueRepository $queue;

    private function __construct()
    {
        $this->options = new Options();
        $this->subscribers = new SubscriberRepository();
        $this->queue = new QueueRepository();
    }

    /**
     * Retorna la instancia única del plugin.
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Inicializa todos los módulos del plugin.
     */
    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;

        $this->load_textdomain();
        $this->maybe_upgrade_database();

        $shortcode = new Shortcode($this->options);
        $shortcode->register();

        $block = new Block($shortcode);
        $block->register();

        $ajax_handler = new AjaxHandler($this->options, $this->subscribers);
        $ajax_handler->register();

        $action_handler = new ActionHandler($this->options, $this->subscribers);
        $action_handler->register();

        $updater = new GitHubUpdater();
        $updater->register();
    }

    /**
     * Carga archivos de traducción.
     */
    private function load_textdomain(): void
    {
        load_plugin_textdomain(
            'boletin-express',
            false,
            dirname(BEXP_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Verifica si el esquema de base de datos requiere actualización.
     */
    private function maybe_upgrade_database(): void
    {
        $installed_version = (string) get_option('bexp_db_version', '');

        if ($installed_version !== BEXP_DB_VERSION) {
            Schema::create_tables();
            update_option('bexp_db_version', BEXP_DB_VERSION, false);
        }
    }

    public function options(): Options
    {
        return $this->options;
    }

    public function subscribers(): SubscriberRepository
    {
        return $this->subscribers;
    }

    public function queue(): QueueRepository
    {
        return $this->queue;
    }
}
