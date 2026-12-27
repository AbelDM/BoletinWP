<?php
/**
 * Bloque de Gutenberg para insertar el formulario de Boletín Express.
 *
 * @package BoletinExpress\Frontend
 */

declare(strict_types=1);

namespace BoletinExpress\Frontend;

defined('ABSPATH') || exit;

final class Block
{
    private Shortcode $shortcode;

    public function __construct(
        Shortcode $shortcode
    ) {
        $this->shortcode = $shortcode;
    }

    /**
     * Registra el bloque en WordPress.
     */
    public function register(): void
    {
        add_action('init', [$this, 'register_block']);
    }

    /**
     * Registra el bloque dinámico boletin-express/subscribe-form.
     */
    public function register_block(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'bexp-block-editor',
            BEXP_PLUGIN_URL . 'blocks/subscribe-form/editor.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'],
            BEXP_VERSION,
            true
        );

        wp_register_style(
            'bexp-block-editor-style',
            BEXP_PLUGIN_URL . 'blocks/subscribe-form/editor.css',
            ['bexp-frontend'],
            BEXP_VERSION
        );

        // Asegura que el estilo base del frontend esté registrado para el editor.
        if (!wp_style_is('bexp-frontend', 'registered')) {
            $this->shortcode->register_assets();
        }

        register_block_type(
            BEXP_PLUGIN_DIR . 'blocks/subscribe-form',
            [
                'editor_script'   => 'bexp-block-editor',
                'editor_style'    => 'bexp-block-editor-style',
                'style'           => 'bexp-frontend',
                'render_callback' => [$this, 'render_block'],
            ]
        );
    }

    /**
     * Renderiza el bloque dinámicamente en frontend y en la vista previa del editor.
     *
     * @param array<string, mixed> $attributes Atributos configurados en el bloque.
     */
    public function render_block(array $attributes): string
    {
        $args = [];

        if (!empty($attributes['title'])) {
            $args['title'] = (string) $attributes['title'];
        }
        if (!empty($attributes['description'])) {
            $args['description'] = (string) $attributes['description'];
        }
        if (!empty($attributes['buttonText'])) {
            $args['button_text'] = (string) $attributes['buttonText'];
        }
        if (!empty($attributes['accentColor'])) {
            $args['accent_color'] = (string) $attributes['accentColor'];
        }
        if (!empty($attributes['layout'])) {
            $args['layout'] = (string) $attributes['layout'];
        }

        return $this->shortcode->render_form($args);
    }
}
