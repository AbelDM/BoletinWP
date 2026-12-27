<?php
/**
 * Vista de la pestaña Entradas y Encuestas (Entries, Notas, Exportación y Gráficos NPS/Rating).
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Admin\AdminPage;
use BoletinExpress\Database\EntryRepository;
use BoletinExpress\Database\FormRepository;

defined('ABSPATH') || exit;

final class EntriesTab
{
    private FormRepository $forms;
    private EntryRepository $entries;

    public function __construct(
        FormRepository $forms,
        EntryRepository $entries
    ) {
        $this->forms = $forms;
        $this->entries = $entries;
    }

    /**
     * Renderiza el listado de entradas, detalle individual o reportes de encuestas.
     */
    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view_entry_id = isset($_GET['entry_id']) ? absint($_GET['entry_id']) : 0;
        if ($view_entry_id > 0) {
            $entry = $this->entries->find($view_entry_id);
            if ($entry !== null) {
                if ($entry['status'] === EntryRepository::STATUS_UNREAD) {
                    $this->entries->update_status($view_entry_id, EntryRepository::STATUS_READ);
                    $entry['status'] = EntryRepository::STATUS_READ;
                }
                $this->render_single_entry($entry);
                return;
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $form_id = isset($_GET['form_id']) ? absint($_GET['form_id']) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status = isset($_GET['status']) ? sanitize_key((string) wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $starred = !empty($_GET['starred']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset($_GET['s']) ? sanitize_text_field((string) wp_unslash($_GET['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;

        $all_forms = $this->forms->query(['per_page' => 100])['items'];
        $per_page = 20;
        $result = $this->entries->query([
            'form_id'  => $form_id,
            'status'   => $status,
            'starred'  => $starred,
            'search'   => $search,
            'page'     => $paged,
            'per_page' => $per_page,
        ]);

        $items = $result['items'];
        $total = $result['total'];
        $total_pages = max(1, (int) ceil($total / $per_page));
        $base_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=entries');
        ?>
        <div class="bexp-panel">
            <div class="bexp-panel-head">
                <h2><?php esc_html_e('Gestor de Entradas (Entries)', 'boletin-express'); ?></h2>
                <?php if ($form_id > 0) : ?>
                    <div class="bexp-btn-row">
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=bexp_export_entries&format=csv&form_id=' . $form_id), 'bexp_export_entries_nonce', 'bexp_nonce')); ?>" class="button button-primary">
                            <?php esc_html_e('Exportar CSV (Excel)', 'boletin-express'); ?>
                        </a>
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=bexp_export_entries&format=json&form_id=' . $form_id), 'bexp_export_entries_nonce', 'bexp_nonce')); ?>" class="button button-secondary">
                            <?php esc_html_e('Exportar JSON', 'boletin-express'); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <form method="get" class="bexp-filter-bar">
                <input type="hidden" name="page" value="<?php echo esc_attr(AdminPage::MENU_SLUG); ?>" />
                <input type="hidden" name="tab" value="entries" />

                <select name="form_id">
                    <option value="0"><?php esc_html_e('Todos los formularios', 'boletin-express'); ?></option>
                    <?php foreach ($all_forms as $f) : ?>
                        <option value="<?php echo esc_attr((string) $f['id']); ?>" <?php selected($form_id, (int) $f['id']); ?>>
                            <?php echo esc_html((string) $f['title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="status">
                    <option value=""><?php esc_html_e('Activas (Leídas / No leídas)', 'boletin-express'); ?></option>
                    <option value="unread" <?php selected($status, 'unread'); ?>><?php esc_html_e('Solo no leídas', 'boletin-express'); ?></option>
                    <option value="read" <?php selected($status, 'read'); ?>><?php esc_html_e('Solo leídas', 'boletin-express'); ?></option>
                    <option value="spam" <?php selected($status, 'spam'); ?>><?php esc_html_e('Spam', 'boletin-express'); ?></option>
                </select>

                <label class="bexp-checkbox-inline">
                    <input type="checkbox" name="starred" value="1" <?php checked($starred); ?> />
                    <span><?php esc_html_e('Solo favoritas', 'boletin-express'); ?></span>
                </label>

                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Buscar en respuestas...', 'boletin-express'); ?>" />
                <button type="submit" class="button"><?php esc_html_e('Filtrar', 'boletin-express'); ?></button>
            </form>

            <table class="wp-list-table widefat fixed striped bexp-table">
                <thead>
                    <tr>
                        <th style="width:60px;"><?php esc_html_e('ID', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Formulario', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Resumen de datos', 'boletin-express'); ?></th>
                        <th style="width:105px;"><?php esc_html_e('Estado', 'boletin-express'); ?></th>
                        <th style="width:155px;"><?php esc_html_e('Fecha', 'boletin-express'); ?></th>
                        <th style="width:200px;"><?php esc_html_e('Acciones', 'boletin-express'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []) : ?>
                        <tr>
                            <td colspan="6" class="bexp-empty-row">
                                <?php esc_html_e('No se encontraron entradas con los filtros seleccionados.', 'boletin-express'); ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($items as $entry) : ?>
                            <?php
                            $eid = (int) $entry['id'];
                            $detail_url = add_query_arg('entry_id', $eid, $base_url);
                            $preview_parts = [];
                            foreach (array_slice($entry['fields'], 0, 3) as $f) {
                                $val = is_array($f['value'] ?? '') ? implode(', ', $f['value']) : (string) ($f['value'] ?? '');
                                if ($val !== '' && !str_starts_with($val, 'data:image/')) {
                                    $preview_parts[] = ($f['label'] ?? '') . ': ' . mb_substr($val, 0, 45);
                                }
                            }
                            ?>
                            <tr class="<?php echo $entry['status'] === 'unread' ? 'bexp-entry-unread' : ''; ?>">
                                <td>
                                    <a href="<?php echo esc_url($detail_url); ?>"><strong>#<?php echo esc_html((string) $eid); ?></strong></a>
                                </td>
                                <td><?php echo esc_html((string) ($entry['form_title'] ?: ('#' . $entry['form_id']))); ?></td>
                                <td><?php echo esc_html(implode(' · ', $preview_parts) ?: '—'); ?></td>
                                <td>
                                    <span class="bexp-badge bexp-badge-<?php echo $entry['status'] === 'spam' ? 'failed' : ($entry['status'] === 'unread' ? 'pending' : 'active'); ?>">
                                        <?php echo esc_html((string) $entry['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html((string) $entry['created_at']); ?></td>
                                <td class="bexp-row-actions">
                                    <a href="<?php echo esc_url($detail_url); ?>" class="button button-small button-primary"><?php esc_html_e('Ver', 'boletin-express'); ?></a>
                                    <form method="post" class="bexp-inline-action">
                                        <?php wp_nonce_field('bexp_entry_action_nonce', 'bexp_nonce'); ?>
                                        <input type="hidden" name="bexp_admin_action" value="toggle_star_entry" />
                                        <input type="hidden" name="entry_id" value="<?php echo esc_attr((string) $eid); ?>" />
                                        <button type="submit" class="button button-small" title="<?php esc_attr_e('Favorita', 'boletin-express'); ?>">
                                            <?php echo !empty($entry['starred']) ? '&#9733;' : '&#9734;'; ?>
                                        </button>
                                    </form>
                                    <form method="post" class="bexp-inline-action">
                                        <?php wp_nonce_field('bexp_entry_action_nonce', 'bexp_nonce'); ?>
                                        <input type="hidden" name="bexp_admin_action" value="delete_entry" />
                                        <input type="hidden" name="entry_id" value="<?php echo esc_attr((string) $eid); ?>" />
                                        <button type="submit" class="button button-small button-link-delete" data-bexp-confirm="<?php esc_attr_e('¿Eliminar esta entrada?', 'boletin-express'); ?>">
                                            <?php esc_html_e('Eliminar', 'boletin-express'); ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php echo wp_kses_post((string) paginate_links(['base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $total_pages])); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php
        if ($form_id > 0) {
            $selected_form = $this->forms->find($form_id);
            if ($selected_form !== null) {
                $this->render_survey_report($selected_form);
            }
        }
    }

    /**
     * Renderiza el detalle de una entrada individual con firma, adjuntos y notas internas.
     *
     * @param array<string, mixed> $entry
     */
    private function render_single_entry(array $entry): void
    {
        $eid = (int) $entry['id'];
        $notes = $this->entries->get_notes($eid);
        $back_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=entries&form_id=' . (int) $entry['form_id']);
        ?>
        <div class="bexp-panel">
            <div class="bexp-panel-head">
                <div>
                    <h2><?php echo esc_html(sprintf(__('Entrada #%d — %s', 'boletin-express'), $eid, (string) $entry['form_title'])); ?></h2>
                    <p class="description">
                        <?php echo esc_html(sprintf(__('Fecha: %1$s · IP: %2$s', 'boletin-express'), (string) $entry['created_at'], (string) $entry['ip_address'])); ?>
                    </p>
                </div>
                <a href="<?php echo esc_url($back_url); ?>" class="button">&larr; <?php esc_html_e('Volver a entradas', 'boletin-express'); ?></a>
            </div>

            <table class="form-table bexp-entry-detail-table" role="presentation">
                <?php foreach ($entry['fields'] as $field) : ?>
                    <?php
                    $label = (string) ($field['label'] ?? '');
                    $val = $field['value'] ?? '';
                    $type = (string) ($field['type'] ?? 'text');
                    ?>
                    <tr>
                        <th><?php echo esc_html($label); ?></th>
                        <td>
                            <?php if ($type === 'signature' && is_string($val) && str_starts_with($val, 'data:image/png;base64,')) : ?>
                                <img src="<?php echo esc_attr($val); ?>" alt="<?php esc_attr_e('Firma digital', 'boletin-express'); ?>" style="max-width:360px;border:1px solid #dcdcde;border-radius:6px;background:#fff;" />
                            <?php elseif ($type === 'file' && is_string($val) && $val !== '') : ?>
                                <a href="<?php echo esc_url($val); ?>" target="_blank" rel="noopener noreferrer" class="button button-small">
                                    <?php esc_html_e('Descargar archivo adjunto', 'boletin-express'); ?>
                                </a>
                            <?php elseif (is_array($val)) : ?>
                                <?php echo esc_html(implode(', ', array_map('strval', $val))); ?>
                            <?php else : ?>
                                <?php echo nl2br(esc_html((string) $val)); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="bexp-panel">
            <h2><?php esc_html_e('Notas internas', 'boletin-express'); ?></h2>
            <form method="post" class="bexp-stack-form">
                <?php wp_nonce_field('bexp_entry_action_nonce', 'bexp_nonce'); ?>
                <input type="hidden" name="bexp_admin_action" value="add_entry_note" />
                <input type="hidden" name="entry_id" value="<?php echo esc_attr((string) $eid); ?>" />
                <textarea name="note" rows="3" class="large-text" placeholder="<?php esc_attr_e('Escribe una nota interna sobre esta entrada...', 'boletin-express'); ?>" required></textarea>
                <div>
                    <button type="submit" class="button button-primary"><?php esc_html_e('Agregar nota', 'boletin-express'); ?></button>
                </div>
            </form>

            <?php if ($notes !== []) : ?>
                <ul class="bexp-notes-list">
                    <?php foreach ($notes as $n) : ?>
                        <li>
                            <p><?php echo nl2br(esc_html((string) $n->note)); ?></p>
                            <small><?php echo esc_html((string) $n->created_at); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Genera reportes gráficos de encuestas/sondeos (Rating, NPS, Radio, Select, Checkbox).
     *
     * @param array<string, mixed> $form
     */
    private function render_survey_report(array $form): void
    {
        $entries = $this->entries->get_by_form((int) $form['id']);
        if ($entries === []) {
            return;
        }

        $chartable_types = ['radio', 'select', 'checkbox', 'rating', 'nps'];
        $charts = [];

        foreach ($form['fields'] as $field) {
            $type = (string) ($field['type'] ?? '');
            if (!in_array($type, $chartable_types, true)) {
                continue;
            }
            $fid = (string) ($field['id'] ?? '');
            $counts = [];
            $total_votes = 0;
            $nps_promoters = 0;
            $nps_detractors = 0;

            foreach ($entries as $entry) {
                $val = $entry['fields'][$fid]['value'] ?? null;
                if ($val === null || $val === '' || $val === []) {
                    continue;
                }
                $vals = is_array($val) ? $val : [(string) $val];
                foreach ($vals as $v) {
                    $key = (string) $v;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                    $total_votes++;

                    if ($type === 'nps' && is_numeric($key)) {
                        $score = (int) $key;
                        if ($score >= 9) {
                            $nps_promoters++;
                        } elseif ($score <= 6) {
                            $nps_detractors++;
                        }
                    }
                }
            }

            if ($total_votes > 0) {
                arsort($counts);
                $charts[] = [
                    'label'     => (string) ($field['label'] ?? $fid),
                    'type'      => $type,
                    'counts'    => $counts,
                    'total'     => $total_votes,
                    'nps_score' => $type === 'nps' ? (int) round((($nps_promoters - $nps_detractors) / $total_votes) * 100) : null,
                ];
            }
        }

        if ($charts === []) {
            return;
        }
        ?>
        <div class="bexp-panel">
            <h2><?php echo esc_html(sprintf(__('Reportes y gráficos de encuesta — %s', 'boletin-express'), (string) $form['title'])); ?></h2>
            <div class="bexp-survey-grid">
                <?php foreach ($charts as $chart) : ?>
                    <div class="bexp-survey-card">
                        <h3><?php echo esc_html($chart['label']); ?></h3>
                        <?php if ($chart['nps_score'] !== null) : ?>
                            <p class="bexp-nps-badge">
                                <?php echo esc_html(sprintf(__('Puntaje NPS: %d (%d respuestas)', 'boletin-express'), $chart['nps_score'], $chart['total'])); ?>
                            </p>
                        <?php endif; ?>

                        <?php foreach ($chart['counts'] as $choice => $cnt) : ?>
                            <?php $pct = (int) round(($cnt / $chart['total']) * 100); ?>
                            <div class="bexp-bar-row">
                                <div class="bexp-bar-label">
                                    <span><?php echo esc_html($choice); ?></span>
                                    <span><?php echo esc_html($cnt . ' (' . $pct . '%)'); ?></span>
                                </div>
                                <div class="bexp-bar-track">
                                    <div class="bexp-bar-fill" style="width: <?php echo esc_attr((string) $pct); ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}
