<?php
/**
 * Orquestador principal del plugin Boletín Express.
 *
 * @package BoletinExpress
 */

declare(strict_types=1);

namespace BoletinExpress;

use BoletinExpress\Admin\AdminPage;
use BoletinExpress\Admin\ImportExportService;
use BoletinExpress\Admin\NewsletterDesignerAjax;
use BoletinExpress\Admin\PostMetabox;
use BoletinExpress\Automation\CronProcessor;
use BoletinExpress\Automation\MonthlyDigest;
use BoletinExpress\Automation\PostPublisher;
use BoletinExpress\Core\Options;
use BoletinExpress\Database\EntryRepository;
use BoletinExpress\Database\FormRepository;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Database\Schema;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Forms\BuilderAjax;
use BoletinExpress\Forms\FormRenderer;
use BoletinExpress\Forms\FormSubmissionHandler;
use BoletinExpress\Frontend\ActionHandler;
use BoletinExpress\Frontend\AjaxHandler;
use BoletinExpress\Frontend\Block;
use BoletinExpress\Frontend\Shortcode;
use BoletinExpress\Mail\EmailTemplate;
use BoletinExpress\Mail\Mailer;
use BoletinExpress\Updater\GitHubUpdater;

defined('ABSPATH') || exit;

final class Plugin
{
    private static ?self $instance = null;

    private bool $initialized = false;

    private Options $options;

    private SubscriberRepository $subscribers;

    private QueueRepository $queue;

    private FormRepository $forms;

    private EntryRepository $entries;

    private EmailTemplate $email_template;

    private Mailer $mailer;

    private CronProcessor $cron_processor;

    private MonthlyDigest $monthly_digest;

    private function __construct()
    {
        $this->options = new Options();
        $this->subscribers = new SubscriberRepository();
        $this->queue = new QueueRepository();
        $this->forms = new FormRepository();
        $this->entries = new EntryRepository();
        $this->email_template = new EmailTemplate($this->options);
        $this->mailer = new Mailer($this->options, $this->email_template);
        $this->cron_processor = new CronProcessor($this->options, $this->queue, $this->mailer);
        $this->monthly_digest = new MonthlyDigest(
            $this->options,
            $this->queue,
            $this->email_template,
            $this->mailer,
            $this->cron_processor
        );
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

        $form_renderer = new FormRenderer($this->forms);
        $form_renderer->register();

        $form_submission = new FormSubmissionHandler($this->forms, $this->entries, $this->subscribers, $this->mailer);
        $form_submission->register();

        $block = new Block($shortcode);
        $block->register();

        $ajax_handler = new AjaxHandler($this->options, $this->subscribers);
        $ajax_handler->register();

        $action_handler = new ActionHandler($this->options, $this->subscribers);
        $action_handler->register();

        $this->cron_processor->register();
        $this->monthly_digest->register();

        $post_publisher = new PostPublisher($this->options, $this->queue, $this->cron_processor);
        $post_publisher->register();

        $updater = new GitHubUpdater();
        $updater->register();

        if (is_admin()) {
            $post_metabox = new PostMetabox($this->options, $this->subscribers, $this->queue, $this->mailer);
            $post_metabox->register();

            $import_export = new ImportExportService($this->subscribers);
            $import_export->register();

            $builder_ajax = new BuilderAjax($this->forms, $this->entries);
            $builder_ajax->register();

            $designer_ajax = new NewsletterDesignerAjax($this->options, $this->email_template, $this->mailer);
            $designer_ajax->register();

            $admin_page = new AdminPage(
                $this->options,
                $this->subscribers,
                $this->queue,
                $this->cron_processor,
                $import_export,
                $updater,
                $this->forms,
                $this->entries,
                $this->email_template,
                $this->monthly_digest
            );
            $admin_page->register();
        }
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

    public function mailer(): Mailer
    {
        return $this->mailer;
    }

    public function cron_processor(): CronProcessor
    {
        return $this->cron_processor;
    }
}
