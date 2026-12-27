<?php
/**
 * Vista de la pestaña Configuración.
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Core\Options;

defined('ABSPATH') || exit;

final class SettingsTab
{
    private Options $options;

    public function __construct(
        Options $options
    ) {
        $this->options = $options;
    }

    /**
     * Renderiza el formulario de configuración general del plugin.
     */
    public function render(): void
    {
        $settings = $this->options->all();
        $categories = get_categories(['hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC']);
        $allowed = is_array($settings['allowed_categories'] ?? null) ? array_map('intval', $settings['allowed_categories']) : [];
        $excluded = is_array($settings['excluded_categories'] ?? null) ? array_map('intval', $settings['excluded_categories']) : [];
        ?>
        <form method="post" class="bexp-settings-form">
            <?php wp_nonce_field('bexp_save_settings_nonce', 'bexp_nonce'); ?>
            <input type="hidden" name="bexp_admin_action" value="save_settings" />

            <div class="bexp-panel">
                <h2><?php esc_html_e('Diseño y textos del formulario', 'boletin-express'); ?></h2>
                <p class="description">
                    <?php esc_html_e('Inserta el formulario en cualquier entrada o página usando el shortcode', 'boletin-express'); ?>
                    <code>[boletin_wp]</code>
                    <?php esc_html_e('o el bloque de Gutenberg "Boletin WP".', 'boletin-express'); ?>
                </p>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="bexp-accent-color"><?php esc_html_e('Color de acento', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="color" id="bexp-accent-color" name="accent_color" value="<?php echo esc_attr((string) $settings['accent_color']); ?>" />
                            <p class="description"><?php esc_html_e('Se aplica al botón del formulario y al encabezado/botón de los correos HTML.', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-logo-url"><?php esc_html_e('URL del logo para correos (opcional)', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="url" id="bexp-logo-url" name="logo_url" class="regular-text" value="<?php echo esc_attr((string) $settings['logo_url']); ?>" placeholder="https://tusitio.com/logo.png" />
                            <p class="description"><?php esc_html_e('Si se deja vacío, se usará el logo del tema o el nombre del sitio.', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-form-title"><?php esc_html_e('Encabezado del formulario', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-form-title" name="form_title" class="regular-text" value="<?php echo esc_attr((string) $settings['form_title']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-form-description"><?php esc_html_e('Descripción del formulario', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-form-description" name="form_description" class="large-text" value="<?php echo esc_attr((string) $settings['form_description']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-name-placeholder"><?php esc_html_e('Placeholder de Nombre', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-name-placeholder" name="form_name_placeholder" class="regular-text" value="<?php echo esc_attr((string) $settings['form_name_placeholder']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-email-placeholder"><?php esc_html_e('Placeholder de Correo', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-email-placeholder" name="form_email_placeholder" class="regular-text" value="<?php echo esc_attr((string) $settings['form_email_placeholder']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-button-text"><?php esc_html_e('Texto del botón', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-button-text" name="form_button_text" class="regular-text" value="<?php echo esc_attr((string) $settings['form_button_text']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Doble Opt-in', 'boletin-express'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="double_opt_in" value="1" <?php checked(!empty($settings['double_opt_in'])); ?> />
                                <?php esc_html_e('Requerir confirmación por correo antes de activar al suscriptor', 'boletin-express'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Si está desactivado, los suscriptores pasan a estado Activo inmediatamente.', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="bexp-panel">
                <h2><?php esc_html_e('Envío automático, categorías y entregabilidad', 'boletin-express'); ?></h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="bexp-sender-name"><?php esc_html_e('Nombre del remitente', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-sender-name" name="sender_name" class="regular-text" value="<?php echo esc_attr((string) $settings['sender_name']); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-sender-email"><?php esc_html_e('Correo del remitente', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="email" id="bexp-sender-email" name="sender_email" class="regular-text" value="<?php echo esc_attr((string) $settings['sender_email']); ?>" />
                            <p class="description"><?php esc_html_e('Compatible con FluentSMTP, WP Mail SMTP o el SMTP de tu hosting mediante wp_mail().', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-excerpt-words"><?php esc_html_e('Palabras del extracto', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="number" id="bexp-excerpt-words" name="excerpt_words" min="10" max="150" value="<?php echo esc_attr((string) ((int) $settings['excerpt_words'])); ?>" class="small-text" />
                            <span><?php esc_html_e('palabras', 'boletin-express'); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-batch-size"><?php esc_html_e('Tamaño del lote WP-Cron', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="number" id="bexp-batch-size" name="batch_size" min="1" max="100" value="<?php echo esc_attr((string) ((int) $settings['batch_size'])); ?>" class="small-text" />
                            <span><?php esc_html_e('correos por ejecución (recomendado: 15–20)', 'boletin-express'); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-cron-interval"><?php esc_html_e('Frecuencia de la cola', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="number" id="bexp-cron-interval" name="cron_interval_minutes" min="1" max="60" value="<?php echo esc_attr((string) ((int) $settings['cron_interval_minutes'])); ?>" class="small-text" />
                            <span><?php esc_html_e('minutos entre lotes (recomendado: 5)', 'boletin-express'); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Categorías incluidas', 'boletin-express'); ?></th>
                        <td>
                            <div class="bexp-cat-grid">
                                <?php foreach ($categories as $cat) : ?>
                                    <label>
                                        <input type="checkbox" name="allowed_categories[]" value="<?php echo esc_attr((string) $cat->term_id); ?>" <?php checked(in_array((int) $cat->term_id, $allowed, true)); ?> />
                                        <?php echo esc_html($cat->name); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description"><?php esc_html_e('Si no marcas ninguna, se incluirán todas las categorías.', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Categorías excluidas', 'boletin-express'); ?></th>
                        <td>
                            <div class="bexp-cat-grid">
                                <?php foreach ($categories as $cat) : ?>
                                    <label>
                                        <input type="checkbox" name="excluded_categories[]" value="<?php echo esc_attr((string) $cat->term_id); ?>" <?php checked(in_array((int) $cat->term_id, $excluded, true)); ?> />
                                        <?php echo esc_html($cat->name); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description"><?php esc_html_e('Las entradas en cualquiera de estas categorías nunca se enviarán al boletín.', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Desinstalación', 'boletin-express'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked(!empty($settings['delete_data_on_uninstall'])); ?> />
                                <?php esc_html_e('Eliminar tablas de suscriptores, cola y ajustes al desinstalar el plugin', 'boletin-express'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
            </div>

            <p class="submit">
                <button type="submit" class="button button-primary button-large">
                    <?php esc_html_e('Guardar configuración', 'boletin-express'); ?>
                </button>
            </p>
        </form>
        <?php
    }
}
