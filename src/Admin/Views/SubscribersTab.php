<?php
/**
 * Vista de la pestaña Suscriptores.
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Admin\AdminPage;
use BoletinExpress\Database\SubscriberRepository;

defined('ABSPATH') || exit;

final class SubscribersTab
{
    private SubscriberRepository $subscribers;

    public function __construct(
        SubscriberRepository $subscribers
    ) {
        $this->subscribers = $subscribers;
    }

    /**
     * Renderiza la lista paginada, contadores, filtros y acciones de suscriptores.
     */
    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset($_GET['s']) ? sanitize_text_field((string) wp_unslash($_GET['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset($_GET['status']) ? sanitize_key((string) wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $source = isset($_GET['source']) ? sanitize_key((string) wp_unslash($_GET['source'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;

        $per_page = 20;
        $counts = $this->subscribers->count_by_status();
        $result = $this->subscribers->query([
            'search'   => $search,
            'status'   => $status,
            'source'   => $source,
            'page'     => $paged,
            'per_page' => $per_page,
        ]);

        $items = $result['items'];
        $total_items = $result['total'];
        $total_pages = max(1, (int) ceil($total_items / $per_page));
        $base_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=subscribers');

        $status_labels = [
            SubscriberRepository::STATUS_ACTIVE       => __('Activo', 'boletin-express'),
            SubscriberRepository::STATUS_PENDING      => __('Pendiente', 'boletin-express'),
            SubscriberRepository::STATUS_UNSUBSCRIBED => __('Cancelado', 'boletin-express'),
        ];

        $source_labels = [
            SubscriberRepository::SOURCE_FORM         => __('Formulario', 'boletin-express'),
            SubscriberRepository::SOURCE_IMPORT_CSV   => __('CSV', 'boletin-express'),
            SubscriberRepository::SOURCE_IMPORT_PASTE => __('Texto', 'boletin-express'),
            SubscriberRepository::SOURCE_MANUAL       => __('Manual', 'boletin-express'),
        ];
        ?>
        <div class="bexp-kpi-grid">
            <a class="bexp-kpi-card <?php echo $status === '' ? 'is-active' : ''; ?>" href="<?php echo esc_url($base_url); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Total', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['all'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-green <?php echo $status === 'active' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'active', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Activos', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['active'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-amber <?php echo $status === 'pending' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'pending', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Pendientes', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['pending'])); ?></strong>
            </a>
            <a class="bexp-kpi-card is-red <?php echo $status === 'unsubscribed' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('status', 'unsubscribed', $base_url)); ?>">
                <span class="bexp-kpi-label"><?php esc_html_e('Cancelados', 'boletin-express'); ?></span>
                <strong class="bexp-kpi-value"><?php echo esc_html(number_format_i18n($counts['unsubscribed'])); ?></strong>
            </a>
        </div>

        <div class="bexp-panel bexp-add-manual-panel">
            <h2><?php esc_html_e('Agregar suscriptor manualmente', 'boletin-express'); ?></h2>
            <form method="post" class="bexp-inline-form">
                <?php wp_nonce_field('bexp_add_subscriber_nonce', 'bexp_nonce'); ?>
                <input type="hidden" name="bexp_admin_action" value="add_subscriber" />
                <input type="text" name="name" placeholder="<?php esc_attr_e('Nombre completo', 'boletin-express'); ?>" required maxlength="150" />
                <input type="email" name="email" placeholder="<?php esc_attr_e('correo@ejemplo.com', 'boletin-express'); ?>" required maxlength="190" />
                <select name="status">
                    <option value="active"><?php esc_html_e('Activo', 'boletin-express'); ?></option>
                    <option value="pending"><?php esc_html_e('Pendiente', 'boletin-express'); ?></option>
                </select>
                <button type="submit" class="button button-primary"><?php esc_html_e('Agregar', 'boletin-express'); ?></button>
            </form>
        </div>

        <div class="bexp-panel">
            <form method="get" class="bexp-filter-bar">
                <input type="hidden" name="page" value="<?php echo esc_attr(AdminPage::MENU_SLUG); ?>" />
                <input type="hidden" name="tab" value="subscribers" />

                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Buscar por nombre o correo...', 'boletin-express'); ?>" />

                <select name="status">
                    <option value=""><?php esc_html_e('Todos los estados', 'boletin-express'); ?></option>
                    <?php foreach ($status_labels as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($status, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="source">
                    <option value=""><?php esc_html_e('Todos los orígenes', 'boletin-express'); ?></option>
                    <?php foreach ($source_labels as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($source, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="button"><?php esc_html_e('Filtrar', 'boletin-express'); ?></button>
                <?php if ($search !== '' || $status !== '' || $source !== '') : ?>
                    <a href="<?php echo esc_url($base_url); ?>" class="button button-link"><?php esc_html_e('Limpiar', 'boletin-express'); ?></a>
                <?php endif; ?>
            </form>

            <form method="post" id="bexp-bulk-subscribers-form">
                <?php wp_nonce_field('bexp_bulk_subscribers_nonce', 'bexp_nonce'); ?>
                <input type="hidden" name="bexp_admin_action" value="bulk_subscribers" />

                <div class="bexp-bulk-bar">
                    <select name="bulk_action">
                        <option value=""><?php esc_html_e('Acciones masivas', 'boletin-express'); ?></option>
                        <option value="active"><?php esc_html_e('Marcar como Activo', 'boletin-express'); ?></option>
                        <option value="pending"><?php esc_html_e('Marcar como Pendiente', 'boletin-express'); ?></option>
                        <option value="unsubscribed"><?php esc_html_e('Marcar como Cancelado', 'boletin-express'); ?></option>
                        <option value="delete"><?php esc_html_e('Eliminar seleccionados', 'boletin-express'); ?></option>
                    </select>
                    <button type="submit" class="button" data-bexp-confirm-delete="bulk">
                        <?php esc_html_e('Aplicar', 'boletin-express'); ?>
                    </button>
                    <span class="bexp-result-count">
                        <?php echo esc_html(sprintf(__('%d registros encontrados', 'boletin-express'), $total_items)); ?>
                    </span>
                </div>

                <table class="wp-list-table widefat fixed striped bexp-table">
                    <thead>
                        <tr>
                            <td class="manage-column column-cb check-column">
                                <input type="checkbox" id="bexp-select-all" />
                            </td>
                            <th><?php esc_html_e('Nombre', 'boletin-express'); ?></th>
                            <th><?php esc_html_e('Correo electrónico', 'boletin-express'); ?></th>
                            <th><?php esc_html_e('Estado', 'boletin-express'); ?></th>
                            <th><?php esc_html_e('Origen', 'boletin-express'); ?></th>
                            <th><?php esc_html_e('Fecha', 'boletin-express'); ?></th>
                            <th><?php esc_html_e('Acciones rápidas', 'boletin-express'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($items === []) : ?>
                            <tr>
                                <td colspan="7" class="bexp-empty-row">
                                    <?php esc_html_e('No se encontraron suscriptores con los filtros actuales.', 'boletin-express'); ?>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($items as $row) : ?>
                                <?php
                                $row_id = (int) $row->id;
                                $row_status = (string) $row->status;
                                $row_source = (string) $row->source;
                                ?>
                                <tr>
                                    <th scope="row" class="check-column">
                                        <input type="checkbox" name="subscriber_ids[]" value="<?php echo esc_attr((string) $row_id); ?>" class="bexp-row-checkbox" />
                                    </th>
                                    <td><strong><?php echo esc_html((string) $row->name); ?></strong></td>
                                    <td><code><?php echo esc_html((string) $row->email); ?></code></td>
                                    <td>
                                        <span class="bexp-badge bexp-badge-<?php echo esc_attr($row_status); ?>">
                                            <?php echo esc_html($status_labels[$row_status] ?? $row_status); ?>
                                        </span>
                                    </td>
                                    <td><?php echo esc_html($source_labels[$row_source] ?? $row_source); ?></td>
                                    <td><?php echo esc_html((string) $row->created_at); ?></td>
                                    <td class="bexp-row-actions">
                                        <?php if ($row_status !== 'active') : ?>
                                            <button
                                                type="submit"
                                                form="bexp-row-activate-<?php echo esc_attr((string) $row_id); ?>"
                                                class="button button-small"
                                            >
                                                <?php esc_html_e('Activar', 'boletin-express'); ?>
                                            </button>
                                        <?php else : ?>
                                            <button
                                                type="submit"
                                                form="bexp-row-unsub-<?php echo esc_attr((string) $row_id); ?>"
                                                class="button button-small"
                                            >
                                                <?php esc_html_e('Dar de baja', 'boletin-express'); ?>
                                            </button>
                                        <?php endif; ?>

                                        <button
                                            type="submit"
                                            form="bexp-row-delete-<?php echo esc_attr((string) $row_id); ?>"
                                            class="button button-small button-link-delete"
                                            data-bexp-confirm="<?php esc_attr_e('¿Eliminar este suscriptor definitivamente?', 'boletin-express'); ?>"
                                        >
                                            <?php esc_html_e('Eliminar', 'boletin-express'); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>

            <?php foreach ($items as $row) : ?>
                <?php $row_id = (int) $row->id; ?>
                <form id="bexp-row-activate-<?php echo esc_attr((string) $row_id); ?>" method="post" class="bexp-hidden-form">
                    <?php wp_nonce_field('bexp_subscriber_row_nonce', 'bexp_nonce'); ?>
                    <input type="hidden" name="bexp_admin_action" value="quick_status" />
                    <input type="hidden" name="subscriber_id" value="<?php echo esc_attr((string) $row_id); ?>" />
                    <input type="hidden" name="new_status" value="active" />
                </form>
                <form id="bexp-row-unsub-<?php echo esc_attr((string) $row_id); ?>" method="post" class="bexp-hidden-form">
                    <?php wp_nonce_field('bexp_subscriber_row_nonce', 'bexp_nonce'); ?>
                    <input type="hidden" name="bexp_admin_action" value="quick_status" />
                    <input type="hidden" name="subscriber_id" value="<?php echo esc_attr((string) $row_id); ?>" />
                    <input type="hidden" name="new_status" value="unsubscribed" />
                </form>
                <form id="bexp-row-delete-<?php echo esc_attr((string) $row_id); ?>" method="post" class="bexp-hidden-form">
                    <?php wp_nonce_field('bexp_subscriber_row_nonce', 'bexp_nonce'); ?>
                    <input type="hidden" name="bexp_admin_action" value="delete_subscriber" />
                    <input type="hidden" name="subscriber_id" value="<?php echo esc_attr((string) $row_id); ?>" />
                </form>
            <?php endforeach; ?>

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
