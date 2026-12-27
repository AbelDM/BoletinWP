<?php
/**
 * Vista de la pestaña Diseñador de Boletín con vista previa en vivo (Escritorio y Móvil).
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Core\Options;
use BoletinExpress\Mail\EmailTemplate;

defined('ABSPATH') || exit;

final class NewsletterDesignerTab
{
    private Options $options;
    private EmailTemplate $template;

    public function __construct(
        Options $options,
        EmailTemplate $template
    ) {
        $this->options = $options;
        $this->template = $template;
    }

    /**
     * Renderiza el diseñador visual del boletín y la vista previa interactiva.
     */
    public function render(): void
    {
        $settings = $this->options->all();
        $enabled_types = is_array($settings['enabled_post_types'] ?? null) && $settings['enabled_post_types'] !== []
            ? array_map('sanitize_key', $settings['enabled_post_types'])
            : ['post'];

        $recent_posts = get_posts([
            'post_type'      => $enabled_types,
            'post_status'    => 'publish',
            'posts_per_page' => 20,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        $weight_options = [
            '400' => __('Normal (400)', 'boletin-express'),
            '500' => __('Medio (500)', 'boletin-express'),
            '600' => __('Semi-negrita (600)', 'boletin-express'),
            '700' => __('Negrita (700)', 'boletin-express'),
            '800' => __('Extra (800)', 'boletin-express'),
        ];

        $admin_email = (string) get_option('admin_email', '');
        $sender_name = (string) ($settings['sender_name'] ?? get_bloginfo('name'));
        $sender_email = (string) ($settings['sender_email'] ?? $admin_email);

        $first_post_id = !empty($recent_posts) && $recent_posts[0] instanceof \WP_Post ? $recent_posts[0]->ID : 0;
        ?>
        <div
            class="bexp-designer-shell"
            id="bexp-newsletter-designer"
            data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('bexp_newsletter_designer_nonce')); ?>"
        >
            <form method="post" class="bexp-designer-controls" id="bexp-designer-form">
                <?php wp_nonce_field('bexp_save_email_design_nonce', 'bexp_nonce'); ?>
                <input type="hidden" name="bexp_admin_action" value="save_email_design" />

                <div class="bexp-designer-section">
                    <h3><?php esc_html_e('Entrada para vista previa', 'boletin-express'); ?></h3>
                    <div class="bexp-inspector-group">
                        <label for="bexp-d-post"><?php esc_html_e('Previsualizar con una entrada real', 'boletin-express'); ?></label>
                        <select id="bexp-d-post" name="preview_post_id" data-bexp-live>
                            <option value="0"><?php esc_html_e('— Entrada de ejemplo —', 'boletin-express'); ?></option>
                            <?php foreach ($recent_posts as $p) : ?>
                                <?php
                                $pto = get_post_type_object($p->post_type);
                                $pt_label = ($pto && !empty($pto->labels->singular_name)) ? (string) $pto->labels->singular_name : $p->post_type;
                                ?>
                                <option value="<?php echo esc_attr((string) $p->ID); ?>" <?php selected($first_post_id, $p->ID); ?>>
                                    <?php echo esc_html('[' . $pt_label . '] ' . get_the_title($p)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="bexp-designer-section">
                    <h3><?php esc_html_e('1. Cabecera, Logo, Título y Descripción', 'boletin-express'); ?></h3>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('URL del logo (opcional)', 'boletin-express'); ?></label>
                        <input type="url" name="logo_url" value="<?php echo esc_attr((string) $settings['logo_url']); ?>" placeholder="https://tusitio.com/logo.png" data-bexp-live />
                    </div>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Alto del logo (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_logo_height" min="20" max="180" value="<?php echo esc_attr((string) ((int) $settings['email_logo_height'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Fondo cabecera', 'boletin-express'); ?></label>
                            <input type="color" name="email_header_bg" value="<?php echo esc_attr((string) $settings['email_header_bg']); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Alineación cabecera', 'boletin-express'); ?></label>
                        <select name="email_header_align" data-bexp-live>
                            <option value="left" <?php selected((string) $settings['email_header_align'], 'left'); ?>><?php esc_html_e('Izquierda', 'boletin-express'); ?></option>
                            <option value="center" <?php selected((string) $settings['email_header_align'], 'center'); ?>><?php esc_html_e('Centrada', 'boletin-express'); ?></option>
                            <option value="right" <?php selected((string) $settings['email_header_align'], 'right'); ?>><?php esc_html_e('Derecha', 'boletin-express'); ?></option>
                        </select>
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Título del boletín (cabecera)', 'boletin-express'); ?></label>
                        <input type="text" name="email_header_title" value="<?php echo esc_attr((string) $settings['email_header_title']); ?>" placeholder="<?php echo esc_attr((string) get_bloginfo('name')); ?>" data-bexp-live />
                    </div>
                    <div class="bexp-designer-row3">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Color', 'boletin-express'); ?></label>
                            <input type="color" name="email_header_title_color" value="<?php echo esc_attr((string) $settings['email_header_title_color']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Tamaño (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_header_title_size" min="14" max="42" value="<?php echo esc_attr((string) ((int) $settings['email_header_title_size'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Grosor', 'boletin-express'); ?></label>
                            <select name="email_header_title_weight" data-bexp-live>
                                <?php foreach ($weight_options as $wk => $wl) : ?>
                                    <option value="<?php echo esc_attr($wk); ?>" <?php selected((string) $settings['email_header_title_weight'], $wk); ?>><?php echo esc_html($wl); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Descripción del boletín (cabecera)', 'boletin-express'); ?></label>
                        <input type="text" name="email_header_subtitle" value="<?php echo esc_attr((string) $settings['email_header_subtitle']); ?>" placeholder="<?php esc_attr_e('Resumen semanal de novedades, eventos y convocatorias', 'boletin-express'); ?>" data-bexp-live />
                    </div>
                    <div class="bexp-designer-row3">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Color', 'boletin-express'); ?></label>
                            <input type="color" name="email_header_desc_color" value="<?php echo esc_attr((string) $settings['email_header_desc_color']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Tamaño (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_header_desc_size" min="11" max="24" value="<?php echo esc_attr((string) ((int) $settings['email_header_desc_size'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Grosor', 'boletin-express'); ?></label>
                            <select name="email_header_desc_weight" data-bexp-live>
                                <?php foreach ($weight_options as $wk => $wl) : ?>
                                    <option value="<?php echo esc_attr($wk); ?>" <?php selected((string) $settings['email_header_desc_weight'], $wk); ?>><?php echo esc_html($wl); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="bexp-designer-section">
                    <h3><?php esc_html_e('2. Cuerpo, tarjeta y contenido', 'boletin-express'); ?></h3>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Fondo exterior', 'boletin-express'); ?></label>
                            <input type="color" name="email_outer_bg" value="<?php echo esc_attr((string) $settings['email_outer_bg']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Fondo tarjeta', 'boletin-express'); ?></label>
                            <input type="color" name="email_card_bg" value="<?php echo esc_attr((string) $settings['email_card_bg']); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Color título nota', 'boletin-express'); ?></label>
                            <input type="color" name="email_title_color" value="<?php echo esc_attr((string) $settings['email_title_color']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Color texto extracto', 'boletin-express'); ?></label>
                            <input type="color" name="email_text_color" value="<?php echo esc_attr((string) $settings['email_text_color']); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-designer-row3">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Título (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_title_size" min="16" max="36" value="<?php echo esc_attr((string) ((int) $settings['email_title_size'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Borde (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_card_radius" min="0" max="28" value="<?php echo esc_attr((string) ((int) $settings['email_card_radius'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Palabras', 'boletin-express'); ?></label>
                            <input type="number" name="excerpt_words" min="10" max="150" value="<?php echo esc_attr((string) ((int) $settings['excerpt_words'])); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Saludo ({nombre}, {sitio})', 'boletin-express'); ?></label>
                        <input type="text" name="email_greeting" value="<?php echo esc_attr((string) $settings['email_greeting']); ?>" data-bexp-live />
                    </div>
                    <div class="bexp-inspector-group">
                        <label>
                            <input type="checkbox" name="email_show_featured_image" value="1" <?php checked(!empty($settings['email_show_featured_image'])); ?> data-bexp-live />
                            <?php esc_html_e('Mostrar imagen destacada de la publicación', 'boletin-express'); ?>
                        </label>
                    </div>
                    <div class="bexp-inspector-group">
                        <label>
                            <input type="checkbox" name="email_show_type_badge" value="1" <?php checked(!empty($settings['email_show_type_badge'])); ?> data-bexp-live />
                            <?php esc_html_e('Mostrar insignia del tipo de contenido (Evento, Audio, Convocatoria...)', 'boletin-express'); ?>
                        </label>
                    </div>
                </div>

                <div class="bexp-designer-section">
                    <h3><?php esc_html_e('3. Botón principal (CTA)', 'boletin-express'); ?></h3>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Texto del botón', 'boletin-express'); ?></label>
                        <input type="text" name="email_btn_text" value="<?php echo esc_attr((string) $settings['email_btn_text']); ?>" data-bexp-live />
                    </div>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Fondo botón', 'boletin-express'); ?></label>
                            <input type="color" name="email_btn_bg" value="<?php echo esc_attr((string) $settings['email_btn_bg']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Texto botón', 'boletin-express'); ?></label>
                            <input type="color" name="email_btn_color" value="<?php echo esc_attr((string) $settings['email_btn_color']); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Redondeo (px)', 'boletin-express'); ?></label>
                            <input type="number" name="email_btn_radius" min="0" max="30" value="<?php echo esc_attr((string) ((int) $settings['email_btn_radius'])); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Alineación botón', 'boletin-express'); ?></label>
                            <select name="email_btn_align" data-bexp-live>
                                <option value="left" <?php selected((string) $settings['email_btn_align'], 'left'); ?>><?php esc_html_e('Izquierda', 'boletin-express'); ?></option>
                                <option value="center" <?php selected((string) $settings['email_btn_align'], 'center'); ?>><?php esc_html_e('Centrado', 'boletin-express'); ?></option>
                                <option value="right" <?php selected((string) $settings['email_btn_align'], 'right'); ?>><?php esc_html_e('Derecha', 'boletin-express'); ?></option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="bexp-designer-section">
                    <h3><?php esc_html_e('4. Pie de página y desuscripción', 'boletin-express'); ?></h3>
                    <div class="bexp-designer-row2">
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Fondo pie', 'boletin-express'); ?></label>
                            <input type="color" name="email_footer_bg" value="<?php echo esc_attr((string) $settings['email_footer_bg']); ?>" data-bexp-live />
                        </div>
                        <div class="bexp-inspector-group">
                            <label><?php esc_html_e('Color texto pie', 'boletin-express'); ?></label>
                            <input type="color" name="email_footer_text_color" value="<?php echo esc_attr((string) $settings['email_footer_text_color']); ?>" data-bexp-live />
                        </div>
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Texto legal ({sitio})', 'boletin-express'); ?></label>
                        <input type="text" name="email_footer_text" value="<?php echo esc_attr((string) $settings['email_footer_text']); ?>" data-bexp-live />
                    </div>
                    <div class="bexp-inspector-group">
                        <label><?php esc_html_e('Texto enlace de baja en 1 clic', 'boletin-express'); ?></label>
                        <input type="text" name="email_unsubscribe_text" value="<?php echo esc_attr((string) $settings['email_unsubscribe_text']); ?>" data-bexp-live />
                    </div>
                </div>

                <div class="bexp-designer-savebar">
                    <button type="submit" class="button button-primary button-large" style="width:100%;">
                        <?php esc_html_e('Guardar diseño del boletín', 'boletin-express'); ?>
                    </button>
                </div>
            </form>

            <div class="bexp-designer-preview-pane">
                <div class="bexp-preview-toolbar">
                    <div class="bexp-device-switch">
                        <button type="button" class="button is-active" data-bexp-device="desktop">
                            <span class="dashicons dashicons-desktop"></span> <?php esc_html_e('Escritorio', 'boletin-express'); ?>
                        </button>
                        <button type="button" class="button" data-bexp-device="mobile">
                            <span class="dashicons dashicons-smartphone"></span> <?php esc_html_e('Móvil', 'boletin-express'); ?>
                        </button>
                    </div>

                    <div class="bexp-preview-test-box">
                        <input type="email" id="bexp-d-test-email" value="<?php echo esc_attr($admin_email); ?>" placeholder="tu@correo.com" />
                        <button type="button" id="bexp-d-send-test" class="button button-secondary">
                            <?php esc_html_e('Enviar prueba', 'boletin-express'); ?>
                        </button>
                    </div>
                </div>

                <div id="bexp-d-test-status" class="bexp-designer-test-status"></div>

                <div class="bexp-inbox-mockup" id="bexp-inbox-mockup">
                    <div class="bexp-inbox-header">
                        <div><strong><?php esc_html_e('De:', 'boletin-express'); ?></strong> <span id="bexp-prev-from"><?php echo esc_html($sender_name . ' <' . $sender_email . '>'); ?></span></div>
                        <div><strong><?php esc_html_e('Para:', 'boletin-express'); ?></strong> María López &lt;maria@ejemplo.com&gt;</div>
                        <div><strong><?php esc_html_e('Asunto:', 'boletin-express'); ?></strong> <span id="bexp-prev-subject">...</span></div>
                    </div>
                    <iframe id="bexp-email-preview-frame" title="<?php esc_attr_e('Vista previa del boletín', 'boletin-express'); ?>"></iframe>
                </div>
            </div>
        </div>
        <?php
    }
}
