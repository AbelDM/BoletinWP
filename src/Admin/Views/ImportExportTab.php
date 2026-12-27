<?php
/**
 * Vista de la pestaña Importar / Exportar (CSV con vista previa, Copy/Paste y descarga CSV/JSON/TXT).
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Admin\ImportExportService;
use BoletinExpress\Database\SubscriberRepository;

defined('ABSPATH') || exit;

final class ImportExportTab
{
    private SubscriberRepository $subscribers;
    private ImportExportService $import_export;

    public function __construct(
        SubscriberRepository $subscribers,
        ImportExportService $import_export
    ) {
        $this->subscribers = $subscribers;
        $this->import_export = $import_export;
    }

    /**
     * Renderiza los formularios de importación y exportación.
     *
     * @param array{imported: int, updated: int, duplicates: int, invalid: int, total: int}|null $summary Resumen de última importación.
     */
    public function render(?array $summary = null): void
    {
        $preview = $this->import_export->get_pending_csv_preview();
        $counts = $this->subscribers->count_by_status();

        $template_url = wp_nonce_url(
            admin_url('admin-post.php?action=bexp_download_csv_template'),
            'bexp_download_template_nonce',
            'bexp_nonce'
        );
        ?>
        <?php if ($summary !== null) : ?>
            <div class="bexp-panel bexp-summary-panel">
                <h2><?php esc_html_e('Resumen de importación en lote', 'boletin-express'); ?></h2>
                <div class="bexp-kpi-grid">
                    <div class="bexp-kpi-card">
                        <span class="bexp-kpi-label"><?php esc_html_e('Procesados', 'boletin-express'); ?></span>
                        <strong class="bexp-kpi-value"><?php echo esc_html((string) $summary['total']); ?></strong>
                    </div>
                    <div class="bexp-kpi-card is-green">
                        <span class="bexp-kpi-label"><?php esc_html_e('Importados', 'boletin-express'); ?></span>
                        <strong class="bexp-kpi-value"><?php echo esc_html((string) $summary['imported']); ?></strong>
                    </div>
                    <div class="bexp-kpi-card">
                        <span class="bexp-kpi-label"><?php esc_html_e('Actualizados', 'boletin-express'); ?></span>
                        <strong class="bexp-kpi-value"><?php echo esc_html((string) $summary['updated']); ?></strong>
                    </div>
                    <div class="bexp-kpi-card is-amber">
                        <span class="bexp-kpi-label"><?php esc_html_e('Duplicados omitidos', 'boletin-express'); ?></span>
                        <strong class="bexp-kpi-value"><?php echo esc_html((string) $summary['duplicates']); ?></strong>
                    </div>
                    <div class="bexp-kpi-card is-red">
                        <span class="bexp-kpi-label"><?php esc_html_e('Inválidos rechazados', 'boletin-express'); ?></span>
                        <strong class="bexp-kpi-value"><?php echo esc_html((string) $summary['invalid']); ?></strong>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="bexp-two-col">
            <div class="bexp-panel">
                <div class="bexp-panel-head">
                    <h2><?php esc_html_e('1. Importación desde archivo CSV', 'boletin-express'); ?></h2>
                    <a href="<?php echo esc_url($template_url); ?>" class="button button-secondary">
                        <?php esc_html_e('Descargar plantilla CSV de ejemplo', 'boletin-express'); ?>
                    </a>
                </div>

                <?php if ($preview === null) : ?>
                    <p class="description">
                        <?php esc_html_e('Sube un archivo .csv (máx. 5 MB). Detectaremos automáticamente el delimitador (, o ;) y podrás mapear las columnas antes de importar.', 'boletin-express'); ?>
                    </p>
                    <form method="post" enctype="multipart/form-data" class="bexp-stack-form">
                        <?php wp_nonce_field('bexp_upload_csv_nonce', 'bexp_nonce'); ?>
                        <input type="hidden" name="bexp_admin_action" value="upload_csv" />
                        <input type="file" name="bexp_csv_file" accept=".csv,text/csv" required />
                        <div>
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Subir y ver vista previa', 'boletin-express'); ?>
                            </button>
                        </div>
                    </form>
                <?php else : ?>
                    <?php
                    $rows = is_array($preview['rows']) ? $preview['rows'] : [];
                    $preview_rows = array_slice($rows, 0, 5);
                    $max_cols = (int) ($preview['max_columns'] ?? 1);
                    $guessed_email = (int) ($preview['guessed_email'] ?? 0);
                    $guessed_name = (int) ($preview['guessed_name'] ?? -1);
                    $has_header = !empty($preview['has_header']);
                    ?>
                    <p>
                        <strong><?php esc_html_e('Archivo:', 'boletin-express'); ?></strong>
                        <code><?php echo esc_html((string) ($preview['filename'] ?? 'archivo.csv')); ?></code>
                        &middot;
                        <strong><?php esc_html_e('Filas:', 'boletin-express'); ?></strong>
                        <?php echo esc_html((string) ($preview['total_rows'] ?? 0)); ?>
                        &middot;
                        <strong><?php esc_html_e('Delimitador detectado:', 'boletin-express'); ?></strong>
                        <code><?php echo esc_html((string) ($preview['delimiter'] ?? ',')); ?></code>
                    </p>

                    <div class="bexp-table-scroll">
                        <table class="widefat striped bexp-preview-table">
                            <thead>
                                <tr>
                                    <?php for ($col = 0; $col < $max_cols; $col++) : ?>
                                        <th><?php echo esc_html(sprintf(__('Columna %d', 'boletin-express'), $col + 1)); ?></th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($preview_rows as $p_row) : ?>
                                    <tr>
                                        <?php for ($col = 0; $col < $max_cols; $col++) : ?>
                                            <td><?php echo esc_html((string) ($p_row[$col] ?? '')); ?></td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <form method="post" class="bexp-stack-form bexp-mt-16">
                        <?php wp_nonce_field('bexp_commit_csv_nonce', 'bexp_nonce'); ?>

                        <div class="bexp-form-grid">
                            <label>
                                <span><?php esc_html_e('Columna de Correo (obligatorio)', 'boletin-express'); ?></span>
                                <select name="email_column" required>
                                    <?php for ($col = 0; $col < $max_cols; $col++) : ?>
                                        <option value="<?php echo esc_attr((string) $col); ?>" <?php selected($guessed_email, $col); ?>>
                                            <?php
                                            $sample = isset($rows[0][$col]) ? ' (' . mb_substr((string) $rows[0][$col], 0, 28) . ')' : '';
                                            echo esc_html(sprintf(__('Columna %d', 'boletin-express'), $col + 1) . $sample);
                                            ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </label>

                            <label>
                                <span><?php esc_html_e('Columna de Nombre (opcional)', 'boletin-express'); ?></span>
                                <select name="name_column">
                                    <option value="-1" <?php selected($guessed_name, -1); ?>><?php esc_html_e('— Sin columna de nombre —', 'boletin-express'); ?></option>
                                    <?php for ($col = 0; $col < $max_cols; $col++) : ?>
                                        <option value="<?php echo esc_attr((string) $col); ?>" <?php selected($guessed_name, $col); ?>>
                                            <?php
                                            $sample = isset($rows[0][$col]) ? ' (' . mb_substr((string) $rows[0][$col], 0, 28) . ')' : '';
                                            echo esc_html(sprintf(__('Columna %d', 'boletin-express'), $col + 1) . $sample);
                                            ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </label>

                            <label>
                                <span><?php esc_html_e('Si el correo ya existe', 'boletin-express'); ?></span>
                                <select name="duplicate_mode">
                                    <option value="skip"><?php esc_html_e('Omitir duplicados', 'boletin-express'); ?></option>
                                    <option value="update"><?php esc_html_e('Actualizar nombre y estado', 'boletin-express'); ?></option>
                                </select>
                            </label>

                            <label>
                                <span><?php esc_html_e('Estado inicial', 'boletin-express'); ?></span>
                                <select name="initial_status">
                                    <option value="active"><?php esc_html_e('Activo', 'boletin-express'); ?></option>
                                    <option value="pending"><?php esc_html_e('Pendiente', 'boletin-express'); ?></option>
                                </select>
                            </label>
                        </div>

                        <label class="bexp-checkbox-inline">
                            <input type="checkbox" name="skip_header" value="1" <?php checked($has_header); ?> />
                            <span><?php esc_html_e('Omitir la primera fila (contiene encabezados)', 'boletin-express'); ?></span>
                        </label>

                        <div class="bexp-btn-row">
                            <button type="submit" name="bexp_admin_action" value="commit_csv" class="button button-primary">
                                <?php esc_html_e('Confirmar e importar CSV', 'boletin-express'); ?>
                            </button>
                            <button type="submit" name="bexp_admin_action" value="cancel_csv" class="button button-secondary">
                                <?php esc_html_e('Cancelar vista previa', 'boletin-express'); ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="bexp-panel">
                <h2><?php esc_html_e('2. Importación rápida por texto (Copy/Paste)', 'boletin-express'); ?></h2>
                <p class="description">
                    <?php esc_html_e('Pega un suscriptor por línea. Formatos aceptados: "Juan Pérez, juan@correo.com", "Juan Pérez; juan@correo.com", "Juan Pérez <juan@correo.com>" o solo "juan@correo.com".', 'boletin-express'); ?>
                </p>

                <form method="post" class="bexp-stack-form">
                    <?php wp_nonce_field('bexp_import_paste_nonce', 'bexp_nonce'); ?>
                    <input type="hidden" name="bexp_admin_action" value="import_paste" />

                    <textarea
                        name="paste_list"
                        rows="7"
                        class="large-text code"
                        placeholder="<?php echo esc_attr("Juan Pérez, juan@correo.com\nMaria Lopez, maria@correo.com\nsolo@correo.com"); ?>"
                        required
                    ></textarea>

                    <div class="bexp-form-grid">
                        <label>
                            <span><?php esc_html_e('Si el correo ya existe', 'boletin-express'); ?></span>
                            <select name="duplicate_mode">
                                <option value="skip"><?php esc_html_e('Omitir duplicados', 'boletin-express'); ?></option>
                                <option value="update"><?php esc_html_e('Actualizar existentes', 'boletin-express'); ?></option>
                            </select>
                        </label>

                        <label>
                            <span><?php esc_html_e('Estado inicial', 'boletin-express'); ?></span>
                            <select name="initial_status">
                                <option value="active"><?php esc_html_e('Activo', 'boletin-express'); ?></option>
                                <option value="pending"><?php esc_html_e('Pendiente', 'boletin-express'); ?></option>
                            </select>
                        </label>
                    </div>

                    <div>
                        <button type="submit" class="button button-primary">
                            <?php esc_html_e('Importar lista de texto', 'boletin-express'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="bexp-panel">
            <h2><?php esc_html_e('3. Exportación en 1 clic', 'boletin-express'); ?></h2>
            <p class="description">
                <?php esc_html_e('Exporta toda tu base de suscriptores o filtra por estado específico. El archivo CSV incluye BOM UTF-8 para abrir tildes y eñes correctamente en Microsoft Excel.', 'boletin-express'); ?>
            </p>

            <form method="get" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="bexp-export-form">
                <input type="hidden" name="action" value="bexp_export_subscribers" />
                <input type="hidden" name="bexp_nonce" value="<?php echo esc_attr(wp_create_nonce('bexp_export_subscribers_nonce')); ?>" />

                <label>
                    <span><?php esc_html_e('Filtrar por estado:', 'boletin-express'); ?></span>
                    <select name="status">
                        <option value="all"><?php echo esc_html(sprintf(__('Todos (%d)', 'boletin-express'), $counts['all'])); ?></option>
                        <option value="active"><?php echo esc_html(sprintf(__('Solo Activos (%d)', 'boletin-express'), $counts['active'])); ?></option>
                        <option value="pending"><?php echo esc_html(sprintf(__('Solo Pendientes (%d)', 'boletin-express'), $counts['pending'])); ?></option>
                        <option value="unsubscribed"><?php echo esc_html(sprintf(__('Solo Cancelados (%d)', 'boletin-express'), $counts['unsubscribed'])); ?></option>
                    </select>
                </label>

                <div class="bexp-btn-row">
                    <button type="submit" name="format" value="csv" class="button button-primary">
                        <?php esc_html_e('Exportar CSV (Excel UTF-8)', 'boletin-express'); ?>
                    </button>
                    <button type="submit" name="format" value="json" class="button button-secondary">
                        <?php esc_html_e('Exportar JSON (Respaldo completo)', 'boletin-express'); ?>
                    </button>
                    <button type="submit" name="format" value="txt" class="button button-secondary">
                        <?php esc_html_e('Exportar TXT (Solo correos)', 'boletin-express'); ?>
                    </button>
                </div>
            </form>
        </div>
        <?php
    }
}
