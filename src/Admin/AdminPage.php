<?php
/**
 * Panel de administración principal de Boletín Express con sistema de pestañas.
 *
 * @package BoletinExpress\Admin
 */

declare(strict_types=1);

namespace BoletinExpress\Admin;

use BoletinExpress\Admin\Views\EntriesTab;
use BoletinExpress\Admin\Views\FormsTab;
use BoletinExpress\Admin\Views\ImportExportTab;
use BoletinExpress\Admin\Views\NewsletterDesignerTab;
use BoletinExpress\Admin\Views\QueueTab;
use BoletinExpress\Admin\Views\SettingsTab;
use BoletinExpress\Admin\Views\SubscribersTab;
use BoletinExpress\Admin\Views\UpdatesTab;
use BoletinExpress\Automation\CronProcessor;
use BoletinExpress\Automation\MonthlyDigest;
use BoletinExpress\Core\Options;
use BoletinExpress\Database\EntryRepository;
use BoletinExpress\Database\FormRepository;
use BoletinExpress\Database\QueueRepository;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Forms\FieldRegistry;
use BoletinExpress\Forms\TemplateLibrary;
use BoletinExpress\Mail\EmailTemplate;
use BoletinExpress\Updater\GitHubUpdater;

defined('ABSPATH') || exit;

final class AdminPage
{
    public const MENU_SLUG = 'boletin-express';

    /** @var list<string> */
    private const TABS = ['forms', 'entries', 'newsletter-designer', 'subscribers', 'import-export', 'queue', 'settings', 'updates'];

    private Options $options;
    private SubscriberRepository $subscribers;
    private QueueRepository $queue;
    private CronProcessor $cron;
    private ImportExportService $import_export;
    private GitHubUpdater $updater;
    private FormRepository $forms;
    private EntryRepository $entries;
    private EmailTemplate $email_template;
    private MonthlyDigest $monthly_digest;

    public function __construct(
        Options $options,
        SubscriberRepository $subscribers,
        QueueRepository $queue,
        CronProcessor $cron,
        ImportExportService $import_export,
        GitHubUpdater $updater,
        FormRepository $forms,
        EntryRepository $entries,
        EmailTemplate $email_template,
        MonthlyDigest $monthly_digest
    ) {
        $this->options = $options;
        $this->subscribers = $subscribers;
        $this->queue = $queue;
        $this->cron = $cron;
        $this->import_export = $import_export;
        $this->updater = $updater;
        $this->forms = $forms;
        $this->entries = $entries;
        $this->email_template = $email_template;
        $this->monthly_digest = $monthly_digest;
    }

    /**
     * Registra el menú de administración, assets y manejadores de acciones POST.
     */
    public function register(): void
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_init', [$this, 'handle_actions']);
    }

    /**
     * Registra el menú principal "Boletin WP" con ícono SVG propio.
     */
    public function add_menu(): void
    {
        $menu_icon = 'dashicons-email-alt2';
        $svg_path = BEXP_PLUGIN_DIR . 'assets/images/menu-icon.svg';
        if (is_readable($svg_path)) {
            $svg = file_get_contents($svg_path);
            if (is_string($svg) && $svg !== '') {
                $menu_icon = 'data:image/svg+xml;base64,' . base64_encode($svg);
            }
        }

        add_menu_page(
            __('Boletin WP', 'boletin-express'),
            __('Boletin WP', 'boletin-express'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_page'],
            $menu_icon,
            58
        );
    }

    /**
     * Encola estilos y scripts solo en las pantallas de Boletín Express.
     */
    public function enqueue_assets(string $hook_suffix): void
    {
        if ($hook_suffix !== 'toplevel_page_' . self::MENU_SLUG) {
            return;
        }

        wp_enqueue_style(
            'bexp-admin',
            BEXP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            BEXP_VERSION
        );

        wp_enqueue_script(
            'bexp-admin',
            BEXP_PLUGIN_URL . 'assets/js/admin.js',
            [],
            BEXP_VERSION,
            true
        );

        wp_enqueue_style(
            'bexp-builder',
            BEXP_PLUGIN_URL . 'assets/css/builder.css',
            ['bexp-admin'],
            BEXP_VERSION
        );

        wp_enqueue_script(
            'bexp-builder',
            BEXP_PLUGIN_URL . 'assets/js/builder.js',
            [],
            BEXP_VERSION,
            true
        );

        wp_enqueue_script(
            'bexp-newsletter-designer',
            BEXP_PLUGIN_URL . 'assets/js/newsletter-designer.js',
            [],
            BEXP_VERSION,
            true
        );
    }

    /**
     * Procesa todas las acciones POST del panel con verificación estricta de permisos y nonces.
     */
    public function handle_actions(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (empty($_POST['bexp_admin_action'])) {
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para realizar esta acción.', 'boletin-express'), 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $action = sanitize_key((string) wp_unslash($_POST['bexp_admin_action']));

        switch ($action) {
            case 'add_subscriber':
                $this->action_add_subscriber();
                break;
            case 'quick_status':
                $this->action_quick_status();
                break;
            case 'delete_subscriber':
                $this->action_delete_subscriber();
                break;
            case 'bulk_subscribers':
                $this->action_bulk_subscribers();
                break;
            case 'upload_csv':
                $this->action_upload_csv();
                break;
            case 'commit_csv':
                $this->action_commit_csv();
                break;
            case 'cancel_csv':
                $this->action_cancel_csv();
                break;
            case 'import_paste':
                $this->action_import_paste();
                break;
            case 'process_queue_now':
                $this->action_process_queue_now();
                break;
            case 'retry_failed':
                $this->action_retry_failed();
                break;
            case 'clear_queue':
                $this->action_clear_queue();
                break;
            case 'save_settings':
                $this->action_save_settings();
                break;
            case 'save_email_design':
                $this->action_save_email_design();
                break;
            case 'send_digest_test':
                $this->action_monthly_digest(true);
                break;
            case 'enqueue_digest_now':
                $this->action_monthly_digest(false);
                break;
            case 'check_updates':
                $this->action_check_updates();
                break;
            case 'create_from_template':
                $this->action_create_from_template();
                break;
            case 'duplicate_form':
                $this->action_duplicate_form();
                break;
            case 'delete_form':
                $this->action_delete_form();
                break;
            case 'toggle_star_entry':
                $this->action_toggle_star_entry();
                break;
            case 'delete_entry':
                $this->action_delete_entry();
                break;
            case 'add_entry_note':
                $this->action_add_entry_note();
                break;
        }
    }

    /**
     * Renderiza la página principal del panel con navegación por pestañas.
     */
    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para acceder a esta página.', 'boletin-express'), 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = isset($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : 'forms';
        if (!in_array($active_tab, self::TABS, true)) {
            $active_tab = 'forms';
        }

        $tabs = [
            'forms'               => __('Formularios', 'boletin-express'),
            'entries'             => __('Entradas y Encuestas', 'boletin-express'),
            'newsletter-designer' => __('Diseñador de Boletín', 'boletin-express'),
            'subscribers'         => __('Suscriptores', 'boletin-express'),
            'import-export'       => __('Importar / Exportar', 'boletin-express'),
            'queue'               => __('Cola de envíos', 'boletin-express'),
            'settings'            => __('Configuración', 'boletin-express'),
            'updates'             => __('Actualizaciones', 'boletin-express'),
        ];

        $notice = $this->consume_notice();
        $import_summary = $this->consume_import_summary();
        ?>
        <div class="wrap bexp-admin-wrap">
            <div class="bexp-admin-header">
                <div>
                    <h1 class="bexp-admin-title">
                        <img src="<?php echo esc_url(BEXP_PLUGIN_URL . 'assets/images/icon.svg'); ?>" alt="" class="bexp-brand-icon" width="32" height="32" />
                        <?php esc_html_e('Boletin WP', 'boletin-express'); ?>
                        <span class="bexp-version-pill">v<?php echo esc_html(BEXP_VERSION); ?></span>
                    </h1>
                    <p class="bexp-admin-subtitle">
                        <?php esc_html_e('Gestión de suscriptores, automatización de envíos por lotes e importación/exportación.', 'boletin-express'); ?>
                    </p>
                </div>
                <div class="bexp-admin-support">
                    <a href="https://wa.me/51994447715" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                        <?php echo esc_html(sprintf(__('Soporte WhatsApp: %s', 'boletin-express'), BEXP_SUPPORT_WHATSAPP)); ?>
                    </a>
                </div>
            </div>

            <nav class="nav-tab-wrapper bexp-nav-tabs" aria-label="<?php esc_attr_e('Pestañas de Boletin WP', 'boletin-express'); ?>">
                <?php foreach ($tabs as $slug => $label) : ?>
                    <a
                        href="<?php echo esc_url($this->tab_url($slug)); ?>"
                        class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>"
                    >
                        <?php echo esc_html($label); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if ($notice !== null) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible bexp-notice">
                    <p><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endif; ?>

            <div class="bexp-tab-content">
                <?php
                switch ($active_tab) {
                    case 'entries':
                        (new EntriesTab($this->forms, $this->entries))->render();
                        break;
                    case 'newsletter-designer':
                        (new NewsletterDesignerTab($this->options, $this->email_template))->render();
                        break;
                    case 'subscribers':
                        (new SubscribersTab($this->subscribers))->render();
                        break;
                    case 'import-export':
                        (new ImportExportTab($this->subscribers, $this->import_export))->render($import_summary);
                        break;
                    case 'queue':
                        (new QueueTab($this->queue))->render();
                        break;
                    case 'settings':
                        (new SettingsTab($this->options))->render();
                        break;
                    case 'updates':
                        (new UpdatesTab($this->updater))->render();
                        break;
                    default:
                        (new FormsTab($this->forms))->render();
                        break;
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Genera una URL limpia hacia una pestaña del panel.
     *
     * @param array<string, string|int> $extra Parámetros adicionales.
     */
    public function tab_url(string $tab, array $extra = []): string
    {
        return add_query_arg(
            array_merge(
                [
                    'page' => self::MENU_SLUG,
                    'tab'  => $tab,
                ],
                $extra
            ),
            admin_url('admin.php')
        );
    }

    private function action_add_subscriber(): void
    {
        check_admin_referer('bexp_add_subscriber_nonce', 'bexp_nonce');

        $name = isset($_POST['name']) ? sanitize_text_field((string) wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? strtolower(trim(sanitize_email((string) wp_unslash($_POST['email'])))) : '';
        $status = isset($_POST['status']) ? sanitize_key((string) wp_unslash($_POST['status'])) : SubscriberRepository::STATUS_ACTIVE;

        if (!is_email($email)) {
            $this->redirect_with_notice('subscribers', 'error', __('Ingresa un correo electrónico válido.', 'boletin-express'));
        }

        if ($this->subscribers->find_by_email($email) !== null) {
            $this->redirect_with_notice('subscribers', 'warning', __('Ese correo ya existe en la lista de suscriptores.', 'boletin-express'));
        }

        $created = $this->subscribers->create($name, $email, $status, SubscriberRepository::SOURCE_MANUAL);
        if ($created > 0) {
            $this->redirect_with_notice('subscribers', 'success', __('Suscriptor agregado correctamente.', 'boletin-express'));
        }

        $this->redirect_with_notice('subscribers', 'error', __('No se pudo agregar el suscriptor.', 'boletin-express'));
    }

    private function action_quick_status(): void
    {
        check_admin_referer('bexp_subscriber_row_nonce', 'bexp_nonce');

        $id = isset($_POST['subscriber_id']) ? absint($_POST['subscriber_id']) : 0;
        $status = isset($_POST['new_status']) ? sanitize_key((string) wp_unslash($_POST['new_status'])) : '';

        if ($id > 0 && $this->subscribers->update_status($id, $status)) {
            $this->redirect_with_notice('subscribers', 'success', __('Estado del suscriptor actualizado.', 'boletin-express'));
        }

        $this->redirect_with_notice('subscribers', 'error', __('No se pudo actualizar el estado.', 'boletin-express'));
    }

    private function action_delete_subscriber(): void
    {
        check_admin_referer('bexp_subscriber_row_nonce', 'bexp_nonce');

        $id = isset($_POST['subscriber_id']) ? absint($_POST['subscriber_id']) : 0;
        if ($id > 0 && $this->subscribers->delete($id)) {
            $this->redirect_with_notice('subscribers', 'success', __('Suscriptor eliminado.', 'boletin-express'));
        }

        $this->redirect_with_notice('subscribers', 'error', __('No se pudo eliminar el suscriptor.', 'boletin-express'));
    }

    private function action_bulk_subscribers(): void
    {
        check_admin_referer('bexp_bulk_subscribers_nonce', 'bexp_nonce');

        $bulk_action = isset($_POST['bulk_action']) ? sanitize_key((string) wp_unslash($_POST['bulk_action'])) : '';
        $ids = isset($_POST['subscriber_ids']) && is_array($_POST['subscriber_ids'])
            ? array_map('absint', wp_unslash($_POST['subscriber_ids']))
            : [];

        if ($ids === [] || $bulk_action === '') {
            $this->redirect_with_notice('subscribers', 'warning', __('Selecciona al menos un suscriptor y una acción masiva.', 'boletin-express'));
        }

        if ($bulk_action === 'delete') {
            $count = $this->subscribers->bulk_delete($ids);
            $this->redirect_with_notice(
                'subscribers',
                'success',
                sprintf(__('Se eliminaron %d suscriptores.', 'boletin-express'), $count)
            );
        }

        if (in_array($bulk_action, SubscriberRepository::valid_statuses(), true)) {
            $count = $this->subscribers->bulk_update_status($ids, $bulk_action);
            $this->redirect_with_notice(
                'subscribers',
                'success',
                sprintf(__('Se actualizaron %d suscriptores.', 'boletin-express'), $count)
            );
        }

        $this->redirect_with_notice('subscribers', 'error', __('Acción masiva no reconocida.', 'boletin-express'));
    }

    private function action_upload_csv(): void
    {
        check_admin_referer('bexp_upload_csv_nonce', 'bexp_nonce');

        $file = isset($_FILES['bexp_csv_file']) && is_array($_FILES['bexp_csv_file']) ? $_FILES['bexp_csv_file'] : [];
        $result = $this->import_export->stage_csv_upload($file);

        $this->redirect_with_notice(
            'import-export',
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }

    private function action_commit_csv(): void
    {
        check_admin_referer('bexp_commit_csv_nonce', 'bexp_nonce');

        $email_col = isset($_POST['email_column']) ? (int) $_POST['email_column'] : 0;
        $name_col = isset($_POST['name_column']) ? (int) $_POST['name_column'] : -1;
        $skip_header = !empty($_POST['skip_header']);
        $update_existing = isset($_POST['duplicate_mode']) && sanitize_key((string) wp_unslash($_POST['duplicate_mode'])) === 'update';
        $status = isset($_POST['initial_status']) ? sanitize_key((string) wp_unslash($_POST['initial_status'])) : SubscriberRepository::STATUS_ACTIVE;

        $summary = $this->import_export->commit_csv_import($email_col, $name_col, $skip_header, $update_existing, $status);
        $this->store_import_summary($summary);

        $this->redirect_with_notice(
            'import-export',
            'success',
            __('Importación CSV finalizada. Revisa el resumen detallado abajo.', 'boletin-express')
        );
    }

    private function action_cancel_csv(): void
    {
        check_admin_referer('bexp_commit_csv_nonce', 'bexp_nonce');

        $this->import_export->clear_csv_preview();
        $this->redirect_with_notice('import-export', 'info', __('Vista previa CSV cancelada.', 'boletin-express'));
    }

    private function action_import_paste(): void
    {
        check_admin_referer('bexp_import_paste_nonce', 'bexp_nonce');

        $raw_text = isset($_POST['paste_list']) ? (string) wp_unslash($_POST['paste_list']) : '';
        if (trim($raw_text) === '') {
            $this->redirect_with_notice('import-export', 'warning', __('Pega al menos un correo electrónico antes de importar.', 'boletin-express'));
        }

        $update_existing = isset($_POST['duplicate_mode']) && sanitize_key((string) wp_unslash($_POST['duplicate_mode'])) === 'update';
        $status = isset($_POST['initial_status']) ? sanitize_key((string) wp_unslash($_POST['initial_status'])) : SubscriberRepository::STATUS_ACTIVE;

        $summary = $this->import_export->import_from_paste($raw_text, $update_existing, $status);
        $this->store_import_summary($summary);

        $this->redirect_with_notice(
            'import-export',
            'success',
            __('Importación por texto finalizada. Revisa el resumen detallado abajo.', 'boletin-express')
        );
    }

    private function action_process_queue_now(): void
    {
        check_admin_referer('bexp_queue_action_nonce', 'bexp_nonce');

        $summary = $this->cron->process_batch();
        $this->redirect_with_notice(
            'queue',
            'success',
            sprintf(
                /* translators: 1: Procesados, 2: Enviados, 3: Fallidos, 4: Omitidos. */
                __('Lote procesado: %1$d revisados, %2$d enviados, %3$d fallidos, %4$d omitidos.', 'boletin-express'),
                $summary['processed'],
                $summary['sent'],
                $summary['failed'],
                $summary['skipped']
            )
        );
    }

    private function action_retry_failed(): void
    {
        check_admin_referer('bexp_queue_action_nonce', 'bexp_nonce');

        $queue_id = isset($_POST['queue_id']) ? absint($_POST['queue_id']) : 0;
        $count = $this->queue->retry_failed($queue_id > 0 ? $queue_id : null);

        $this->redirect_with_notice(
            'queue',
            $count > 0 ? 'success' : 'info',
            sprintf(__('Se reencolaron %d envíos fallidos para reintentar.', 'boletin-express'), $count)
        );
    }

    private function action_clear_queue(): void
    {
        check_admin_referer('bexp_queue_action_nonce', 'bexp_nonce');

        $scope = isset($_POST['clear_scope']) ? sanitize_key((string) wp_unslash($_POST['clear_scope'])) : 'completed';
        $deleted = $this->queue->clear_history($scope);

        $this->redirect_with_notice(
            'queue',
            'success',
            sprintf(__('Se eliminaron %d registros del historial de la cola.', 'boletin-express'), $deleted)
        );
    }

    private function action_save_settings(): void
    {
        check_admin_referer('bexp_save_settings_nonce', 'bexp_nonce');

        $previous_interval = (int) $this->options->get('cron_interval_minutes', 5);

        $accent_color = isset($_POST['accent_color']) ? sanitize_hex_color((string) wp_unslash($_POST['accent_color'])) : '#2563eb';
        $logo_url = isset($_POST['logo_url']) ? esc_url_raw(trim((string) wp_unslash($_POST['logo_url']))) : '';
        $sender_email = isset($_POST['sender_email']) ? sanitize_email((string) wp_unslash($_POST['sender_email'])) : '';

        $allowed_categories = isset($_POST['allowed_categories']) && is_array($_POST['allowed_categories'])
            ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['allowed_categories'])))))
            : [];

        $excluded_categories = isset($_POST['excluded_categories']) && is_array($_POST['excluded_categories'])
            ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['excluded_categories'])))))
            : [];

        $enabled_post_types = isset($_POST['enabled_post_types']) && is_array($_POST['enabled_post_types'])
            ? array_values(array_unique(array_filter(array_map('sanitize_key', wp_unslash($_POST['enabled_post_types'])))))
            : ['post'];
        if ($enabled_post_types === []) {
            $enabled_post_types = ['post'];
        }

        $new_interval = max(1, min(60, isset($_POST['cron_interval_minutes']) ? (int) $_POST['cron_interval_minutes'] : 5));

        $valid_weights = ['400', '500', '600', '700', '800'];
        $title_weight = isset($_POST['title_weight']) && in_array((string) wp_unslash($_POST['title_weight']), $valid_weights, true) ? (string) wp_unslash($_POST['title_weight']) : '700';
        $btn_font_weight = isset($_POST['btn_font_weight']) && in_array((string) wp_unslash($_POST['btn_font_weight']), $valid_weights, true) ? (string) wp_unslash($_POST['btn_font_weight']) : '600';
        $valid_anims = ['none', 'lift', 'pulse', 'shine', 'glow', 'scale'];
        $btn_animation = isset($_POST['btn_animation']) && in_array(sanitize_key((string) wp_unslash($_POST['btn_animation'])), $valid_anims, true) ? sanitize_key((string) wp_unslash($_POST['btn_animation'])) : 'lift';

        $updated = [
            'accent_color'             => $accent_color ?: '#2563eb',
            'logo_url'                 => $logo_url,
            'show_form_title'          => !empty($_POST['show_form_title']),
            'show_field_labels'        => !empty($_POST['show_field_labels']),
            'title_color'              => (isset($_POST['title_color']) ? sanitize_hex_color((string) wp_unslash($_POST['title_color'])) : '#111827') ?: '#111827',
            'title_size'               => max(12, min(48, isset($_POST['title_size']) ? (int) $_POST['title_size'] : 20)),
            'title_weight'             => $title_weight,
            'btn_bg_color'             => (isset($_POST['btn_bg_color']) ? sanitize_hex_color((string) wp_unslash($_POST['btn_bg_color'])) : '#2563eb') ?: '#2563eb',
            'btn_hover_bg_color'       => (isset($_POST['btn_hover_bg_color']) ? sanitize_hex_color((string) wp_unslash($_POST['btn_hover_bg_color'])) : '#1d4ed8') ?: '#1d4ed8',
            'btn_text_color'           => (isset($_POST['btn_text_color']) ? sanitize_hex_color((string) wp_unslash($_POST['btn_text_color'])) : '#ffffff') ?: '#ffffff',
            'btn_hover_text_color'     => (isset($_POST['btn_hover_text_color']) ? sanitize_hex_color((string) wp_unslash($_POST['btn_hover_text_color'])) : '#ffffff') ?: '#ffffff',
            'btn_font_size'            => max(11, min(28, isset($_POST['btn_font_size']) ? (int) $_POST['btn_font_size'] : 15)),
            'btn_font_weight'          => $btn_font_weight,
            'btn_animation'            => $btn_animation,
            'form_title'               => isset($_POST['form_title']) ? sanitize_text_field((string) wp_unslash($_POST['form_title'])) : '',
            'form_description'         => isset($_POST['form_description']) ? sanitize_text_field((string) wp_unslash($_POST['form_description'])) : '',
            'form_name_placeholder'    => isset($_POST['form_name_placeholder']) ? sanitize_text_field((string) wp_unslash($_POST['form_name_placeholder'])) : '',
            'form_email_placeholder'   => isset($_POST['form_email_placeholder']) ? sanitize_text_field((string) wp_unslash($_POST['form_email_placeholder'])) : '',
            'form_button_text'         => isset($_POST['form_button_text']) ? sanitize_text_field((string) wp_unslash($_POST['form_button_text'])) : __('Suscribirme', 'boletin-express'),
            'double_opt_in'            => !empty($_POST['double_opt_in']),
            'enabled_post_types'       => $enabled_post_types,
            'extra_post_types'         => isset($_POST['extra_post_types']) ? sanitize_text_field((string) wp_unslash($_POST['extra_post_types'])) : '',
            'allowed_categories'       => $allowed_categories,
            'excluded_categories'      => $excluded_categories,
            'monthly_digest_enabled'   => !empty($_POST['monthly_digest_enabled']),
            'monthly_digest_day'       => max(1, min(28, isset($_POST['monthly_digest_day']) ? (int) $_POST['monthly_digest_day'] : 1)),
            'monthly_digest_subject'   => isset($_POST['monthly_digest_subject']) ? sanitize_text_field((string) wp_unslash($_POST['monthly_digest_subject'])) : '',
            'monthly_digest_intro'     => isset($_POST['monthly_digest_intro']) ? sanitize_text_field((string) wp_unslash($_POST['monthly_digest_intro'])) : '',
            'monthly_digest_max_items' => max(5, min(50, isset($_POST['monthly_digest_max_items']) ? (int) $_POST['monthly_digest_max_items'] : 20)),
            'excerpt_words'            => max(10, min(150, isset($_POST['excerpt_words']) ? (int) $_POST['excerpt_words'] : 35)),
            'batch_size'               => max(1, min(100, isset($_POST['batch_size']) ? (int) $_POST['batch_size'] : 15)),
            'cron_interval_minutes'    => $new_interval,
            'sender_name'              => isset($_POST['sender_name']) ? sanitize_text_field((string) wp_unslash($_POST['sender_name'])) : '',
            'sender_email'             => is_email($sender_email) ? $sender_email : '',
            'delete_data_on_uninstall' => !empty($_POST['delete_data_on_uninstall']),
        ];

        $this->options->update($updated);

        if ($new_interval !== $previous_interval) {
            $this->cron->reschedule();
        }

        $this->redirect_with_notice('settings', 'success', __('Configuración guardada correctamente.', 'boletin-express'));
    }

    private function action_save_email_design(): void
    {
        check_admin_referer('bexp_save_email_design_nonce', 'bexp_nonce');

        $valid_align = ['left', 'center', 'right'];
        $header_align = isset($_POST['email_header_align']) && in_array(sanitize_key((string) wp_unslash($_POST['email_header_align'])), $valid_align, true)
            ? sanitize_key((string) wp_unslash($_POST['email_header_align']))
            : 'left';
        $btn_align = isset($_POST['email_btn_align']) && in_array(sanitize_key((string) wp_unslash($_POST['email_btn_align'])), $valid_align, true)
            ? sanitize_key((string) wp_unslash($_POST['email_btn_align']))
            : 'left';

        $valid_weights = ['400', '500', '600', '700', '800'];
        $h_title_weight = isset($_POST['email_header_title_weight']) && in_array((string) wp_unslash($_POST['email_header_title_weight']), $valid_weights, true)
            ? (string) wp_unslash($_POST['email_header_title_weight'])
            : '700';
        $h_desc_weight = isset($_POST['email_header_desc_weight']) && in_array((string) wp_unslash($_POST['email_header_desc_weight']), $valid_weights, true)
            ? (string) wp_unslash($_POST['email_header_desc_weight'])
            : '400';

        $this->options->update([
            'logo_url'                  => isset($_POST['logo_url']) ? esc_url_raw(trim((string) wp_unslash($_POST['logo_url']))) : '',
            'email_logo_height'         => max(20, min(180, isset($_POST['email_logo_height']) ? (int) $_POST['email_logo_height'] : 48)),
            'email_header_bg'           => (isset($_POST['email_header_bg']) ? sanitize_hex_color((string) wp_unslash($_POST['email_header_bg'])) : '#2563eb') ?: '#2563eb',
            'email_header_text_color'   => (isset($_POST['email_header_text_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_header_text_color'])) : '#ffffff') ?: '#ffffff',
            'email_header_align'        => $header_align,
            'email_header_title'        => isset($_POST['email_header_title']) ? sanitize_text_field((string) wp_unslash($_POST['email_header_title'])) : '',
            'email_header_title_color'  => (isset($_POST['email_header_title_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_header_title_color'])) : '#ffffff') ?: '#ffffff',
            'email_header_title_size'   => max(14, min(42, isset($_POST['email_header_title_size']) ? (int) $_POST['email_header_title_size'] : 22)),
            'email_header_title_weight' => $h_title_weight,
            'email_header_subtitle'     => isset($_POST['email_header_subtitle']) ? sanitize_text_field((string) wp_unslash($_POST['email_header_subtitle'])) : '',
            'email_header_desc_color'   => (isset($_POST['email_header_desc_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_header_desc_color'])) : '#e0e7ff') ?: '#e0e7ff',
            'email_header_desc_size'    => max(11, min(24, isset($_POST['email_header_desc_size']) ? (int) $_POST['email_header_desc_size'] : 14)),
            'email_header_desc_weight'  => $h_desc_weight,
            'email_show_type_badge'     => !empty($_POST['email_show_type_badge']),
            'email_outer_bg'            => (isset($_POST['email_outer_bg']) ? sanitize_hex_color((string) wp_unslash($_POST['email_outer_bg'])) : '#f3f4f6') ?: '#f3f4f6',
            'email_card_bg'             => (isset($_POST['email_card_bg']) ? sanitize_hex_color((string) wp_unslash($_POST['email_card_bg'])) : '#ffffff') ?: '#ffffff',
            'email_card_radius'         => max(0, min(28, isset($_POST['email_card_radius']) ? (int) $_POST['email_card_radius'] : 12)),
            'email_greeting'            => isset($_POST['email_greeting']) ? sanitize_text_field((string) wp_unslash($_POST['email_greeting'])) : '',
            'email_show_featured_image' => !empty($_POST['email_show_featured_image']),
            'email_title_color'         => (isset($_POST['email_title_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_title_color'])) : '#111827') ?: '#111827',
            'email_title_size'          => max(16, min(36, isset($_POST['email_title_size']) ? (int) $_POST['email_title_size'] : 23)),
            'email_text_color'          => (isset($_POST['email_text_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_text_color'])) : '#4b5563') ?: '#4b5563',
            'excerpt_words'             => max(10, min(150, isset($_POST['excerpt_words']) ? (int) $_POST['excerpt_words'] : 35)),
            'email_btn_text'            => isset($_POST['email_btn_text']) ? sanitize_text_field((string) wp_unslash($_POST['email_btn_text'])) : __('Leer nota completa', 'boletin-express'),
            'email_btn_bg'              => (isset($_POST['email_btn_bg']) ? sanitize_hex_color((string) wp_unslash($_POST['email_btn_bg'])) : '#2563eb') ?: '#2563eb',
            'email_btn_color'           => (isset($_POST['email_btn_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_btn_color'])) : '#ffffff') ?: '#ffffff',
            'email_btn_radius'          => max(0, min(30, isset($_POST['email_btn_radius']) ? (int) $_POST['email_btn_radius'] : 8)),
            'email_btn_align'           => $btn_align,
            'email_footer_bg'           => (isset($_POST['email_footer_bg']) ? sanitize_hex_color((string) wp_unslash($_POST['email_footer_bg'])) : '#f9fafb') ?: '#f9fafb',
            'email_footer_text_color'   => (isset($_POST['email_footer_text_color']) ? sanitize_hex_color((string) wp_unslash($_POST['email_footer_text_color'])) : '#6b7280') ?: '#6b7280',
            'email_footer_text'         => isset($_POST['email_footer_text']) ? sanitize_text_field((string) wp_unslash($_POST['email_footer_text'])) : '',
            'email_unsubscribe_text'    => isset($_POST['email_unsubscribe_text']) ? sanitize_text_field((string) wp_unslash($_POST['email_unsubscribe_text'])) : __('Cancelar suscripción en 1 clic', 'boletin-express'),
        ]);

        $this->redirect_with_notice('newsletter-designer', 'success', __('Diseño del boletín guardado correctamente.', 'boletin-express'));
    }

    private function action_monthly_digest(bool $is_test): void
    {
        check_admin_referer('bexp_monthly_digest_nonce', 'bexp_nonce');

        $period = isset($_POST['digest_period']) ? sanitize_key((string) wp_unslash($_POST['digest_period'])) : 'current';
        $now_ts = (int) current_time('timestamp');
        $target_ts = $period === 'previous' ? (strtotime('first day of last month', $now_ts) ?: $now_ts) : $now_ts;
        $year = (int) gmdate('Y', $target_ts);
        $month = (int) gmdate('n', $target_ts);

        if ($is_test) {
            $admin_email = (string) get_option('admin_email', '');
            $res = $this->monthly_digest->send_test_digest($admin_email, $year, $month);
            $this->redirect_with_notice('settings', $res['success'] ? 'success' : 'error', $res['message']);
        }

        $res = $this->monthly_digest->enqueue_digest($year, $month, true);
        $this->redirect_with_notice('settings', $res['success'] ? 'success' : 'warning', $res['message']);
    }

    private function action_check_updates(): void
    {
        check_admin_referer('bexp_check_updates_nonce', 'bexp_nonce');

        $remote = $this->updater->force_check();
        if ($remote === null) {
            $this->redirect_with_notice(
                'updates',
                'error',
                __('No se pudo consultar el archivo info.json en GitHub. Verifica tu conexión o el repositorio.', 'boletin-express')
            );
        }

        $remote_version = sanitize_text_field((string) $remote->version);
        if (version_compare(BEXP_VERSION, $remote_version, '<')) {
            $this->redirect_with_notice(
                'updates',
                'info',
                sprintf(__('¡Nueva versión %s disponible! Puedes actualizar desde Plugins.', 'boletin-express'), $remote_version)
            );
        }

        $this->redirect_with_notice(
            'updates',
            'success',
            sprintf(__('Boletin WP está actualizado (versión %s).', 'boletin-express'), BEXP_VERSION)
        );
    }

    private function action_create_from_template(): void
    {
        check_admin_referer('bexp_form_action_nonce', 'bexp_nonce');

        $template_key = isset($_POST['template_key']) ? sanitize_key((string) wp_unslash($_POST['template_key'])) : 'blank';
        $tpl = TemplateLibrary::get($template_key);

        $fields = FieldRegistry::sanitize_fields(is_array($tpl['fields'] ?? null) ? $tpl['fields'] : []);
        $settings = FieldRegistry::sanitize_settings(is_array($tpl['settings'] ?? null) ? $tpl['settings'] : []);

        $new_id = $this->forms->create((string) $tpl['name'], $fields, $settings, $template_key);
        if ($new_id > 0) {
            wp_safe_redirect($this->tab_url('forms', ['builder' => $new_id]));
            exit;
        }

        $this->redirect_with_notice('forms', 'error', __('No se pudo crear el formulario desde la plantilla.', 'boletin-express'));
    }

    private function action_duplicate_form(): void
    {
        check_admin_referer('bexp_form_action_nonce', 'bexp_nonce');

        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;
        if ($form_id > 0 && $this->forms->duplicate($form_id) > 0) {
            $this->redirect_with_notice('forms', 'success', __('Formulario duplicado correctamente.', 'boletin-express'));
        }

        $this->redirect_with_notice('forms', 'error', __('No se pudo duplicar el formulario.', 'boletin-express'));
    }

    private function action_delete_form(): void
    {
        check_admin_referer('bexp_form_action_nonce', 'bexp_nonce');

        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;
        if ($form_id > 0 && $this->forms->delete($form_id)) {
            $this->redirect_with_notice('forms', 'success', __('Formulario eliminado.', 'boletin-express'));
        }

        $this->redirect_with_notice('forms', 'error', __('No se pudo eliminar el formulario.', 'boletin-express'));
    }

    private function action_toggle_star_entry(): void
    {
        check_admin_referer('bexp_entry_action_nonce', 'bexp_nonce');

        $entry_id = isset($_POST['entry_id']) ? absint($_POST['entry_id']) : 0;
        if ($entry_id > 0) {
            $this->entries->toggle_star($entry_id);
        }

        $this->redirect_with_notice('entries', 'success', __('Estado de favorita actualizado.', 'boletin-express'));
    }

    private function action_delete_entry(): void
    {
        check_admin_referer('bexp_entry_action_nonce', 'bexp_nonce');

        $entry_id = isset($_POST['entry_id']) ? absint($_POST['entry_id']) : 0;
        $entry = $entry_id > 0 ? $this->entries->find($entry_id) : null;
        if ($entry !== null && $this->entries->delete($entry_id)) {
            $this->forms->increment_entries_count((int) $entry['form_id'], -1);
            $this->redirect_with_notice('entries', 'success', __('Entrada eliminada.', 'boletin-express'));
        }

        $this->redirect_with_notice('entries', 'error', __('No se pudo eliminar la entrada.', 'boletin-express'));
    }

    private function action_add_entry_note(): void
    {
        check_admin_referer('bexp_entry_action_nonce', 'bexp_nonce');

        $entry_id = isset($_POST['entry_id']) ? absint($_POST['entry_id']) : 0;
        $note = isset($_POST['note']) ? (string) wp_unslash($_POST['note']) : '';

        if ($entry_id > 0 && $this->entries->add_note($entry_id, $note) > 0) {
            set_transient(
                'bexp_admin_notice_' . get_current_user_id(),
                ['type' => 'success', 'message' => __('Nota agregada a la entrada.', 'boletin-express')],
                60
            );
            wp_safe_redirect($this->tab_url('entries', ['entry_id' => $entry_id]));
            exit;
        }

        $this->redirect_with_notice('entries', 'error', __('No se pudo guardar la nota.', 'boletin-express'));
    }

    private function redirect_with_notice(string $tab, string $type, string $message): void
    {
        set_transient(
            'bexp_admin_notice_' . get_current_user_id(),
            ['type' => $type, 'message' => $message],
            60
        );

        wp_safe_redirect($this->tab_url($tab));
        exit;
    }

    /**
     * @return array{type: string, message: string}|null
     */
    private function consume_notice(): ?array
    {
        $key = 'bexp_admin_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (is_array($notice) && isset($notice['type'], $notice['message'])) {
            delete_transient($key);
            return [
                'type'    => (string) $notice['type'],
                'message' => (string) $notice['message'],
            ];
        }

        return null;
    }

    /**
     * @param array{imported: int, updated: int, duplicates: int, invalid: int, total: int} $summary
     */
    private function store_import_summary(array $summary): void
    {
        set_transient('bexp_import_summary_' . get_current_user_id(), $summary, 120);
    }

    /**
     * @return array{imported: int, updated: int, duplicates: int, invalid: int, total: int}|null
     */
    private function consume_import_summary(): ?array
    {
        $key = 'bexp_import_summary_' . get_current_user_id();
        $summary = get_transient($key);
        if (is_array($summary) && isset($summary['total'])) {
            delete_transient($key);
            return [
                'imported'   => (int) ($summary['imported'] ?? 0),
                'updated'    => (int) ($summary['updated'] ?? 0),
                'duplicates' => (int) ($summary['duplicates'] ?? 0),
                'invalid'    => (int) ($summary['invalid'] ?? 0),
                'total'      => (int) ($summary['total'] ?? 0),
            ];
        }

        return null;
    }
}
