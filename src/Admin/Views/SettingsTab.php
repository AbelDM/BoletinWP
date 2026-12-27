<?php
/**
 * Vista de la pestaña Configuración.
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Automation\PostPublisher;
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

        $public_types = PostPublisher::discover_post_types();
        $enabled_post_types = is_array($settings['enabled_post_types'] ?? null) && $settings['enabled_post_types'] !== []
            ? array_map('sanitize_key', $settings['enabled_post_types'])
            : ['post'];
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
                        <th scope="row"><?php esc_html_e('Visibilidad en el formulario', 'boletin-express'); ?></th>
                        <td>
                            <label style="display:block;margin-bottom:6px;">
                                <input type="checkbox" name="show_form_title" value="1" <?php checked(!empty($settings['show_form_title'])); ?> />
                                <?php esc_html_e('Mostrar título del formulario', 'boletin-express'); ?>
                            </label>
                            <label style="display:block;">
                                <input type="checkbox" name="show_field_labels" value="1" <?php checked(!empty($settings['show_field_labels'])); ?> />
                                <?php esc_html_e('Mostrar nombre de los campos (etiquetas)', 'boletin-express'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Estilo del título', 'boletin-express'); ?></th>
                        <td style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
                            <label><?php esc_html_e('Color:', 'boletin-express'); ?> <input type="color" name="title_color" value="<?php echo esc_attr((string) $settings['title_color']); ?>" /></label>
                            <label><?php esc_html_e('Tamaño (px):', 'boletin-express'); ?> <input type="number" name="title_size" min="12" max="48" class="small-text" value="<?php echo esc_attr((string) ((int) $settings['title_size'])); ?>" /></label>
                            <label><?php esc_html_e('Grosor:', 'boletin-express'); ?>
                                <select name="title_weight">
                                    <?php foreach (['400' => 'Normal (400)', '500' => 'Medio (500)', '600' => 'Semi-negrita (600)', '700' => 'Negrita (700)', '800' => 'Extra (800)'] as $w => $lbl) : ?>
                                        <option value="<?php echo esc_attr($w); ?>" <?php selected((string) $settings['title_weight'], $w); ?>><?php echo esc_html($lbl); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Colores y Hover del botón', 'boletin-express'); ?></th>
                        <td style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
                            <label><?php esc_html_e('Fondo:', 'boletin-express'); ?> <input type="color" name="btn_bg_color" value="<?php echo esc_attr((string) $settings['btn_bg_color']); ?>" /></label>
                            <label><?php esc_html_e('Fondo Hover:', 'boletin-express'); ?> <input type="color" name="btn_hover_bg_color" value="<?php echo esc_attr((string) $settings['btn_hover_bg_color']); ?>" /></label>
                            <label><?php esc_html_e('Texto:', 'boletin-express'); ?> <input type="color" name="btn_text_color" value="<?php echo esc_attr((string) $settings['btn_text_color']); ?>" /></label>
                            <label><?php esc_html_e('Texto Hover:', 'boletin-express'); ?> <input type="color" name="btn_hover_text_color" value="<?php echo esc_attr((string) $settings['btn_hover_text_color']); ?>" /></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Tipografía y animación del botón', 'boletin-express'); ?></th>
                        <td style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
                            <label><?php esc_html_e('Tamaño (px):', 'boletin-express'); ?> <input type="number" name="btn_font_size" min="11" max="28" class="small-text" value="<?php echo esc_attr((string) ((int) $settings['btn_font_size'])); ?>" /></label>
                            <label><?php esc_html_e('Grosor:', 'boletin-express'); ?>
                                <select name="btn_font_weight">
                                    <?php foreach (['400' => 'Normal (400)', '500' => 'Medio (500)', '600' => 'Semi-negrita (600)', '700' => 'Negrita (700)', '800' => 'Extra (800)'] as $w => $lbl) : ?>
                                        <option value="<?php echo esc_attr($w); ?>" <?php selected((string) $settings['btn_font_weight'], $w); ?>><?php echo esc_html($lbl); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label><?php esc_html_e('Animación Hover:', 'boletin-express'); ?>
                                <select name="btn_animation">
                                    <option value="lift" <?php selected((string) $settings['btn_animation'], 'lift'); ?>><?php esc_html_e('Elevar suave (Lift)', 'boletin-express'); ?></option>
                                    <option value="shine" <?php selected((string) $settings['btn_animation'], 'shine'); ?>><?php esc_html_e('Brillo deslizante (Shine)', 'boletin-express'); ?></option>
                                    <option value="glow" <?php selected((string) $settings['btn_animation'], 'glow'); ?>><?php esc_html_e('Resplandor (Glow)', 'boletin-express'); ?></option>
                                    <option value="scale" <?php selected((string) $settings['btn_animation'], 'scale'); ?>><?php esc_html_e('Zoom suave (Scale)', 'boletin-express'); ?></option>
                                    <option value="pulse" <?php selected((string) $settings['btn_animation'], 'pulse'); ?>><?php esc_html_e('Pulso (Pulse)', 'boletin-express'); ?></option>
                                    <option value="none" <?php selected((string) $settings['btn_animation'], 'none'); ?>><?php esc_html_e('Sin animación', 'boletin-express'); ?></option>
                                </select>
                            </label>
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
                        <th scope="row"><?php esc_html_e('Tipos de contenido (CPTs) que se envían al boletín', 'boletin-express'); ?></th>
                        <td>
                            <div class="bexp-cat-grid">
                                <?php foreach ($public_types as $pt_slug => $pt_obj) : ?>
                                    <label>
                                        <input type="checkbox" name="enabled_post_types[]" value="<?php echo esc_attr((string) $pt_slug); ?>" <?php checked(in_array((string) $pt_slug, $enabled_post_types, true)); ?> />
                                        <span><?php echo esc_html((string) $pt_obj->labels->name); ?> <code>(<?php echo esc_html((string) $pt_slug); ?>)</code></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description">
                                <?php esc_html_e('Se detectan automáticamente todos los CPTs públicos y con interfaz en el admin (Entradas, Eventos, Convocatorias, Podcast/Audios, Biblioteca, etc.).', 'boletin-express'); ?>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="bexp-extra-post-types"><strong><?php esc_html_e('Slugs de CPT adicionales (opcional, separados por coma):', 'boletin-express'); ?></strong></label><br />
                                <input type="text" id="bexp-extra-post-types" name="extra_post_types" class="regular-text" value="<?php echo esc_attr((string) ($settings['extra_post_types'] ?? '')); ?>" placeholder="podcast, biblioteca, empleo" />
                            </p>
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

            <div class="bexp-panel">
                <h2><?php esc_html_e('Resumen Mensual Automático (Recopilación del mes)', 'boletin-express'); ?></h2>
                <p class="description">
                    <?php esc_html_e('Además del envío al publicar cada contenido, Boletin WP puede recopilar automáticamente todo lo publicado en el mes y enviar un correo resumen a todos los suscriptores activos.', 'boletin-express'); ?>
                </p>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Activar resumen mensual', 'boletin-express'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="monthly_digest_enabled" value="1" <?php checked(!empty($settings['monthly_digest_enabled'])); ?> />
                                <?php esc_html_e('Enviar automáticamente una recopilación mensual de todo lo publicado', 'boletin-express'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-digest-day"><?php esc_html_e('Día de envío automático', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="number" id="bexp-digest-day" name="monthly_digest_day" min="1" max="28" class="small-text" value="<?php echo esc_attr((string) ((int) ($settings['monthly_digest_day'] ?? 1))); ?>" />
                            <span><?php esc_html_e('de cada mes (recopila todo lo publicado durante el mes anterior)', 'boletin-express'); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-digest-subject"><?php esc_html_e('Asunto del resumen', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-digest-subject" name="monthly_digest_subject" class="regular-text" value="<?php echo esc_attr((string) ($settings['monthly_digest_subject'] ?? '')); ?>" />
                            <p class="description"><?php esc_html_e('Variables disponibles: {mes}, {sitio}', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-digest-intro"><?php esc_html_e('Texto introductorio', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="text" id="bexp-digest-intro" name="monthly_digest_intro" class="large-text" value="<?php echo esc_attr((string) ($settings['monthly_digest_intro'] ?? '')); ?>" />
                            <p class="description"><?php esc_html_e('Variables disponibles: {nombre}, {mes}, {sitio}', 'boletin-express'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bexp-digest-max"><?php esc_html_e('Máximo de publicaciones por resumen', 'boletin-express'); ?></label></th>
                        <td>
                            <input type="number" id="bexp-digest-max" name="monthly_digest_max_items" min="5" max="50" class="small-text" value="<?php echo esc_attr((string) ((int) ($settings['monthly_digest_max_items'] ?? 20))); ?>" />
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

        <div class="bexp-panel">
            <h2><?php esc_html_e('Probar o enviar recopilación mensual manualmente', 'boletin-express'); ?></h2>
            <p class="description">
                <?php esc_html_e('Puedes enviar una prueba a tu correo de administrador o encolar inmediatamente el resumen del mes actual o del mes anterior.', 'boletin-express'); ?>
            </p>
            <form method="post" class="bexp-inline-form">
                <?php wp_nonce_field('bexp_monthly_digest_nonce', 'bexp_nonce'); ?>
                <label>
                    <span><?php esc_html_e('Mes a recopilar:', 'boletin-express'); ?></span>
                    <select name="digest_period">
                        <option value="current"><?php esc_html_e('Mes actual', 'boletin-express'); ?></option>
                        <option value="previous"><?php esc_html_e('Mes anterior', 'boletin-express'); ?></option>
                    </select>
                </label>
                <button type="submit" name="bexp_admin_action" value="send_digest_test" class="button button-secondary">
                    <?php esc_html_e('Enviar prueba al administrador', 'boletin-express'); ?>
                </button>
                <button
                    type="submit"
                    name="bexp_admin_action"
                    value="enqueue_digest_now"
                    class="button button-primary"
                    data-bexp-confirm="<?php esc_attr_e('¿Encolar ahora el resumen mensual para todos los suscriptores activos?', 'boletin-express'); ?>"
                >
                    <?php esc_html_e('Encolar resumen mensual ahora', 'boletin-express'); ?>
                </button>
            </form>
        </div>
        <?php
    }
}
