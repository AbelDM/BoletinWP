<?php
/**
 * Generador de plantilla HTML responsive personalizable para correos de nuevas publicaciones.
 *
 * @package BoletinExpress\Mail
 */

declare(strict_types=1);

namespace BoletinExpress\Mail;

use BoletinExpress\Core\Options;

defined('ABSPATH') || exit;

final class EmailTemplate
{
    private Options $options;

    public function __construct(
        Options $options
    ) {
        $this->options = $options;
    }

    /**
     * Genera el asunto del correo para una entrada.
     */
    public function build_post_subject(\WP_Post $post, bool $is_test = false): string
    {
        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $post_title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);

        $subject = sprintf(
            /* translators: 1: Título de la entrada, 2: Nombre del sitio. */
            __('%1$s — %2$s', 'boletin-express'),
            $post_title,
            $site_name
        );

        if ($is_test) {
            $subject = '[PRUEBA] ' . $subject;
        }

        return (string) apply_filters('bexp_post_email_subject', $subject, $post, $is_test);
    }

    /**
     * Renderiza el HTML responsive compatible con Gmail, Outlook y móviles.
     *
     * @param array<string, mixed> $overrides Sobrescrituras temporales (usado en vista previa en vivo).
     */
    public function render_post_email(
        \WP_Post $post,
        string $subscriber_name,
        string $unsubscribe_url,
        bool $is_test = false,
        array $overrides = []
    ): string {
        $cfg = $this->resolve_design($overrides);

        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $site_url = home_url('/');
        $display_name = trim($subscriber_name) !== '' ? $subscriber_name : __('lector', 'boletin-express');

        $post_title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        $post_url = $post->ID > 0 ? (string) get_permalink($post) : $site_url;
        $excerpt = $this->build_excerpt($post, (int) $cfg['excerpt_words']);
        $thumbnail_url = !empty($cfg['show_featured_image']) ? $this->get_featured_image_url($post->ID) : '';
        $logo_url = (string) $cfg['logo_url'];

        $greeting = strtr(
            (string) $cfg['greeting'],
            [
                '{nombre}' => $display_name,
                '{sitio}'  => $site_name,
            ]
        );

        $footer_text = strtr(
            (string) $cfg['footer_text'],
            [
                '{nombre}' => $display_name,
                '{sitio}'  => $site_name,
            ]
        );

        $preheader = wp_trim_words($post_title . ' — ' . $excerpt, 20, '...');
        $btn_align = (string) $cfg['btn_align'];
        $header_align = (string) $cfg['header_align'];
        $card_radius = (int) $cfg['card_radius'];
        $btn_radius = (int) $cfg['btn_radius'];
        $title_size = (int) $cfg['title_size'];
        $logo_height = (int) $cfg['logo_height'];

        $header_title = (string) $cfg['header_title'];
        if ($header_title === '' && $logo_url === '') {
            $header_title = $site_name;
        }

        $type_badge = '';
        if (!empty($cfg['show_type_badge'])) {
            $pt_obj = get_post_type_object($post->post_type);
            $singular = ($pt_obj && !empty($pt_obj->labels->singular_name))
                ? (string) $pt_obj->labels->singular_name
                : __('Publicación', 'boletin-express');
            $type_badge = sprintf(__('Nuevo: %s', 'boletin-express'), $singular);
        }

        /**
         * Permite que otros plugins (Eventos, Convocatorias, Audios) inyecten
         * metadatos HTML adicionales dentro del cuerpo del correo.
         *
         * @param string   $extra_html HTML adicional (vacío por defecto).
         * @param \WP_Post $post       Publicación que se está enviando.
         */
        $extra_meta_html = (string) apply_filters('bexp_email_extra_meta', '', $post);

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(get_bloginfo('language')); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title><?php echo esc_html($post_title); ?></title>
</head>
<body style="margin:0;padding:0;background-color:<?php echo esc_attr((string) $cfg['outer_bg']); ?>;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;font-size:1px;line-height:1px;">
        <?php echo esc_html($preheader); ?>
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:<?php echo esc_attr((string) $cfg['outer_bg']); ?>;width:100%;">
        <tr>
            <td align="center" style="padding:28px 14px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:<?php echo esc_attr((string) $cfg['card_bg']); ?>;border-radius:<?php echo esc_attr((string) $card_radius); ?>px;overflow:hidden;border:1px solid #e5e7eb;">
                    <?php if ($is_test) : ?>
                    <tr>
                        <td style="background-color:#fef3c7;color:#92400e;font-size:12px;font-weight:600;text-align:center;padding:8px 16px;border-bottom:1px solid #fde68a;">
                            <?php esc_html_e('CORREO DE PRUEBA — Enviado desde Boletin WP', 'boletin-express'); ?>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <tr>
                        <td style="background-color:<?php echo esc_attr((string) $cfg['header_bg']); ?>;padding:24px 32px;text-align:<?php echo esc_attr($header_align); ?>;">
                            <?php if ($logo_url !== '') : ?>
                                <a href="<?php echo esc_url($site_url); ?>" style="text-decoration:none;display:inline-block;">
                                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" style="max-height:<?php echo esc_attr((string) $logo_height); ?>px;height:<?php echo esc_attr((string) $logo_height); ?>px;width:auto;display:block;border:0;<?php echo $header_align === 'center' ? 'margin:0 auto;' : ($header_align === 'right' ? 'margin-left:auto;' : ''); ?>" />
                                </a>
                            <?php endif; ?>
                            <?php if ($header_title !== '') : ?>
                                <div style="margin-top:<?php echo $logo_url !== '' ? '10px' : '0'; ?>;">
                                    <a href="<?php echo esc_url($site_url); ?>" style="text-decoration:none;font-size:<?php echo esc_attr((string) ((int) $cfg['header_title_size'])); ?>px;font-weight:<?php echo esc_attr((string) $cfg['header_title_weight']); ?>;color:<?php echo esc_attr((string) $cfg['header_title_color']); ?>;line-height:1.25;letter-spacing:-0.01em;">
                                        <?php echo esc_html($header_title); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                            <?php if ((string) $cfg['header_subtitle'] !== '') : ?>
                                <div style="margin-top:6px;font-size:<?php echo esc_attr((string) ((int) $cfg['header_desc_size'])); ?>px;font-weight:<?php echo esc_attr((string) $cfg['header_desc_weight']); ?>;color:<?php echo esc_attr((string) $cfg['header_desc_color']); ?>;line-height:1.45;">
                                    <?php echo esc_html((string) $cfg['header_subtitle']); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <?php if ($greeting !== '') : ?>
                    <tr>
                        <td style="padding:26px 32px 10px;color:<?php echo esc_attr((string) $cfg['text_color']); ?>;font-size:15px;line-height:1.6;">
                            <p style="margin:0;"><?php echo esc_html($greeting); ?></p>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <?php if ($thumbnail_url !== '') : ?>
                    <tr>
                        <td style="padding:12px 32px 0;">
                            <a href="<?php echo esc_url($post_url); ?>" style="display:block;text-decoration:none;">
                                <img src="<?php echo esc_url($thumbnail_url); ?>" alt="<?php echo esc_attr($post_title); ?>" width="536" style="width:100%;max-width:536px;height:auto;display:block;border-radius:8px;border:0;" />
                            </a>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <tr>
                        <td style="padding:22px 32px 28px;">
                            <?php if ($type_badge !== '') : ?>
                                <div style="margin:0 0 10px;">
                                    <span style="display:inline-block;padding:4px 10px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;border-radius:9999px;background-color:#eff6ff;color:<?php echo esc_attr((string) $cfg['btn_bg']); ?>;">
                                        <?php echo esc_html($type_badge); ?>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <h1 style="margin:0 0 14px;font-size:<?php echo esc_attr((string) $title_size); ?>px;line-height:1.3;font-weight:700;color:<?php echo esc_attr((string) $cfg['title_color']); ?>;">
                                <a href="<?php echo esc_url($post_url); ?>" style="color:<?php echo esc_attr((string) $cfg['title_color']); ?>;text-decoration:none;">
                                    <?php echo esc_html($post_title); ?>
                                </a>
                            </h1>

                            <?php if ($extra_meta_html !== '') : ?>
                                <div style="margin:0 0 16px;">
                                    <?php echo wp_kses_post($extra_meta_html); ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($excerpt !== '') : ?>
                            <p style="margin:0 0 26px;font-size:15px;line-height:1.65;color:<?php echo esc_attr((string) $cfg['text_color']); ?>;">
                                <?php echo esc_html($excerpt); ?>
                            </p>
                            <?php endif; ?>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td align="<?php echo esc_attr($btn_align); ?>">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td align="center" style="border-radius:<?php echo esc_attr((string) $btn_radius); ?>px;background-color:<?php echo esc_attr((string) $cfg['btn_bg']); ?>;">
                                                    <!--[if mso]>
                                                    <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url($post_url); ?>" style="height:44px;v-text-anchor:middle;width:220px;" arcsize="18%" stroke="f" fillcolor="<?php echo esc_attr((string) $cfg['btn_bg']); ?>">
                                                    <w:anchorlock/>
                                                    <center style="color:<?php echo esc_attr((string) $cfg['btn_color']); ?>;font-family:Segoe UI,Arial,sans-serif;font-size:15px;font-weight:bold;"><?php echo esc_html((string) $cfg['btn_text']); ?></center>
                                                    </v:roundrect>
                                                    <![endif]-->
                                                    <!--[if !mso]><!-->
                                                    <a href="<?php echo esc_url($post_url); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:<?php echo esc_attr((string) $cfg['btn_color']); ?>;text-decoration:none;border-radius:<?php echo esc_attr((string) $btn_radius); ?>px;">
                                                        <?php echo esc_html((string) $cfg['btn_text']); ?>
                                                    </a>
                                                    <!--<![endif]-->
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:<?php echo esc_attr((string) $cfg['footer_bg']); ?>;padding:20px 32px;border-top:1px solid #e5e7eb;text-align:center;font-size:12px;line-height:1.6;color:<?php echo esc_attr((string) $cfg['footer_text_color']); ?>;">
                            <?php if ($footer_text !== '') : ?>
                            <p style="margin:0 0 8px;">
                                <?php echo esc_html($footer_text); ?>
                            </p>
                            <?php endif; ?>
                            <p style="margin:0;">
                                <a href="<?php echo esc_url($unsubscribe_url); ?>" style="color:<?php echo esc_attr((string) $cfg['footer_text_color']); ?>;text-decoration:underline;">
                                    <?php echo esc_html((string) $cfg['unsubscribe_text']); ?>
                                </a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
        <?php

        $html = (string) ob_get_clean();

        return (string) apply_filters('bexp_post_email_html', $html, $post, $subscriber_name, $unsubscribe_url, $is_test);
    }

    /**
     * Renderiza el HTML responsive del Resumen Mensual (recopilación de todo lo publicado en el mes).
     *
     * @param list<array<string, string>> $items
     */
    public function render_monthly_digest_email(
        array $items,
        string $month_label,
        string $subscriber_name,
        string $unsubscribe_url,
        bool $is_test = false
    ): string {
        $cfg = $this->resolve_design();
        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $site_url = home_url('/');
        $display_name = trim($subscriber_name) !== '' ? $subscriber_name : __('lector', 'boletin-express');
        $logo_url = (string) $cfg['logo_url'];
        $logo_height = (int) $cfg['logo_height'];
        $header_align = (string) $cfg['header_align'];
        $card_radius = (int) $cfg['card_radius'];
        $btn_radius = (int) $cfg['btn_radius'];

        $header_title = (string) $cfg['header_title'];
        if ($header_title === '' && $logo_url === '') {
            $header_title = $site_name;
        }

        $intro_tpl = (string) $this->options->get(
            'monthly_digest_intro',
            __('Hola {nombre}, aquí tienes la recopilación de todo lo que publicamos durante {mes} en {sitio}:', 'boletin-express')
        );
        $intro = strtr($intro_tpl, [
            '{nombre}' => $display_name,
            '{mes}'    => $month_label,
            '{sitio}'  => $site_name,
        ]);

        $footer_text = strtr((string) $cfg['footer_text'], ['{nombre}' => $display_name, '{sitio}' => $site_name]);

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(get_bloginfo('language')); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html(sprintf(__('Resumen mensual de %s', 'boletin-express'), $month_label)); ?></title>
</head>
<body style="margin:0;padding:0;background-color:<?php echo esc_attr((string) $cfg['outer_bg']); ?>;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:<?php echo esc_attr((string) $cfg['outer_bg']); ?>;width:100%;">
        <tr>
            <td align="center" style="padding:28px 14px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:<?php echo esc_attr((string) $cfg['card_bg']); ?>;border-radius:<?php echo esc_attr((string) $card_radius); ?>px;overflow:hidden;border:1px solid #e5e7eb;">
                    <?php if ($is_test) : ?>
                    <tr>
                        <td style="background-color:#fef3c7;color:#92400e;font-size:12px;font-weight:600;text-align:center;padding:8px 16px;">
                            <?php esc_html_e('CORREO DE PRUEBA — Resumen Mensual de Boletin WP', 'boletin-express'); ?>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <tr>
                        <td style="background-color:<?php echo esc_attr((string) $cfg['header_bg']); ?>;padding:24px 32px;text-align:<?php echo esc_attr($header_align); ?>;">
                            <?php if ($logo_url !== '') : ?>
                                <a href="<?php echo esc_url($site_url); ?>" style="text-decoration:none;display:inline-block;">
                                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" style="max-height:<?php echo esc_attr((string) $logo_height); ?>px;height:<?php echo esc_attr((string) $logo_height); ?>px;width:auto;display:block;border:0;<?php echo $header_align === 'center' ? 'margin:0 auto;' : ($header_align === 'right' ? 'margin-left:auto;' : ''); ?>" />
                                </a>
                            <?php endif; ?>
                            <?php if ($header_title !== '') : ?>
                                <div style="margin-top:<?php echo $logo_url !== '' ? '10px' : '0'; ?>;">
                                    <a href="<?php echo esc_url($site_url); ?>" style="text-decoration:none;font-size:<?php echo esc_attr((string) ((int) $cfg['header_title_size'])); ?>px;font-weight:<?php echo esc_attr((string) $cfg['header_title_weight']); ?>;color:<?php echo esc_attr((string) $cfg['header_title_color']); ?>;">
                                        <?php echo esc_html($header_title); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                            <?php if ((string) $cfg['header_subtitle'] !== '') : ?>
                                <div style="margin-top:6px;font-size:<?php echo esc_attr((string) ((int) $cfg['header_desc_size'])); ?>px;font-weight:<?php echo esc_attr((string) $cfg['header_desc_weight']); ?>;color:<?php echo esc_attr((string) $cfg['header_desc_color']); ?>;">
                                    <?php echo esc_html((string) $cfg['header_subtitle']); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:26px 32px 10px;color:<?php echo esc_attr((string) $cfg['text_color']); ?>;font-size:15px;line-height:1.6;">
                            <h2 style="margin:0 0 10px;font-size:20px;color:<?php echo esc_attr((string) $cfg['title_color']); ?>;">
                                <?php echo esc_html(sprintf(__('Recopilación de %s', 'boletin-express'), $month_label)); ?>
                            </h2>
                            <p style="margin:0;"><?php echo esc_html($intro); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:12px 32px 24px;">
                            <?php foreach ($items as $item) : ?>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #e5e7eb;border-radius:8px;margin-bottom:14px;overflow:hidden;">
                                    <tr>
                                        <td style="padding:16px 18px;">
                                            <?php if (!empty($item['type_label'])) : ?>
                                                <div style="margin-bottom:6px;">
                                                    <span style="display:inline-block;padding:2px 8px;font-size:10px;font-weight:700;text-transform:uppercase;border-radius:9999px;background:#eff6ff;color:<?php echo esc_attr((string) $cfg['btn_bg']); ?>;">
                                                        <?php echo esc_html((string) $item['type_label']); ?>
                                                    </span>
                                                    <?php if (!empty($item['date'])) : ?>
                                                        <span style="font-size:11px;color:#6b7280;margin-left:6px;"><?php echo esc_html((string) $item['date']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>

                                            <h3 style="margin:0 0 8px;font-size:17px;line-height:1.35;">
                                                <a href="<?php echo esc_url((string) ($item['url'] ?? $site_url)); ?>" style="color:<?php echo esc_attr((string) $cfg['title_color']); ?>;text-decoration:none;">
                                                    <?php echo esc_html((string) ($item['title'] ?? '')); ?>
                                                </a>
                                            </h3>

                                            <?php if (!empty($item['excerpt'])) : ?>
                                                <p style="margin:0 0 12px;font-size:14px;line-height:1.55;color:<?php echo esc_attr((string) $cfg['text_color']); ?>;">
                                                    <?php echo esc_html((string) $item['excerpt']); ?>
                                                </p>
                                            <?php endif; ?>

                                            <a href="<?php echo esc_url((string) ($item['url'] ?? $site_url)); ?>" style="display:inline-block;padding:8px 16px;font-size:13px;font-weight:600;border-radius:<?php echo esc_attr((string) $btn_radius); ?>px;background-color:<?php echo esc_attr((string) $cfg['btn_bg']); ?>;color:<?php echo esc_attr((string) $cfg['btn_color']); ?>;text-decoration:none;">
                                                <?php echo esc_html((string) $cfg['btn_text']); ?>
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            <?php endforeach; ?>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:<?php echo esc_attr((string) $cfg['footer_bg']); ?>;padding:20px 32px;border-top:1px solid #e5e7eb;text-align:center;font-size:12px;line-height:1.6;color:<?php echo esc_attr((string) $cfg['footer_text_color']); ?>;">
                            <?php if ($footer_text !== '') : ?>
                                <p style="margin:0 0 8px;"><?php echo esc_html($footer_text); ?></p>
                            <?php endif; ?>
                            <p style="margin:0;">
                                <a href="<?php echo esc_url($unsubscribe_url); ?>" style="color:<?php echo esc_attr((string) $cfg['footer_text_color']); ?>;text-decoration:underline;">
                                    <?php echo esc_html((string) $cfg['unsubscribe_text']); ?>
                                </a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Combina opciones guardadas con sobrescrituras de vista previa en vivo.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public function resolve_design(array $overrides = []): array
    {
        $accent = sanitize_hex_color((string) $this->options->get('accent_color', '#2563eb')) ?: '#2563eb';
        $get = function (string $key, $fallback) use ($overrides) {
            return array_key_exists($key, $overrides) ? $overrides[$key] : $this->options->get($key, $fallback);
        };

        $valid_align = ['left', 'center', 'right'];
        $header_align = in_array((string) $get('email_header_align', 'left'), $valid_align, true) ? (string) $get('email_header_align', 'left') : 'left';
        $btn_align = in_array((string) $get('email_btn_align', 'left'), $valid_align, true) ? (string) $get('email_btn_align', 'left') : 'left';

        $logo = esc_url_raw((string) $get('logo_url', ''));
        if ($logo === '') {
            $logo = $this->get_site_logo_url();
        }

        $valid_weights = ['400', '500', '600', '700', '800'];
        $h_title_weight = in_array((string) $get('email_header_title_weight', '700'), $valid_weights, true)
            ? (string) $get('email_header_title_weight', '700')
            : '700';
        $h_desc_weight = in_array((string) $get('email_header_desc_weight', '400'), $valid_weights, true)
            ? (string) $get('email_header_desc_weight', '400')
            : '400';

        return [
            'logo_url'            => $logo,
            'logo_height'         => max(20, min(180, (int) $get('email_logo_height', 48))),
            'header_bg'           => sanitize_hex_color((string) $get('email_header_bg', $accent)) ?: $accent,
            'header_text_color'   => sanitize_hex_color((string) $get('email_header_text_color', '#ffffff')) ?: '#ffffff',
            'header_align'        => $header_align,
            'header_title'        => sanitize_text_field((string) $get('email_header_title', '')),
            'header_title_color'  => sanitize_hex_color((string) $get('email_header_title_color', '#ffffff')) ?: '#ffffff',
            'header_title_size'   => max(14, min(42, (int) $get('email_header_title_size', 22))),
            'header_title_weight' => $h_title_weight,
            'header_subtitle'     => sanitize_text_field((string) $get('email_header_subtitle', '')),
            'header_desc_color'   => sanitize_hex_color((string) $get('email_header_desc_color', '#e0e7ff')) ?: '#e0e7ff',
            'header_desc_size'    => max(11, min(24, (int) $get('email_header_desc_size', 14))),
            'header_desc_weight'  => $h_desc_weight,
            'show_type_badge'     => !empty($get('email_show_type_badge', true)),
            'outer_bg'            => sanitize_hex_color((string) $get('email_outer_bg', '#f3f4f6')) ?: '#f3f4f6',
            'card_bg'             => sanitize_hex_color((string) $get('email_card_bg', '#ffffff')) ?: '#ffffff',
            'card_radius'         => max(0, min(28, (int) $get('email_card_radius', 12))),
            'greeting'            => sanitize_text_field((string) $get('email_greeting', __('Hola {nombre}, tenemos una nueva nota en {sitio}:', 'boletin-express'))),
            'show_featured_image' => !empty($get('email_show_featured_image', true)),
            'title_color'         => sanitize_hex_color((string) $get('email_title_color', '#111827')) ?: '#111827',
            'title_size'          => max(16, min(36, (int) $get('email_title_size', 23))),
            'text_color'          => sanitize_hex_color((string) $get('email_text_color', '#4b5563')) ?: '#4b5563',
            'excerpt_words'       => max(10, min(150, (int) $get('excerpt_words', 35))),
            'btn_text'            => sanitize_text_field((string) $get('email_btn_text', __('Leer nota completa', 'boletin-express'))) ?: __('Leer nota completa', 'boletin-express'),
            'btn_bg'              => sanitize_hex_color((string) $get('email_btn_bg', $accent)) ?: $accent,
            'btn_color'           => sanitize_hex_color((string) $get('email_btn_color', '#ffffff')) ?: '#ffffff',
            'btn_radius'          => max(0, min(30, (int) $get('email_btn_radius', 8))),
            'btn_align'           => $btn_align,
            'footer_bg'           => sanitize_hex_color((string) $get('email_footer_bg', '#f9fafb')) ?: '#f9fafb',
            'footer_text_color'   => sanitize_hex_color((string) $get('email_footer_text_color', '#6b7280')) ?: '#6b7280',
            'footer_text'         => sanitize_text_field((string) $get('email_footer_text', __('Recibiste este correo porque te suscribiste al boletín de {sitio}.', 'boletin-express'))),
            'unsubscribe_text'    => sanitize_text_field((string) $get('email_unsubscribe_text', __('Cancelar suscripción en 1 clic', 'boletin-express'))) ?: __('Cancelar suscripción en 1 clic', 'boletin-express'),
        ];
    }

    /**
     * Genera un extracto limpio limitado a la cantidad de palabras configurada.
     */
    private function build_excerpt(\WP_Post $post, int $word_limit): string
    {
        $raw = trim((string) $post->post_excerpt);

        if ($raw === '') {
            $raw = strip_shortcodes((string) $post->post_content);
        }

        $clean = wp_strip_all_tags($raw, true);
        $clean = html_entity_decode($clean, ENT_QUOTES, 'UTF-8');

        return wp_trim_words($clean, $word_limit, '...');
    }

    /**
     * Obtiene la URL de la imagen destacada de la entrada (si existe).
     */
    private function get_featured_image_url(int $post_id): string
    {
        if ($post_id <= 0 || !has_post_thumbnail($post_id)) {
            return '';
        }

        $url = get_the_post_thumbnail_url($post_id, 'large');

        return is_string($url) ? $url : '';
    }

    /**
     * Obtiene la URL del logo del tema si no se configuró un logo personalizado.
     */
    private function get_site_logo_url(): string
    {
        $custom_logo_id = (int) get_theme_mod('custom_logo', 0);
        if ($custom_logo_id <= 0) {
            return '';
        }

        $image = wp_get_attachment_image_src($custom_logo_id, 'medium');

        return is_array($image) && !empty($image[0]) ? (string) $image[0] : '';
    }
}
