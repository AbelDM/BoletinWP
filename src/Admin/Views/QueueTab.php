<?php
/**
 * Vista de la pestaña Cola de envíos.
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Admin\AdminPage;
use BoletinExpress\Automation\CronProcessor;
use BoletinExpress\Automation\MonthlyDigest;
use BoletinExpress\Database\QueueRepository;

defined('ABSPATH') || exit;

final class QueueTab
{
    private QueueRepository $queue;

    public function __construct(
        QueueRepository $queue
    ) {
        $this->queue = $queue;
    }

    /**
     * Renderiza los contadores, controles y tabla paginada de la cola de envíos.
     */
    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset($_GET['status']) ? sanitize_key((string) wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;

        $per_page = 25;
        $counts = $this->queue->count_by_status();
        $result = $this->queue->query([
            'status'   => $status,
            'page'     => $paged,
            'per_page' => $per_page,
        ]);

        $items = $result['items'];
        $total_items = $result['total'];
        $total_pages = max(1, (int) ceil($total_items / $per_page));
        $base_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=queue');

        $next_cron = wp_next_scheduled(CronProcessor::CRON_HOOK);
        $next_cron_label = $next_cron
            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next_cron)
            : __('No programado', 'boletin-express');

        $status_labels = [
            QueueRepository::STATUS_QUEUED => __('En cola', 'boletin-express'),
            QueueRepository::STATUS_SENT   => __('Enviado', 'boletin-express'),
            QueueRepository::STATUS_FAILED => __('Fallido', 'boletin-express'),
        ];
        ?>
        <div class="bexp-kpi-grid">
            <a class="bexp-kpi-card <?php echo $status === '' ? 'is-active' : ''; ?>" href="<?php echo esc_url($base_url); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Total en historial', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['all'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-amber <?php echo $status === 'queued' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'queued', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Pendientes en cola', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['queued'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-green <?php echo $status === 'sent' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'sent', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Enviados', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['sent'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-red <?php echo $status === 'failed' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'failed', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Fallidos', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['failed'])); ?></strong>
            </a>
        </div>

        <div class="bexp-panel">
            <div class="bexp-panel-head">
                <div>
                    <h2><?php esc_html_e('Control de cola WP-Cron', 'boletin-express'); ?></h2>
                    <p class="description">
                        <?php echo esc_html(sprintf(__('Próxima ejecución programada: %s', 'boletin-express'), $next_cron_label)); ?>
                    </p>
                </div>

                <div class="bexp-btn-row">
                    <form method="post">
                        <?php wp_nonce_field('bexp_queue_action_nonce', 'bexp_nonce'); ?>
                        <input type="hidden" name="bexp_admin_action" value="process_queue_now" />
                        <button type="submit" class="button button-primary" <?php disabled($counts['queued'] === 0); ?>>
                            <?php esc_html_e('Procesar lote ahora', 'boletin-express'); ?>
                        </button>
                    </form>

                    <form method="post">
                        <?php wp_nonce_field('bexp_queue_action_nonce', 'bexp_nonce'); ?>
                        <input type="hidden" name="bexp_admin_action" value="retry_failed" />
                        <button type="submit" class="button button-secondary" <?php disabled($counts['failed'] === 0); ?>>
                            <?php esc_html_e('Reintentar todos los fallidos', 'boletin-express'); ?>
                        </button>
                    </form>

                    <form method="post">
                        <?php wp_nonce_field('bexp_queue_action_nonce', 'bexp_nonce'); ?>
                        <input type="hidden" name="bexp_admin_action" value="clear_queue" />
                        <input type="hidden" name="clear_scope" value="completed" />
                        <button
                            type="submit"
                            class="button button-secondary"
                            data-bexp-confirm="<?php esc_attr_e('¿Limpiar el historial de correos enviados y fallidos?', 'boletin-express'); ?>"
                            <?php disabled(($counts['sent'] + $counts['failed']) === 0); ?>
                        >
                            <?php esc_html_e('Limpiar historial', 'boletin-express'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <table class="wp-list-table widefat fixed striped bexp-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Entrada', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Suscriptor', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Estado', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Intentos', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Programado / Enviado', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Detalle / Acción', 'boletin-express'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []) : ?>
                        <tr>
                            <td colspan="6" class="bexp-empty-row">
                                <?php esc_html_e('No hay registros en la cola de envíos.', 'boletin-express'); ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($items as $row) : ?>
                            <?php
                            $queue_id = (int) $row->id;
                            $post_id = (int) $row->post_id;
                            $row_status = (string) $row->status;
                            $is_digest = MonthlyDigest::is_digest_post_id($post_id);
                            $post_title = $is_digest
                                ? sprintf(__('Resumen mensual (%s)', 'boletin-express'), MonthlyDigest::format_ym_from_id($post_id))
                                : (!empty($row->post_title) ? (string) $row->post_title : sprintf(__('Entrada #%d', 'boletin-express'), $post_id));
                            $edit_link = $is_digest ? '' : get_edit_post_link($post_id);
                            ?>
                            <tr>
                                <td>
                                    <?php if (is_string($edit_link) && $edit_link !== '') : ?>
                                        <a href="<?php echo esc_url($edit_link); ?>"><strong><?php echo esc_html($post_title); ?></strong></a>
                                    <?php else : ?>
                                        <strong><?php echo esc_html($post_title); ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo esc_html((string) ($row->subscriber_name ?? '—')); ?></div>
                                    <code><?php echo esc_html((string) ($row->subscriber_email ?? '—')); ?></code>
                                </td>
                                <td>
                                    <span class="bexp-badge bexp-badge-<?php echo esc_attr($row_status); ?>">
                                        <?php echo esc_html($status_labels[$row_status] ?? $row_status); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html((string) ((int) $row->attempts)); ?></td>
                                <td>
                                    <div><small><?php echo esc_html(sprintf(__('Prog: %s', 'boletin-express'), (string) $row->scheduled_at)); ?></small></div>
                                    <?php if (!empty($row->sent_at)) : ?>
                                        <div><small><?php echo esc_html(sprintf(__('Env: %s', 'boletin-express'), (string) $row->sent_at)); ?></small></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($row->error_message)) : ?>
                                        <div class="bexp-error-text"><?php echo esc_html((string) $row->error_message); ?></div>
                                    <?php endif; ?>

                                    <?php if ($row_status === QueueRepository::STATUS_FAILED) : ?>
                                        <form method="post" class="bexp-inline-action">
                                            <?php wp_nonce_field('bexp_queue_action_nonce', 'bexp_nonce'); ?>
                                            <input type="hidden" name="bexp_admin_action" value="retry_failed" />
                                            <input type="hidden" name="queue_id" value="<?php echo esc_attr((string) $queue_id); ?>" />
                                            <button type="submit" class="button button-small">
                                                <?php esc_html_e('Reintentar', 'boletin-express'); ?>
                                            </button>
                                        </form>
                                    <?php elseif (empty($row->error_message)) : ?>
                                        <span class="description">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post(
                            (string) paginate_links([
                                'base'      => add_query_arg('paged', '%#%'),
                                'format'    => '',
                                'current'   => $paged,
                                'total'     => $total_pages,
                                'prev_text' => '&laquo;',
                                'next_text' => '&raquo;',
                            ])
                        );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
