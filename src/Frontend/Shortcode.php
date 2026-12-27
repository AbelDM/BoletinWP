<?php
/**
 * Shortcode [boletin_express] y renderizador del formulario de suscripción.
 *
 * @package BoletinExpress\Frontend
 */

declare(strict_types=1);

namespace BoletinExpress\Frontend;

use BoletinExpress\Core\Options;

defined('ABSPATH') || exit;

final class Shortcode
{
    private static int $instance_counter = 0;

    private Options $options;

    public function __construct(
        Options $options
    ) {
        $this->options = $options;
    }

    /**
     * Registra el shortcode y los assets del frontend.
     */
    public function register(): void
    {
        add_shortcode('boletin_wp', [$this, 'handle_shortcode']);
        add_shortcode('boletin_express', [$this, 'handle_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    /**
     * Registra estilos y scripts para cargarlos solo cuando el formulario se muestre.
     */
    public function register_assets(): void
    {
        wp_register_style(
            'bexp-frontend',
            BEXP_PLUGIN_URL . 'assets/css/frontend.css',
            [],
            BEXP_VERSION
        );

        wp_register_script(
            'bexp-frontend',
            BEXP_PLUGIN_URL . 'assets/js/frontend.js',
            [],
            BEXP_VERSION,
            true
        );

        wp_localize_script(
            'bexp-frontend',
            'bexpFrontend',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('bexp_subscribe_nonce'),
                'i18n'    => [
                    'invalidName'   => __('Por favor ingresa tu nombre (mínimo 2 caracteres).', 'boletin-express'),
                    'invalidEmail'  => __('Por favor ingresa un correo electrónico válido.', 'boletin-express'),
                    'sending'       => __('Enviando...', 'boletin-express'),
                    'networkError'  => __('Ocurrió un error de conexión. Inténtalo nuevamente.', 'boletin-express'),
                ],
            ]
        );
    }

    /**
     * Callback del shortcode [boletin_express].
     *
     * @param array<string, mixed>|string $atts Atributos del shortcode.
     */
    public function handle_shortcode($atts = []): string
    {
        $attributes = is_array($atts) ? $atts : [];

        if (!empty($attributes['id']) && absint($attributes['id']) > 0) {
            return do_shortcode('[boletin_wp_form id="' . absint($attributes['id']) . '"]');
        }

        return $this->render_form($attributes);
    }

    /**
     * Renderiza el formulario HTML reutilizable por el shortcode y el bloque de Gutenberg.
     *
     * @param array<string, mixed> $atts Opciones de personalización.
     */
    public function render_form(array $atts = []): string
    {
        $defaults = [
            'title'        => (string) $this->options->get('form_title', ''),
            'description'  => (string) $this->options->get('form_description', ''),
            'button_text'  => (string) $this->options->get('form_button_text', __('Suscribirme', 'boletin-express')),
            'accent_color' => (string) $this->options->get('accent_color', '#2563eb'),
            'show_title'   => (bool) $this->options->get('show_form_title', true) ? 'true' : 'false',
            'show_labels'  => (bool) $this->options->get('show_field_labels', true) ? 'true' : 'false',
            'layout'       => 'stacked',
        ];

        $args = shortcode_atts($defaults, $atts, 'boletin_wp');

        $accent_color = sanitize_hex_color((string) $args['accent_color']);
        if (!$accent_color) {
            $accent_color = '#2563eb';
        }

        $show_title = !in_array(strtolower((string) $args['show_title']), ['false', '0', 'no'], true);
        $show_labels = !in_array(strtolower((string) $args['show_labels']), ['false', '0', 'no'], true);

        $title_color = sanitize_hex_color((string) $this->options->get('title_color', '#111827')) ?: '#111827';
        $title_size = max(12, min(48, (int) $this->options->get('title_size', 20)));
        $title_weight = (string) $this->options->get('title_weight', '700');
        $btn_bg = sanitize_hex_color((string) $this->options->get('btn_bg_color', $accent_color)) ?: $accent_color;
        $btn_hover_bg = sanitize_hex_color((string) $this->options->get('btn_hover_bg_color', '#1d4ed8')) ?: '#1d4ed8';
        $btn_text = sanitize_hex_color((string) $this->options->get('btn_text_color', '#ffffff')) ?: '#ffffff';
        $btn_hover_text = sanitize_hex_color((string) $this->options->get('btn_hover_text_color', '#ffffff')) ?: '#ffffff';
        $btn_size = max(11, min(28, (int) $this->options->get('btn_font_size', 15)));
        $btn_weight = (string) $this->options->get('btn_font_weight', '600');
        $btn_anim = sanitize_key((string) $this->options->get('btn_animation', 'lift'));

        $style_vars = sprintf(
            '--bexp-accent:%s;--bexp-title-color:%s;--bexp-title-size:%dpx;--bexp-title-weight:%s;--bexp-btn-bg:%s;--bexp-btn-hover-bg:%s;--bexp-btn-color:%s;--bexp-btn-hover-color:%s;--bexp-btn-size:%dpx;--bexp-btn-weight:%s;',
            $accent_color,
            $title_color,
            $title_size,
            $title_weight,
            $btn_bg,
            $btn_hover_bg,
            $btn_text,
            $btn_hover_text,
            $btn_size,
            $btn_weight
        );
        $extra_classes = ($show_labels ? '' : ' bexp-hide-labels') . ' bexp-anim-' . $btn_anim;

        $layout = $args['layout'] === 'inline' ? 'inline' : 'stacked';
        $title = sanitize_text_field((string) $args['title']);
        $description = sanitize_text_field((string) $args['description']);
        $button_text = sanitize_text_field((string) $args['button_text']);
        if ($button_text === '') {
            $button_text = __('Suscribirme', 'boletin-express');
        }

        $name_placeholder = (string) $this->options->get('form_name_placeholder', __('Tu nombre', 'boletin-express'));
        $email_placeholder = (string) $this->options->get('form_email_placeholder', __('tu@correo.com', 'boletin-express'));

        // Encola los assets solo cuando se renderiza el formulario.
        if (!wp_style_is('bexp-frontend', 'registered')) {
            $this->register_assets();
        }
        wp_enqueue_style('bexp-frontend');
        wp_enqueue_script('bexp-frontend');

        self::$instance_counter++;
        $uid = 'bexp-form-' . self::$instance_counter;
        $nonce = wp_create_nonce('bexp_subscribe_nonce');

        ob_start();
        ?>
        <div class="bexp-card bexp-layout-<?php echo esc_attr($layout); ?><?php echo esc_attr($extra_classes); ?>" style="<?php echo esc_attr($style_vars); ?>">
            <?php if (($show_title && $title !== '') || $description !== '') : ?>
                <div class="bexp-header">
                    <?php if ($show_title && $title !== '') : ?>
                        <h3 class="bexp-title"><?php echo esc_html($title); ?></h3>
                    <?php endif; ?>
                    <?php if ($description !== '') : ?>
                        <p class="bexp-description"><?php echo esc_html($description); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form id="<?php echo esc_attr($uid); ?>" class="bexp-form" method="post" novalidate data-bexp-form="true">
                <div class="bexp-fields">
                    <div class="bexp-field">
                        <label class="bexp-label" for="<?php echo esc_attr($uid); ?>-name">
                            <?php esc_html_e('Nombre', 'boletin-express'); ?> <span class="bexp-required" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="<?php echo esc_attr($uid); ?>-name"
                            class="bexp-input"
                            type="text"
                            name="name"
                            maxlength="150"
                            required
                            autocomplete="name"
                            placeholder="<?php echo esc_attr($name_placeholder); ?>"
                        />
                    </div>

                    <div class="bexp-field">
                        <label class="bexp-label" for="<?php echo esc_attr($uid); ?>-email">
                            <?php esc_html_e('Correo electrónico', 'boletin-express'); ?> <span class="bexp-required" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="<?php echo esc_attr($uid); ?>-email"
                            class="bexp-input"
                            type="email"
                            name="email"
                            maxlength="190"
                            required
                            autocomplete="email"
                            placeholder="<?php echo esc_attr($email_placeholder); ?>"
                        />
                    </div>

                    <div class="bexp-hp-field" aria-hidden="true">
                        <label for="<?php echo esc_attr($uid); ?>-website">Website</label>
                        <input
                            id="<?php echo esc_attr($uid); ?>-website"
                            type="text"
                            name="bexp_website"
                            value=""
                            tabindex="-1"
                            autocomplete="off"
                        />
                    </div>

                    <div class="bexp-submit-wrap">
                        <button type="submit" class="bexp-button">
                            <span class="bexp-button-label"><?php echo esc_html($button_text); ?></span>
                            <span class="bexp-spinner" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>

                <input type="hidden" name="nonce" value="<?php echo esc_attr($nonce); ?>" />
                <div class="bexp-message" role="status" aria-live="polite"></div>
            </form>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
