<?php
/**
 * Procesador AJAX de envíos de formularios avanzados:
 * validación, anti-spam, subida de archivos, notificaciones múltiples,
 * sincronización con Boletin WP, webhooks, registro de usuarios y envío de posts.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

use BoletinExpress\Database\EntryRepository;
use BoletinExpress\Database\FormRepository;
use BoletinExpress\Database\SubscriberRepository;
use BoletinExpress\Mail\Mailer;

defined('ABSPATH') || exit;

final class FormSubmissionHandler
{
    private FormRepository $forms;
    private EntryRepository $entries;
    private SubscriberRepository $subscribers;
    private Mailer $mailer;

    public function __construct(
        FormRepository $forms,
        EntryRepository $entries,
        SubscriberRepository $subscribers,
        Mailer $mailer
    ) {
        $this->forms = $forms;
        $this->entries = $entries;
        $this->subscribers = $subscribers;
        $this->mailer = $mailer;
    }

    /**
     * Registra el endpoint AJAX de envío de formularios.
     */
    public function register(): void
    {
        add_action('wp_ajax_bexp_submit_form', [$this, 'handle_submit']);
        add_action('wp_ajax_nopriv_bexp_submit_form', [$this, 'handle_submit']);
    }

    /**
     * Procesa el envío de un formulario avanzado.
     */
    public function handle_submit(): void
    {
        $form_id = isset($_POST['form_id']) ? absint($_POST['form_id']) : 0;
        if ($form_id <= 0) {
            wp_send_json_error(['message' => __('Formulario inválido.', 'boletin-express')], 400);
        }

        if (!check_ajax_referer('bexp_submit_form_' . $form_id, 'nonce', false)) {
            wp_send_json_error(['message' => __('Tu sesión expiró. Recarga la página e inténtalo de nuevo.', 'boletin-express')], 403);
        }

        $form = $this->forms->find($form_id);
        if ($form === null || $form['status'] !== FormRepository::STATUS_PUBLISHED) {
            wp_send_json_error(['message' => __('Este formulario no está disponible.', 'boletin-express')], 404);
        }

        $settings = FieldRegistry::sanitize_settings(is_array($form['settings'] ?? null) ? $form['settings'] : []);
        $fields_schema = is_array($form['fields'] ?? null) ? $form['fields'] : [];

        // 1. Controles Anti-spam (Honeypot, tiempo mínimo, rate-limit, CAPTCHA).
        $spam_error = $this->run_antispam_checks($settings);
        if ($spam_error !== null) {
            wp_send_json_error(['message' => $spam_error], 400);
        }

        // 2. Sanitización y validación de campos + archivos.
        $raw_fields = isset($_POST['fields']) && is_array($_POST['fields']) ? wp_unslash($_POST['fields']) : [];
        $parsed = $this->parse_and_validate_fields($fields_schema, $raw_fields);

        if ($parsed['error'] !== null) {
            wp_send_json_error(['message' => $parsed['error']], 422);
        }

        $submitted_fields = $parsed['fields'];

        // Filtro de palabras bloqueadas.
        $blocked_words = trim((string) ($settings['antispam']['blocked_words'] ?? ''));
        $is_spam = $blocked_words !== '' && $this->contains_blocked_word($submitted_fields, $blocked_words);

        // 3. Guardar entrada en bexp_entries.
        $page_url = isset($_POST['bexp_page_url']) ? esc_url_raw((string) wp_unslash($_POST['bexp_page_url'])) : home_url('/');
        $ip = $this->get_client_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr(sanitize_text_field((string) wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 250) : '';

        $entry_id = $this->entries->create(
            $form_id,
            $submitted_fields,
            [
                'page_url'   => $page_url,
                'user_agent' => $user_agent,
            ],
            $ip,
            get_current_user_id(),
            $is_spam ? EntryRepository::STATUS_SPAM : EntryRepository::STATUS_UNREAD
        );

        if ($entry_id <= 0) {
            wp_send_json_error(['message' => __('No se pudo guardar tu envío. Inténtalo más tarde.', 'boletin-express')], 500);
        }

        if (!$is_spam) {
            $this->forms->increment_entries_count($form_id, 1);

            $context = [
                'entry_id'   => $entry_id,
                'form_id'    => $form_id,
                'form_title' => (string) $form['title'],
                'page_url'   => $page_url,
                'fields'     => $submitted_fields,
            ];

            // 4. Notificaciones múltiples por correo con Smart Tags.
            $this->send_notifications($settings, $context);

            // 5. Sincronización automática con suscriptores de Boletin WP.
            $this->maybe_sync_newsletter($settings, $submitted_fields);

            // 6. Webhook saliente opcional.
            $this->maybe_fire_webhook($settings, $context);

            // 7. Registro de usuario WordPress opcional.
            $this->maybe_register_user($settings, $submitted_fields);

            // 8. Creación de entrada WordPress desde frontend opcional.
            $this->maybe_create_post($settings, $submitted_fields);
        }

        // 9. Confirmación (mensaje, redirección o pasarela de pago).
        $response = [
            'entry_id' => $entry_id,
            'message'  => SmartTags::resolve((string) $settings['confirmation_msg'], [
                'entry_id'   => $entry_id,
                'form_title' => (string) $form['title'],
                'page_url'   => $page_url,
                'fields'     => $submitted_fields,
            ]),
        ];

        if (!empty($settings['payment']['enabled']) && !empty($settings['payment']['pay_url'])) {
            $response['redirect_url'] = esc_url_raw((string) $settings['payment']['pay_url']);
        } elseif (($settings['confirmation_type'] ?? 'message') === 'redirect' && !empty($settings['confirmation_url'])) {
            $response['redirect_url'] = esc_url_raw((string) $settings['confirmation_url']);
        }

        wp_send_json_success($response);
    }

    /**
     * Ejecuta controles anti-spam (honeypot, tiempo mínimo, rate-limit, Turnstile/reCAPTCHA).
     */
    private function run_antispam_checks(array $settings): ?string
    {
        $anti = is_array($settings['antispam'] ?? null) ? $settings['antispam'] : [];

        if (!empty($anti['honeypot'])) {
            $hp = isset($_POST['bexp_hp_trap']) ? trim((string) wp_unslash($_POST['bexp_hp_trap'])) : '';
            if ($hp !== '') {
                return __('No se pudo procesar tu envío.', 'boletin-express');
            }
        }

        $min_seconds = max(0, (int) ($anti['min_seconds'] ?? 2));
        $ts = isset($_POST['bexp_ts']) ? (int) $_POST['bexp_ts'] : 0;
        if ($min_seconds > 0 && $ts > 0 && (time() - $ts) < $min_seconds) {
            return __('Por favor espera un momento antes de enviar el formulario.', 'boletin-express');
        }

        // Rate limit: máx 10 envíos cada 10 minutos por IP.
        $rl_key = 'bexp_form_rl_' . md5($this->get_client_ip());
        $attempts = (int) get_transient($rl_key);
        if ($attempts >= 10) {
            return __('Has realizado demasiados envíos seguidos. Inténtalo nuevamente en unos minutos.', 'boletin-express');
        }
        set_transient($rl_key, $attempts + 1, 600);

        $captcha_type = (string) ($anti['captcha_type'] ?? 'none');
        $captcha_secret = (string) ($anti['captcha_secret'] ?? '');

        if ($captcha_type === 'turnstile' && $captcha_secret !== '') {
            $token = isset($_POST['cf-turnstile-response']) ? sanitize_text_field((string) wp_unslash($_POST['cf-turnstile-response'])) : '';
            if (!$this->verify_remote_captcha('https://challenges.cloudflare.com/turnstile/v0/siteverify', $captcha_secret, $token)) {
                return __('La verificación anti-bot (Turnstile) falló. Inténtalo de nuevo.', 'boletin-express');
            }
        } elseif ($captcha_type === 'recaptcha' && $captcha_secret !== '') {
            $token = isset($_POST['g-recaptcha-response']) ? sanitize_text_field((string) wp_unslash($_POST['g-recaptcha-response'])) : '';
            if (!$this->verify_remote_captcha('https://www.google.com/recaptcha/api/siteverify', $captcha_secret, $token)) {
                return __('La verificación reCAPTCHA falló. Inténtalo de nuevo.', 'boletin-express');
            }
        }

        return null;
    }

    private function verify_remote_captcha(string $endpoint, string $secret, string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $response = wp_remote_post(
            $endpoint,
            [
                'timeout' => 10,
                'body'    => [
                    'secret'   => $secret,
                    'response' => $token,
                    'remoteip' => $this->get_client_ip(),
                ],
            ]
        );

        if (is_wp_error($response)) {
            return false;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        return is_array($data) && !empty($data['success']);
    }

    /**
     * Valida y sanitiza todos los campos enviados según el esquema del formulario.
     *
     * @param list<array<string, mixed>> $schema
     * @param array<string, mixed>       $raw_fields
     * @return array{fields: array<string, array<string, mixed>>, error: ?string}
     */
    private function parse_and_validate_fields(array $schema, array $raw_fields): array
    {
        $result = [];

        foreach ($schema as $field) {
            $type = (string) ($field['type'] ?? 'text');
            if (in_array($type, ['divider', 'html', 'page_break'], true)) {
                continue;
            }

            $id = sanitize_key((string) ($field['id'] ?? ''));
            $label = (string) ($field['label'] ?? $id);
            $required = !empty($field['required']);

            if ($type === 'file') {
                $upload = $this->handle_file_upload($id, $required);
                if ($upload['error'] !== null) {
                    return ['fields' => [], 'error' => $upload['error']];
                }
                $result[$id] = ['label' => $label, 'type' => $type, 'value' => $upload['url']];
                continue;
            }

            $raw = $raw_fields[$id] ?? '';

            if ($type === 'checkbox') {
                $vals = is_array($raw) ? array_values(array_filter(array_map('sanitize_text_field', $raw))) : [];
                $other_raw = isset($_POST['fields_other'][$id]) ? trim(sanitize_text_field((string) wp_unslash($_POST['fields_other'][$id]))) : '';

                $other_index = array_search('__other__', $vals, true);
                if ($other_index !== false) {
                    if ($other_raw === '') {
                        return [
                            'fields' => [],
                            'error'  => sprintf(__('Por favor especifica tu respuesta en "Otro" para "%s".', 'boletin-express'), $label),
                        ];
                    }
                    $other_prefix = trim((string) ($field['other_label'] ?? __('Otro', 'boletin-express')));
                    $vals[$other_index] = ($other_prefix !== '' ? $other_prefix : __('Otro', 'boletin-express')) . ': ' . $other_raw;
                }

                if ($required && $vals === []) {
                    return ['fields' => [], 'error' => sprintf(__('El campo "%s" es obligatorio.', 'boletin-express'), $label)];
                }
                $result[$id] = ['label' => $label, 'type' => $type, 'value' => $vals];
                continue;
            }

            if ($type === 'likert') {
                $matrix = [];
                if (is_array($raw)) {
                    foreach ($raw as $row_k => $row_v) {
                        $matrix[sanitize_text_field((string) $row_k)] = sanitize_text_field((string) $row_v);
                    }
                }
                $formatted = [];
                foreach ($matrix as $rk => $rv) {
                    $formatted[] = $rk . ': ' . $rv;
                }
                $result[$id] = ['label' => $label, 'type' => $type, 'value' => implode(' | ', $formatted)];
                continue;
            }

            if ($type === 'signature') {
                $sig = is_string($raw) ? trim($raw) : '';
                if ($sig !== '' && !str_starts_with($sig, 'data:image/png;base64,')) {
                    $sig = '';
                }
                if ($required && $sig === '') {
                    return ['fields' => [], 'error' => sprintf(__('La firma en "%s" es obligatoria.', 'boletin-express'), $label)];
                }
                $result[$id] = ['label' => $label, 'type' => $type, 'value' => $sig];
                continue;
            }

            $val = $type === 'textarea'
                ? trim(sanitize_textarea_field((string) $raw))
                : trim(sanitize_text_field((string) $raw));

            if ($required && $val === '') {
                return ['fields' => [], 'error' => sprintf(__('El campo "%s" es obligatorio.', 'boletin-express'), $label)];
            }

            if ($val !== '' && $type === 'email') {
                $val = strtolower(sanitize_email($val));
                if (!is_email($val)) {
                    return ['fields' => [], 'error' => sprintf(__('Ingresa un correo válido en "%s".', 'boletin-express'), $label)];
                }
            }

            if ($val !== '' && $type === 'url') {
                $val = esc_url_raw($val);
                if (!filter_var($val, FILTER_VALIDATE_URL)) {
                    return ['fields' => [], 'error' => sprintf(__('Ingresa una URL válida en "%s".', 'boletin-express'), $label)];
                }
            }

            $result[$id] = ['label' => $label, 'type' => $type, 'value' => $val];
        }

        return ['fields' => $result, 'error' => null];
    }

    /**
     * Sube de forma segura un archivo adjunto usando wp_handle_upload().
     *
     * @return array{url: string, error: ?string}
     */
    private function handle_file_upload(string $field_id, bool $required): array
    {
        if (empty($_FILES['bexp_files']['name'][$field_id])) {
            return $required
                ? ['url' => '', 'error' => __('Debes adjuntar el archivo obligatorio.', 'boletin-express')]
                : ['url' => '', 'error' => null];
        }

        $file = [
            'name'     => sanitize_file_name((string) $_FILES['bexp_files']['name'][$field_id]),
            'type'     => (string) ($_FILES['bexp_files']['type'][$field_id] ?? ''),
            'tmp_name' => (string) ($_FILES['bexp_files']['tmp_name'][$field_id] ?? ''),
            'error'    => (int) ($_FILES['bexp_files']['error'][$field_id] ?? UPLOAD_ERR_NO_FILE),
            'size'     => (int) ($_FILES['bexp_files']['size'][$field_id] ?? 0),
        ];

        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] <= 0 || $file['size'] > 5242880) {
            return ['url' => '', 'error' => __('El archivo adjunto no es válido o supera el límite de 5 MB.', 'boletin-express')];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $allowed_mimes = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt'  => 'text/plain',
            'csv'  => 'text/csv',
        ];

        $uploaded = wp_handle_upload($file, ['test_form' => false, 'mimes' => $allowed_mimes]);
        if (isset($uploaded['error'])) {
            return ['url' => '', 'error' => (string) $uploaded['error']];
        }

        return ['url' => esc_url_raw((string) ($uploaded['url'] ?? '')), 'error' => null];
    }

    private function contains_blocked_word(array $fields, string $blocked_raw): bool
    {
        $words = array_filter(array_map('trim', preg_split('/[\r\n,]+/', strtolower($blocked_raw)) ?: []));
        if ($words === []) {
            return false;
        }

        $haystack = strtolower(wp_json_encode($fields) ?: '');
        foreach ($words as $word) {
            if ($word !== '' && str_contains($haystack, $word)) {
                return true;
            }
        }

        return false;
    }

    private function send_notifications(array $settings, array $context): void
    {
        $notifications = is_array($settings['notifications'] ?? null) ? $settings['notifications'] : [];

        foreach ($notifications as $notif) {
            if (!is_array($notif) || empty($notif['enabled'])) {
                continue;
            }

            $to_raw = SmartTags::resolve((string) ($notif['to'] ?? '{admin_email}'), $context);
            $recipients = array_filter(array_map('sanitize_email', array_map('trim', explode(',', $to_raw))), 'is_email');
            if ($recipients === []) {
                continue;
            }

            $subject = SmartTags::resolve((string) ($notif['subject'] ?? ''), $context);
            $body_text = SmartTags::resolve((string) ($notif['body'] ?? '{all_fields}'), $context);
            $body_html = nl2br(esc_html($body_text));

            $headers = ['Content-Type: text/html; charset=UTF-8'];
            $this->mailer->dispatch(implode(',', $recipients), $subject, $body_html, $headers);
        }
    }

    private function maybe_sync_newsletter(array $settings, array $fields): void
    {
        $sync = is_array($settings['newsletter_sync'] ?? null) ? $settings['newsletter_sync'] : [];
        if (empty($sync['enabled'])) {
            return;
        }

        $email = '';
        $name = '';

        $email_key = (string) ($sync['email_field'] ?? '');
        $name_key = (string) ($sync['name_field'] ?? '');

        if ($email_key !== '' && isset($fields[$email_key])) {
            $email = (string) ($fields[$email_key]['value'] ?? '');
        }
        if ($name_key !== '' && isset($fields[$name_key])) {
            $name = (string) ($fields[$name_key]['value'] ?? '');
        }

        // Autodetección si no se mapearon explícitamente.
        if ($email === '') {
            foreach ($fields as $f) {
                if (($f['type'] ?? '') === 'email' && is_email((string) ($f['value'] ?? ''))) {
                    $email = (string) $f['value'];
                    break;
                }
            }
        }
        if ($name === '') {
            foreach ($fields as $f) {
                if (($f['type'] ?? '') === 'name' && (string) ($f['value'] ?? '') !== '') {
                    $name = (string) $f['value'];
                    break;
                }
            }
        }

        if (is_email($email)) {
            $status = ($sync['status'] ?? 'active') === 'pending'
                ? SubscriberRepository::STATUS_PENDING
                : SubscriberRepository::STATUS_ACTIVE;

            $this->subscribers->upsert_import($name, $email, SubscriberRepository::SOURCE_FORM, $status, false);
        }
    }

    private function maybe_fire_webhook(array $settings, array $context): void
    {
        $wh = is_array($settings['webhook'] ?? null) ? $settings['webhook'] : [];
        $url = esc_url_raw((string) ($wh['url'] ?? ''));

        if (empty($wh['enabled']) || $url === '') {
            return;
        }

        $payload = wp_json_encode($context, JSON_UNESCAPED_UNICODE) ?: '{}';
        $headers = ['Content-Type' => 'application/json; charset=utf-8'];

        $secret = (string) ($wh['secret'] ?? '');
        if ($secret !== '') {
            $headers['X-BoletinWP-Signature'] = hash_hmac('sha256', $payload, $secret);
        }

        wp_remote_post(
            $url,
            [
                'timeout'  => 8,
                'blocking' => false,
                'headers'  => $headers,
                'body'     => $payload,
            ]
        );
    }

    private function maybe_register_user(array $settings, array $fields): void
    {
        $ur = is_array($settings['user_registration'] ?? null) ? $settings['user_registration'] : [];
        if (empty($ur['enabled'])) {
            return;
        }

        $email_key = (string) ($ur['email_field'] ?? '');
        $name_key = (string) ($ur['name_field'] ?? '');

        $email = $email_key !== '' && isset($fields[$email_key]) ? sanitize_email((string) $fields[$email_key]['value']) : '';
        $name = $name_key !== '' && isset($fields[$name_key]) ? sanitize_text_field((string) $fields[$name_key]['value']) : '';

        if (!is_email($email) || email_exists($email)) {
            return;
        }

        $allowed_roles = ['subscriber', 'contributor', 'author'];
        $role = in_array((string) ($ur['role'] ?? 'subscriber'), $allowed_roles, true) ? (string) $ur['role'] : 'subscriber';

        $username = sanitize_user(strstr($email, '@', true) ?: $email, true);
        if (username_exists($username)) {
            $username .= '_' . wp_rand(100, 9999);
        }

        $user_id = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => wp_generate_password(16, true, true),
            'display_name' => $name !== '' ? $name : $username,
            'role'         => $role,
        ]);

        if (!is_wp_error($user_id)) {
            wp_new_user_notification($user_id, null, 'user');
        }
    }

    private function maybe_create_post(array $settings, array $fields): void
    {
        $ps = is_array($settings['post_submission'] ?? null) ? $settings['post_submission'] : [];
        if (empty($ps['enabled'])) {
            return;
        }

        $title_key = (string) ($ps['title_field'] ?? '');
        $content_key = (string) ($ps['content_field'] ?? '');

        $title = $title_key !== '' && isset($fields[$title_key]) ? sanitize_text_field((string) $fields[$title_key]['value']) : '';
        $content = $content_key !== '' && isset($fields[$content_key]) ? wp_kses_post((string) $fields[$content_key]['value']) : '';

        if ($title === '' || $content === '') {
            return;
        }

        wp_insert_post([
            'post_type'    => 'post',
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => in_array((string) ($ps['post_status'] ?? 'pending'), ['draft', 'pending', 'publish'], true)
                ? (string) $ps['post_status']
                : 'pending',
        ]);
    }

    private function get_client_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
