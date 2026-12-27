(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var shell = document.getElementById('bexp-newsletter-designer');
        if (!shell) {
            return;
        }

        var form = document.getElementById('bexp-designer-form');
        var frame = document.getElementById('bexp-email-preview-frame');
        var mockup = document.getElementById('bexp-inbox-mockup');
        var subjectEl = document.getElementById('bexp-prev-subject');
        var fromEl = document.getElementById('bexp-prev-from');
        var testEmailInput = document.getElementById('bexp-d-test-email');
        var testBtn = document.getElementById('bexp-d-send-test');
        var testStatus = document.getElementById('bexp-d-test-status');
        var ajaxUrl = shell.getAttribute('data-ajax-url') || '/wp-admin/admin-ajax.php';
        var nonce = shell.getAttribute('data-nonce') || '';
        var timer = null;

        function buildPayload(actionName) {
            var fd = new FormData();
            fd.append('action', actionName);
            fd.append('nonce', nonce);

            var inputs = form.querySelectorAll('[data-bexp-live]');
            inputs.forEach(function (el) {
                var name = el.getAttribute('name');
                if (!name) {
                    return;
                }
                if (name === 'preview_post_id') {
                    fd.append('post_id', el.value || '0');
                } else if (el.type === 'checkbox') {
                    fd.append(name, el.checked ? '1' : '0');
                } else {
                    fd.append(name, el.value);
                }
            });

            return fd;
        }

        function refreshPreview() {
            var fd = buildPayload('bexp_preview_newsletter_email');

            fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success || !res.data) {
                        return;
                    }
                    if (subjectEl) {
                        subjectEl.textContent = res.data.subject || '';
                    }
                    if (fromEl && res.data.from_email) {
                        fromEl.textContent = (res.data.from_name || '') + ' <' + res.data.from_email + '>';
                    }
                    if (frame) {
                        frame.srcdoc = res.data.html || '';
                    }
                })
                .catch(function () {});
        }

        function scheduleRefresh() {
            if (timer) {
                clearTimeout(timer);
            }
            timer = setTimeout(refreshPreview, 220);
        }

        form.querySelectorAll('[data-bexp-live]').forEach(function (el) {
            el.addEventListener('input', scheduleRefresh);
            el.addEventListener('change', scheduleRefresh);
        });

        shell.querySelectorAll('[data-bexp-device]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var device = btn.getAttribute('data-bexp-device');
                shell.querySelectorAll('[data-bexp-device]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                if (mockup) {
                    mockup.classList.toggle('is-mobile', device === 'mobile');
                }
            });
        });

        if (testBtn) {
            testBtn.addEventListener('click', function () {
                var email = testEmailInput ? testEmailInput.value.trim() : '';
                var fd = buildPayload('bexp_send_designer_test_email');
                fd.append('test_email', email);

                testBtn.disabled = true;
                testBtn.textContent = 'Enviando...';
                if (testStatus) {
                    testStatus.textContent = '';
                    testStatus.className = 'bexp-designer-test-status';
                }

                fetch(ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (!testStatus) {
                            return;
                        }
                        var msg = (res && res.data && res.data.message) ? res.data.message : 'Error al enviar correo de prueba.';
                        testStatus.textContent = msg;
                        testStatus.classList.add('is-visible', res && res.success ? 'is-success' : 'is-error');
                    })
                    .catch(function () {
                        if (testStatus) {
                            testStatus.textContent = 'Error de conexión al enviar correo de prueba.';
                            testStatus.classList.add('is-visible', 'is-error');
                        }
                    })
                    .finally(function () {
                        testBtn.disabled = false;
                        testBtn.textContent = 'Enviar prueba';
                    });
            });
        }

        refreshPreview();
    });
})();
