<?php
/**
 * Generador de plantilla HTML responsive para correos de nuevas publicaciones.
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
     */
    public function render_post_email(\WP_Post $post, string $subscriber_name, string $unsubscribe_url, bool $is_test = false): string
    {
        $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $site_url = home_url('/');
        $accent = sanitize_hex_color((string) $this->options->get('accent_color', '#2563eb')) ?: '#2563eb';
        $excerpt_words = max(10, min(150, (int) $this->options->get('excerpt_words', 35)));

        $display_name = trim($subscriber_name) !== '' ? $subscriber_name : __('lector', 'boletin-express');
        $post_title = wp_specialchars_decode(get_the_title($post), ENT_QUOTES);
        $post_url = (string) get_permalink($post);
        $excerpt = $this->build_excerpt($post, $excerpt_words);
        $thumbnail_url = $this->get_featured_image_url($post->ID);
        $logo_url = $this->get_site_logo_url();

        $greeting = sprintf(
            /* translators: 1: Nombre del suscriptor, 2: Nombre del sitio. */
            __('Hola %1$s, tenemos una nueva nota en %2$s:', 'boletin-express'),
            $display_name,
            $site_name
        );

        $preheader = wp_trim_words($post_title . ' — ' . $excerpt, 20, '...');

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
<body style="margin:0;padding:0;background-color:#f3f4f6;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;font-size:1px;line-height:1px;">
        <?php echo esc_html($preheader); ?>
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f4f6;width:100%;">
        <tr>
            <td align="center" style="padding:28px 14px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;">
                    <?php if ($is_test) : ?>
                    <tr>
                        <td style="background-color:#fef3c7;color:#92400e;font-size:12px;font-weight:600;text-align:center;padding:8px 16px;border-bottom:1px solid #fde68a;">
                            <?php esc_html_e('CORREO DE PRUEBA — Enviado desde el editor de Boletin WP', 'boletin-express'); ?>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <tr>
                        <td style="background-color:<?php echo esc_attr($accent); ?>;padding:24px 32px;text-align:left;">
                            <a href="<?php echo esc_url($site_url); ?>" style="text-decoration:none;color:#ffffff;">
                                <?php if ($logo_url !== '') : ?>
                                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" style="max-height:44px;width:auto;display:block;border:0;" />
                                <?php else : ?>
                                    <span style="font-size:21px;font-weight:700;color:#ffffff;letter-spacing:-0.01em;"><?php echo esc_html($site_name); ?></span>
                                <?php endif; ?>
                            </a>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:28px 32px 12px;color:#374151;font-size:15px;line-height:1.6;">
                            <p style="margin:0;"><?php echo esc_html($greeting); ?></p>
                        </td>
                    </tr>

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
                            <h1 style="margin:0 0 14px;font-size:23px;line-height:1.3;font-weight:700;color:#111827;">
                                <a href="<?php echo esc_url($post_url); ?>" style="color:#111827;text-decoration:none;">
                                    <?php echo esc_html($post_title); ?>
                                </a>
                            </h1>

                            <?php if ($excerpt !== '') : ?>
                            <p style="margin:0 0 26px;font-size:15px;line-height:1.65;color:#4b5563;">
                                <?php echo esc_html($excerpt); ?>
                            </p>
                            <?php endif; ?>

                            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td align="center" style="border-radius:8px;background-color:<?php echo esc_attr($accent); ?>;">
                                        <!--[if mso]>
                                        <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url($post_url); ?>" style="height:44px;v-text-anchor:middle;width:210px;" arcsize="18%" stroke="f" fillcolor="<?php echo esc_attr($accent); ?>">
                                        <w:anchorlock/>
                                        <center style="color:#ffffff;font-family:Segoe UI,Arial,sans-serif;font-size:15px;font-weight:bold;"><?php esc_html_e('Leer nota completa', 'boletin-express'); ?></center>
                                        </v:roundrect>
                                        <![endif]-->
                                        <!--[if !mso]><!-->
                                        <a href="<?php echo esc_url($post_url); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
                                            <?php esc_html_e('Leer nota completa', 'boletin-express'); ?>
                                        </a>
                                        <!--<![endif]-->
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:#f9fafb;padding:20px 32px;border-top:1px solid #e5e7eb;text-align:center;font-size:12px;line-height:1.6;color:#6b7280;">
                            <p style="margin:0 0 8px;">
                                <?php
                                echo esc_html(
                                    sprintf(
                                        /* translators: %s: Nombre del sitio web. */
                                        __('Recibiste este correo porque te suscribiste al boletín de %s.', 'boletin-express'),
                                        $site_name
                                    )
                                );
                                ?>
                            </p>
                            <p style="margin:0;">
                                <a href="<?php echo esc_url($unsubscribe_url); ?>" style="color:#4b5563;text-decoration:underline;">
                                    <?php esc_html_e('Cancelar suscripción en 1 clic', 'boletin-express'); ?>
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
        if (!has_post_thumbnail($post_id)) {
            return '';
        }

        $url = get_the_post_thumbnail_url($post_id, 'large');

        return is_string($url) ? $url : '';
    }

    /**
     * Obtiene la URL del logo configurado en ajustes o el logo del tema.
     */
    private function get_site_logo_url(): string
    {
        $configured_logo = esc_url_raw((string) $this->options->get('logo_url', ''));
        if ($configured_logo !== '') {
            return $configured_logo;
        }

        $custom_logo_id = (int) get_theme_mod('custom_logo', 0);
        if ($custom_logo_id <= 0) {
            return '';
        }

        $image = wp_get_attachment_image_src($custom_logo_id, 'medium');

        return is_array($image) && !empty($image[0]) ? (string) $image[0] : '';
    }
}
