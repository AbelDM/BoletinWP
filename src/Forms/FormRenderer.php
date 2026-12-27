<?php
/**
 * Renderizador frontend de formularios avanzados [boletin_wp_form id="X"].
 *
 * Soporta los 20 tipos de campos, temas visuales, lógica condicional,
 * formularios multipaso, modo conversacional, firma en canvas y CAPTCHA.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

use BoletinExpress\Database\FormRepository;

defined('ABSPATH') || exit;

final class FormRenderer
{
    private static int $instance = 0;

    private FormRepository $forms;

    public function __construct(
        FormRepository $forms
    ) {
        $this->forms = $forms;
    }

    /**
     * Registra el shortcode [boletin_wp_form] y sus assets frontend.
     */
    public function register(): void
    {
        add_shortcode('boletin_wp_form', [$this, 'handle_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    /**
     * Registra CSS y JS del motor de formularios avanzados.
     */
    public function register_assets(): void
    {
        wp_register_style(
            'bexp-forms-frontend',
            BEXP_PLUGIN_URL . 'assets/css/forms-frontend.css',
            [],
            BEXP_VERSION
        );

        wp_register_script(
            'bexp-forms-frontend',
            BEXP_PLUGIN_URL . 'assets/js/forms-frontend.js',
            [],
            BEXP_VERSION,
            true
        );

        wp_localize_script(
            'bexp-forms-frontend',
            'bexpForms',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'i18n'    => [
                    'sending'        => __('Enviando...', 'boletin-express'),
                    'networkError'   => __('Ocurrió un error de conexión. Inténtalo de nuevo.', 'boletin-express'),
                    'requiredStep'   => __('Completa los campos obligatorios antes de continuar.', 'boletin-express'),
                    'stepLabel'      => __('Paso', 'boletin-express'),
                    'ofLabel'        => __('de', 'boletin-express'),
                ],
            ]
        );
    }

    /**
     * Callback del shortcode [boletin_wp_form id="123"].
     *
     * @param array<string, mixed>|string $atts
     */
    public function handle_shortcode($atts = []): string
    {
        $args = shortcode_atts(['id' => 0, 'title' => 'true'], is_array($atts) ? $atts : [], 'boletin_wp_form');
        $form_id = absint($args['id']);
        if ($form_id <= 0) {
            return '';
        }

        $show_title = $args['title'] !== 'false' && $args['title'] !== '0';

        return $this->render($form_id, $show_title);
    }

    /**
     * Renderiza un formulario completo por ID.
     */
    public function render(int $form_id, bool $show_title = true): string
    {
        $form = $this->forms->find($form_id);
        if ($form === null || $form['status'] !== FormRepository::STATUS_PUBLISHED) {
            return '';
        }

        if (!wp_style_is('bexp-forms-frontend', 'registered')) {
            $this->register_assets();
        }
        wp_enqueue_style('bexp-forms-frontend');
        wp_enqueue_script('bexp-forms-frontend');

        $settings = FieldRegistry::sanitize_settings(is_array($form['settings'] ?? null) ? $form['settings'] : []);
        $fields = is_array($form['fields'] ?? null) ? $form['fields'] : [];

        // Encola script de Turnstile o reCAPTCHA si está configurado.
        $captcha_type = (string) ($settings['antispam']['captcha_type'] ?? 'none');
        $captcha_site = (string) ($settings['antispam']['captcha_site'] ?? '');
        if ($captcha_type === 'turnstile' && $captcha_site !== '') {
            wp_enqueue_script('bexp-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, true);
        } elseif ($captcha_type === 'recaptcha' && $captcha_site !== '') {
            wp_enqueue_script('bexp-recaptcha', 'https://www.google.com/recaptcha/api.js', [], null, true);
        }

        self::$instance++;
        $uid = 'bexp-f-' . $form_id . '-' . self::$instance;
        $theme = (string) $settings['theme'];
        $layout = (string) $settings['layout_mode'];
        $accent = (string) $settings['accent_color'];
        $submit_text = (string) $settings['submit_text'];
        if ($submit_text === '') {
            $submit_text = __('Enviar', 'boletin-express');
        }

        $display_title = $show_title && !empty($settings['show_title']);
        $hide_labels_class = empty($settings['show_labels']) ? ' bexp-hide-labels' : '';
        $btn_anim_class = ' bexp-anim-' . sanitize_key((string) ($settings['btn_animation'] ?? 'lift'));

        $style_vars = sprintf(
            '--bexp-accent:%s;--bexp-title-color:%s;--bexp-title-size:%dpx;--bexp-title-weight:%s;--bexp-btn-bg:%s;--bexp-btn-hover-bg:%s;--bexp-btn-color:%s;--bexp-btn-hover-color:%s;--bexp-btn-size:%dpx;--bexp-btn-weight:%s;',
            $accent,
            (string) $settings['title_color'],
            (int) $settings['title_size'],
            (string) $settings['title_weight'],
            (string) $settings['btn_bg_color'],
            (string) $settings['btn_hover_bg_color'],
            (string) $settings['btn_text_color'],
            (string) $settings['btn_hover_text_color'],
            (int) $settings['btn_font_size'],
            (string) $settings['btn_font_weight']
        );

        // Agrupa campos en páginas según page_break (o 1 campo por paso en modo conversacional).
        $pages = $this->split_into_pages($fields, $layout === 'conversational');
        $total_pages = count($pages);
        $is_multipage = $total_pages > 1;

        $current_url = (is_ssl() ? 'https://' : 'http://') . sanitize_text_field((string) ($_SERVER['HTTP_HOST'] ?? '')) . sanitize_text_field((string) ($_SERVER['REQUEST_URI'] ?? '/'));

        ob_start();
        ?>
        <div
            class="bexp-pro-wrap bexp-theme-<?php echo esc_attr($theme); ?> bexp-mode-<?php echo esc_attr($layout); ?><?php echo esc_attr($hide_labels_class . $btn_anim_class); ?>"
            style="<?php echo esc_attr($style_vars); ?>"
        >
            <?php if ($display_title && !empty($form['title'])) : ?>
                <h3 class="bexp-pro-title"><?php echo esc_html((string) $form['title']); ?></h3>
            <?php endif; ?>

            <?php if ($is_multipage) : ?>
                <div class="bexp-progress-wrap" data-bexp-progress-wrap>
                    <div class="bexp-progress-meta">
                        <span data-bexp-step-text><?php echo esc_html(sprintf(__('Paso 1 de %d', 'boletin-express'), $total_pages)); ?></span>
                        <span data-bexp-step-pct><?php echo esc_html((string) round(100 / $total_pages) . '%'); ?></span>
                    </div>
                    <div class="bexp-progress-track">
                        <div class="bexp-progress-bar" data-bexp-progress-bar style="width: <?php echo esc_attr((string) round(100 / $total_pages)); ?>%;"></div>
                    </div>
                </div>
            <?php endif; ?>

            <form
                id="<?php echo esc_attr($uid); ?>"
                class="bexp-pro-form"
                method="post"
                enctype="multipart/form-data"
                novalidate
                data-bexp-pro-form="true"
                data-total-pages="<?php echo esc_attr((string) $total_pages); ?>"
            >
                <input type="hidden" name="form_id" value="<?php echo esc_attr((string) $form_id); ?>" />
                <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('bexp_submit_form_' . $form_id)); ?>" />
                <input type="hidden" name="bexp_ts" value="<?php echo esc_attr((string) time()); ?>" />
                <input type="hidden" name="bexp_page_url" value="<?php echo esc_url($current_url); ?>" />

                <?php if (!empty($settings['antispam']['honeypot'])) : ?>
                    <div class="bexp-pro-hp" aria-hidden="true">
                        <label for="<?php echo esc_attr($uid); ?>-hp">Website</label>
                        <input id="<?php echo esc_attr($uid); ?>-hp" type="text" name="bexp_hp_trap" value="" tabindex="-1" autocomplete="off" />
                    </div>
                <?php endif; ?>

                <?php foreach ($pages as $page_idx => $page_fields) : ?>
                    <?php $is_first = $page_idx === 0; ?>
                    <?php $is_last = $page_idx === ($total_pages - 1); ?>
                    <div
                        class="bexp-pro-page <?php echo $is_first ? 'is-active' : ''; ?>"
                        data-bexp-page="<?php echo esc_attr((string) $page_idx); ?>"
                    >
                        <div class="bexp-pro-grid">
                            <?php foreach ($page_fields as $field) : ?>
                                <?php echo $this->render_field($uid, $field, $current_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($is_last && $captcha_type === 'turnstile' && $captcha_site !== '') : ?>
                            <div class="bexp-captcha-wrap">
                                <div class="cf-turnstile" data-sitekey="<?php echo esc_attr($captcha_site); ?>"></div>
                            </div>
                        <?php elseif ($is_last && $captcha_type === 'recaptcha' && $captcha_site !== '') : ?>
                            <div class="bexp-captcha-wrap">
                                <div class="g-recaptcha" data-sitekey="<?php echo esc_attr($captcha_site); ?>"></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($is_last && !empty($settings['payment']['enabled']) && (float) ($settings['payment']['amount'] ?? 0) > 0) : ?>
                            <div class="bexp-payment-summary">
                                <strong><?php esc_html_e('Total a pagar:', 'boletin-express'); ?></strong>
                                <span><?php echo esc_html((string) $settings['payment']['currency'] . ' ' . (string) $settings['payment']['amount']); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="bexp-pro-nav">
                            <?php if ($is_multipage && !$is_first) : ?>
                                <button type="button" class="bexp-pro-btn bexp-pro-btn-prev" data-bexp-prev>
                                    <?php esc_html_e('Anterior', 'boletin-express'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($is_multipage && !$is_last) : ?>
                                <button type="button" class="bexp-pro-btn bexp-pro-btn-next" data-bexp-next>
                                    <?php esc_html_e('Siguiente', 'boletin-express'); ?>
                                </button>
                            <?php else : ?>
                                <button type="submit" class="bexp-pro-btn bexp-pro-btn-submit">
                                    <span class="bexp-pro-btn-label"><?php echo esc_html($submit_text); ?></span>
                                    <span class="bexp-pro-spinner" aria-hidden="true"></span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="bexp-pro-feedback" role="status" aria-live="polite"></div>
            </form>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Divide los campos en páginas según saltos de página o modo conversacional.
     *
     * @param list<array<string, mixed>> $fields
     * @return list<list<array<string, mixed>>>
     */
    private function split_into_pages(array $fields, bool $conversational): array
    {
        if ($fields === []) {
            return [[]];
        }

        if ($conversational) {
            $pages = [];
            foreach ($fields as $f) {
                if (($f['type'] ?? '') === 'page_break') {
                    continue;
                }
                if (($f['type'] ?? '') === 'hidden') {
                    if ($pages === []) {
                        $pages[] = [$f];
                    } else {
                        $pages[0][] = $f;
                    }
                    continue;
                }
                $pages[] = [$f];
            }

            return $pages !== [] ? $pages : [[]];
        }

        $pages = [[]];
        $current = 0;

        foreach ($fields as $field) {
            if (($field['type'] ?? '') === 'page_break') {
                if ($pages[$current] !== []) {
                    $current++;
                    $pages[$current] = [];
                }
                continue;
            }
            $pages[$current][] = $field;
        }

        return $pages;
    }

    /**
     * Renderiza un campo individual con soporte de lógica condicional.
     *
     * @param array<string, mixed> $field
     */
    private function render_field(string $uid, array $field, string $page_url): string
    {
        $id = sanitize_key((string) ($field['id'] ?? 'field'));
        $type = (string) ($field['type'] ?? 'text');
        $label = (string) ($field['label'] ?? '');
        $placeholder = (string) ($field['placeholder'] ?? '');
        $description = (string) ($field['description'] ?? '');
        $required = !empty($field['required']);
        $width = ($field['width'] ?? 'full') === 'half' ? 'half' : 'full';
        $options = is_array($field['options'] ?? null) ? $field['options'] : [];
        $default = (string) ($field['default_value'] ?? '');

        if ($type === 'hidden') {
            $val = SmartTags::resolve($default, ['page_url' => $page_url]);
            return '<input type="hidden" name="fields[' . esc_attr($id) . ']" value="' . esc_attr($val) . '" />';
        }

        $cl = is_array($field['conditional_logic'] ?? null) ? $field['conditional_logic'] : [];
        $cl_attr = !empty($cl['enabled']) && !empty($cl['field_id'])
            ? ' data-bexp-cl="' . esc_attr((string) wp_json_encode($cl)) . '"'
            : '';

        $input_id = $uid . '-' . $id;
        $req_attr = $required ? ' required' : '';
        $req_mark = $required ? ' <span class="bexp-pro-req" aria-hidden="true">*</span>' : '';

        ob_start();
        ?>
        <div class="bexp-pro-field bexp-col-<?php echo esc_attr($width); ?> bexp-type-<?php echo esc_attr($type); ?>" data-field-id="<?php echo esc_attr($id); ?>"<?php echo $cl_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <?php if ($type === 'divider') : ?>
                <div class="bexp-pro-divider">
                    <?php if ($label !== '') : ?><h4><?php echo esc_html($label); ?></h4><?php endif; ?>
                    <?php if ($description !== '') : ?><p><?php echo esc_html($description); ?></p><?php endif; ?>
                </div>
            <?php elseif ($type === 'html') : ?>
                <div class="bexp-pro-html"><?php echo wp_kses_post($default); ?></div>
            <?php else : ?>
                <?php if ($label !== '') : ?>
                    <label class="bexp-pro-label" for="<?php echo esc_attr($input_id); ?>">
                        <?php echo esc_html($label); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </label>
                <?php endif; ?>

                <?php
                switch ($type) {
                    case 'textarea':
                        echo '<textarea id="' . esc_attr($input_id) . '" class="bexp-pro-input" name="fields[' . esc_attr($id) . ']" rows="4" placeholder="' . esc_attr($placeholder) . '"' . $req_attr . '>' . esc_textarea($default) . '</textarea>';
                        break;

                    case 'select':
                        echo '<select id="' . esc_attr($input_id) . '" class="bexp-pro-input" name="fields[' . esc_attr($id) . ']"' . $req_attr . '>';
                        echo '<option value="">' . esc_html__('— Seleccionar —', 'boletin-express') . '</option>';
                        foreach ($options as $opt) {
                            echo '<option value="' . esc_attr((string) $opt) . '">' . esc_html((string) $opt) . '</option>';
                        }
                        echo '</select>';
                        break;

                    case 'radio':
                        echo '<div class="bexp-pro-choices bexp-choices-radio">';
                        foreach ($options as $idx => $opt) {
                            $opt_id = $input_id . '-' . $idx;
                            echo '<label class="bexp-pro-choice bexp-choice-radio" for="' . esc_attr($opt_id) . '">';
                            echo '<input id="' . esc_attr($opt_id) . '" class="bexp-choice-input" type="radio" name="fields[' . esc_attr($id) . ']" value="' . esc_attr((string) $opt) . '"' . ($idx === 0 ? $req_attr : '') . ' />';
                            echo '<span class="bexp-choice-control bexp-control-radio" aria-hidden="true"></span>';
                            echo '<span class="bexp-choice-text">' . esc_html((string) $opt) . '</span></label>';
                        }
                        echo '</div>';
                        break;

                    case 'checkbox':
                        $allow_other = array_key_exists('allow_other', $field) ? !empty($field['allow_other']) : true;
                        $other_label = trim((string) ($field['other_label'] ?? ''));
                        if ($other_label === '') {
                            $other_label = __('Otro', 'boletin-express');
                        }
                        echo '<div class="bexp-pro-choices bexp-choices-checkbox">';
                        foreach ($options as $idx => $opt) {
                            $opt_id = $input_id . '-' . $idx;
                            echo '<label class="bexp-pro-choice bexp-choice-checkbox" for="' . esc_attr($opt_id) . '">';
                            echo '<input id="' . esc_attr($opt_id) . '" class="bexp-choice-input" type="checkbox" name="fields[' . esc_attr($id) . '][]" value="' . esc_attr((string) $opt) . '" />';
                            echo '<span class="bexp-choice-control bexp-control-checkbox" aria-hidden="true"></span>';
                            echo '<span class="bexp-choice-text">' . esc_html((string) $opt) . '</span></label>';
                        }
                        if ($allow_other) {
                            $other_id = $input_id . '-other';
                            echo '<div class="bexp-other-wrap" data-bexp-other-wrap>';
                            echo '<label class="bexp-pro-choice bexp-choice-checkbox" for="' . esc_attr($other_id) . '">';
                            echo '<input id="' . esc_attr($other_id) . '" class="bexp-choice-input" type="checkbox" name="fields[' . esc_attr($id) . '][]" value="__other__" data-bexp-other-toggle />';
                            echo '<span class="bexp-choice-control bexp-control-checkbox" aria-hidden="true"></span>';
                            echo '<span class="bexp-choice-text">' . esc_html($other_label) . '</span></label>';
                            echo '<div class="bexp-other-input-wrap" data-bexp-other-box style="display:none;">';
                            echo '<input type="text" class="bexp-pro-input bexp-other-text" name="fields_other[' . esc_attr($id) . ']" placeholder="' . esc_attr__('Escribe tu respuesta...', 'boletin-express') . '" disabled />';
                            echo '</div></div>';
                        }
                        echo '</div>';
                        break;

                    case 'rating':
                        echo '<div class="bexp-pro-rating" data-bexp-rating>';
                        echo '<input type="hidden" name="fields[' . esc_attr($id) . ']" value=""' . $req_attr . ' />';
                        for ($star = 1; $star <= 5; $star++) {
                            echo '<button type="button" class="bexp-star-btn" data-value="' . esc_attr((string) $star) . '" aria-label="' . esc_attr(sprintf(__('%d estrellas', 'boletin-express'), $star)) . '">&#9733;</button>';
                        }
                        echo '</div>';
                        break;

                    case 'nps':
                        echo '<div class="bexp-pro-nps" data-bexp-nps>';
                        echo '<input type="hidden" name="fields[' . esc_attr($id) . ']" value=""' . $req_attr . ' />';
                        echo '<div class="bexp-nps-scale">';
                        for ($n = 0; $n <= 10; $n++) {
                            echo '<button type="button" class="bexp-nps-btn" data-value="' . esc_attr((string) $n) . '">' . esc_html((string) $n) . '</button>';
                        }
                        echo '</div>';
                        echo '<div class="bexp-nps-legend"><span>' . esc_html__('Nada probable', 'boletin-express') . '</span><span>' . esc_html__('Muy probable', 'boletin-express') . '</span></div>';
                        echo '</div>';
                        break;

                    case 'likert':
                        $cols = [
                            __('Muy insatisfecho', 'boletin-express'),
                            __('Insatisfecho', 'boletin-express'),
                            __('Neutral', 'boletin-express'),
                            __('Satisfecho', 'boletin-express'),
                            __('Muy satisfecho', 'boletin-express'),
                        ];
                        echo '<div class="bexp-likert-wrap"><table class="bexp-likert-table"><thead><tr><th></th>';
                        foreach ($cols as $col_label) {
                            echo '<th>' . esc_html($col_label) . '</th>';
                        }
                        echo '</tr></thead><tbody>';
                        foreach ($options as $r_idx => $row_label) {
                            echo '<tr><td class="bexp-likert-row-label">' . esc_html((string) $row_label) . '</td>';
                            foreach ($cols as $col_label) {
                                echo '<td><input type="radio" name="fields[' . esc_attr($id) . '][' . esc_attr((string) $row_label) . ']" value="' . esc_attr($col_label) . '" /></td>';
                            }
                            echo '</tr>';
                        }
                        echo '</tbody></table></div>';
                        break;

                    case 'signature':
                        echo '<div class="bexp-signature-wrap" data-bexp-signature>';
                        echo '<canvas class="bexp-signature-canvas" width="460" height="150"></canvas>';
                        echo '<input type="hidden" name="fields[' . esc_attr($id) . ']" value=""' . $req_attr . ' />';
                        echo '<button type="button" class="bexp-sig-clear">' . esc_html__('Limpiar firma', 'boletin-express') . '</button>';
                        echo '</div>';
                        break;

                    case 'file':
                        echo '<input id="' . esc_attr($input_id) . '" class="bexp-pro-input" type="file" name="bexp_files[' . esc_attr($id) . ']" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.csv"' . $req_attr . ' />';
                        break;

                    default:
                        switch ($type) {
                            case 'email':
                                $input_type = 'email';
                                break;
                            case 'number':
                                $input_type = 'number';
                                break;
                            case 'phone':
                                $input_type = 'tel';
                                break;
                            case 'url':
                                $input_type = 'url';
                                break;
                            case 'date':
                                $input_type = 'date';
                                break;
                            default:
                                $input_type = 'text';
                                break;
                        }
                        echo '<input id="' . esc_attr($input_id) . '" class="bexp-pro-input" type="' . esc_attr($input_type) . '" name="fields[' . esc_attr($id) . ']" value="' . esc_attr($default) . '" placeholder="' . esc_attr($placeholder) . '"' . $req_attr . ' />';
                        break;
                }
                ?>

                <?php if ($description !== '') : ?>
                    <p class="bexp-pro-desc"><?php echo esc_html($description); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
