<?php
/**
 * Vista de la pestaña Formularios: listado, biblioteca de plantillas y Constructor Visual Drag & Drop.
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Admin\AdminPage;
use BoletinExpress\Database\FormRepository;
use BoletinExpress\Forms\FieldRegistry;
use BoletinExpress\Forms\TemplateLibrary;

defined('ABSPATH') || exit;

final class FormsTab
{
    private FormRepository $forms;

    public function __construct(
        FormRepository $forms
    ) {
        $this->forms = $forms;
    }

    /**
     * Renderiza la lista de formularios o el constructor visual si viene ?builder=ID.
     */
    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $builder_id = isset($_GET['builder']) ? absint($_GET['builder']) : 0;

        if ($builder_id > 0) {
            $form = $this->forms->find($builder_id);
            if ($form !== null) {
                $this->render_builder($form);
                return;
            }
        }

        $this->render_list_and_templates();
    }

    /**
     * Renderiza el listado de formularios y la galería de plantillas prediseñadas.
     */
    private function render_list_and_templates(): void
    {
        $result = $this->forms->query(['per_page' => 50]);
        $items = $result['items'];
        $templates = TemplateLibrary::all();
        $base_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG);
        ?>
        <div class="bexp-panel">
            <div class="bexp-panel-head">
                <div>
                    <h2><?php esc_html_e('Tus formularios', 'boletin-express'); ?></h2>
                    <p class="description">
                        <?php esc_html_e('Inserta cualquier formulario con su shortcode [boletin_wp_form id="X"]. El formulario rápido del boletín sigue disponible con [boletin_wp].', 'boletin-express'); ?>
                    </p>
                </div>
                <a href="#bexp-templates-gallery" class="button button-primary">
                    <?php esc_html_e('+ Nuevo formulario desde plantilla', 'boletin-express'); ?>
                </a>
            </div>

            <table class="wp-list-table widefat fixed striped bexp-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Nombre', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Shortcode', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Entradas', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Estado', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Actualizado', 'boletin-express'); ?></th>
                        <th><?php esc_html_e('Acciones', 'boletin-express'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []) : ?>
                        <tr>
                            <td colspan="6" class="bexp-empty-row">
                                <?php esc_html_e('Aún no has creado formularios avanzados. Elige una plantilla abajo para empezar en 1 clic.', 'boletin-express'); ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($items as $form) : ?>
                            <?php
                            $fid = (int) $form['id'];
                            $edit_url = add_query_arg(['tab' => 'forms', 'builder' => $fid], $base_url);
                            $entries_url = add_query_arg(['tab' => 'entries', 'form_id' => $fid], $base_url);
                            $shortcode = '[boletin_wp_form id="' . $fid . '"]';
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url($edit_url); ?>"><strong><?php echo esc_html((string) $form['title']); ?></strong></a>
                                </td>
                                <td><code><?php echo esc_html($shortcode); ?></code></td>
                                <td>
                                    <a href="<?php echo esc_url($entries_url); ?>">
                                        <strong><?php echo esc_html((string) $form['entries_count']); ?></strong>
                                    </a>
                                </td>
                                <td>
                                    <span class="bexp-badge bexp-badge-<?php echo $form['status'] === 'published' ? 'active' : 'pending'; ?>">
                                        <?php echo $form['status'] === 'published' ? esc_html__('Publicado', 'boletin-express') : esc_html__('Borrador', 'boletin-express'); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html((string) $form['updated_at']); ?></td>
                                <td class="bexp-row-actions">
                                    <a href="<?php echo esc_url($edit_url); ?>" class="button button-small button-primary">
                                        <?php esc_html_e('Editar', 'boletin-express'); ?>
                                    </a>
                                    <a href="<?php echo esc_url($entries_url); ?>" class="button button-small">
                                        <?php esc_html_e('Entradas', 'boletin-express'); ?>
                                    </a>
                                    <form method="post" class="bexp-inline-action">
                                        <?php wp_nonce_field('bexp_form_action_nonce', 'bexp_nonce'); ?>
                                        <input type="hidden" name="bexp_admin_action" value="duplicate_form" />
                                        <input type="hidden" name="form_id" value="<?php echo esc_attr((string) $fid); ?>" />
                                        <button type="submit" class="button button-small"><?php esc_html_e('Duplicar', 'boletin-express'); ?></button>
                                    </form>
                                    <form method="post" class="bexp-inline-action">
                                        <?php wp_nonce_field('bexp_form_action_nonce', 'bexp_nonce'); ?>
                                        <input type="hidden" name="bexp_admin_action" value="delete_form" />
                                        <input type="hidden" name="form_id" value="<?php echo esc_attr((string) $fid); ?>" />
                                        <button
                                            type="submit"
                                            class="button button-small button-link-delete"
                                            data-bexp-confirm="<?php esc_attr_e('¿Eliminar este formulario y todas sus entradas?', 'boletin-express'); ?>"
                                        >
                                            <?php esc_html_e('Eliminar', 'boletin-express'); ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="bexp-panel" id="bexp-templates-gallery">
            <h2><?php esc_html_e('Biblioteca de plantillas prediseñadas', 'boletin-express'); ?></h2>
            <p class="description">
                <?php esc_html_e('Crea un formulario profesional en 1 clic y personalízalo con el constructor visual Drag & Drop.', 'boletin-express'); ?>
            </p>

            <div class="bexp-template-grid">
                <?php foreach ($templates as $key => $tpl) : ?>
                    <div class="bexp-template-card">
                        <span class="bexp-template-cat"><?php echo esc_html((string) $tpl['category']); ?></span>
                        <h3><?php echo esc_html((string) $tpl['name']); ?></h3>
                        <p><?php echo esc_html((string) $tpl['description']); ?></p>
                        <form method="post">
                            <?php wp_nonce_field('bexp_form_action_nonce', 'bexp_nonce'); ?>
                            <input type="hidden" name="bexp_admin_action" value="create_from_template" />
                            <input type="hidden" name="template_key" value="<?php echo esc_attr($key); ?>" />
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Usar plantilla', 'boletin-express'); ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Renderiza el Constructor Visual Drag & Drop de 3 paneles estilo WPForms.
     *
     * @param array<string, mixed> $form
     */
    private function render_builder(array $form): void
    {
        $fid = (int) $form['id'];
        $field_types = FieldRegistry::types();
        $settings = FieldRegistry::sanitize_settings(is_array($form['settings'] ?? null) ? $form['settings'] : []);
        $back_url = admin_url('admin.php?page=' . AdminPage::MENU_SLUG . '&tab=forms');

        $builder_bootstrap = [
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('bexp_builder_nonce'),
            'formId'     => $fid,
            'title'      => (string) $form['title'],
            'status'     => (string) $form['status'],
            'fields'     => is_array($form['fields'] ?? null) ? $form['fields'] : [],
            'settings'   => $settings,
            'fieldTypes' => $field_types,
        ];
        ?>
        <div class="bexp-builder-shell" id="bexp-builder-root" data-bootstrap="<?php echo esc_attr((string) wp_json_encode($builder_bootstrap)); ?>">
            <div class="bexp-builder-topbar">
                <div class="bexp-builder-topbar-left">
                    <a href="<?php echo esc_url($back_url); ?>" class="button">&larr; <?php esc_html_e('Formularios', 'boletin-express'); ?></a>
                    <input type="text" id="bexp-b-title" value="<?php echo esc_attr((string) $form['title']); ?>" class="bexp-b-title-input" placeholder="<?php esc_attr_e('Título del formulario', 'boletin-express'); ?>" />
                    <select id="bexp-b-status">
                        <option value="published" <?php selected($form['status'], 'published'); ?>><?php esc_html_e('Publicado', 'boletin-express'); ?></option>
                        <option value="draft" <?php selected($form['status'], 'draft'); ?>><?php esc_html_e('Borrador', 'boletin-express'); ?></option>
                    </select>
                </div>
                <div class="bexp-builder-topbar-right">
                    <code class="bexp-shortcode-pill">[boletin_wp_form id="<?php echo esc_attr((string) $fid); ?>"]</code>
                    <span id="bexp-b-save-status" class="bexp-save-status"></span>
                    <button type="button" id="bexp-b-save" class="button button-primary button-large">
                        <?php esc_html_e('Guardar formulario', 'boletin-express'); ?>
                    </button>
                </div>
            </div>

            <div class="bexp-builder-workspace">
                <aside class="bexp-builder-left">
                    <div class="bexp-builder-mode-tabs">
                        <button type="button" class="bexp-mode-btn is-active" data-bexp-left-tab="fields">
                            <?php esc_html_e('Campos', 'boletin-express'); ?>
                        </button>
                        <button type="button" class="bexp-mode-btn" data-bexp-left-tab="settings">
                            <?php esc_html_e('Ajustes Pro', 'boletin-express'); ?>
                        </button>
                    </div>

                    <div class="bexp-left-pane is-active" data-bexp-pane="fields">
                        <h4><?php esc_html_e('Campos Estándar', 'boletin-express'); ?></h4>
                        <div class="bexp-palette-grid">
                            <?php foreach ($field_types as $type_key => $meta) : ?>
                                <?php if ($meta['category'] !== 'standard') { continue; } ?>
                                <button type="button" class="bexp-palette-item" draggable="true" data-add-type="<?php echo esc_attr($type_key); ?>">
                                    <span class="dashicons <?php echo esc_attr((string) $meta['icon']); ?>"></span>
                                    <span><?php echo esc_html((string) $meta['label']); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <h4><?php esc_html_e('Campos Avanzados / Pro', 'boletin-express'); ?></h4>
                        <div class="bexp-palette-grid">
                            <?php foreach ($field_types as $type_key => $meta) : ?>
                                <?php if ($meta['category'] !== 'pro') { continue; } ?>
                                <button type="button" class="bexp-palette-item is-pro" draggable="true" data-add-type="<?php echo esc_attr($type_key); ?>">
                                    <span class="dashicons <?php echo esc_attr((string) $meta['icon']); ?>"></span>
                                    <span><?php echo esc_html((string) $meta['label']); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="bexp-left-pane" data-bexp-pane="settings" id="bexp-form-settings-panel">
                        <!-- Renderizado dinámicamente por builder.js -->
                    </div>
                </aside>

                <main class="bexp-builder-canvas-wrap">
                    <div class="bexp-builder-canvas" id="bexp-b-canvas">
                        <!-- Campos interactivos Drag & Drop renderizados por builder.js -->
                    </div>
                </main>

                <aside class="bexp-builder-right" id="bexp-b-inspector">
                    <div class="bexp-inspector-empty">
                        <p><?php esc_html_e('Selecciona un campo en el lienzo para editar sus propiedades, opciones y lógica condicional.', 'boletin-express'); ?></p>
                    </div>
                </aside>
            </div>
        </div>
        <?php
    }
}
