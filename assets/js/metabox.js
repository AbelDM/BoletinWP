(function () {
    'use strict';

    function initMetabox() {
        var buttons = document.querySelectorAll('.bexp-test-btn');
        if (!buttons.length) {
            return;
        }

        var config = window.bexpMetabox || {};
        var i18n = config.i18n || {};

        buttons.forEach(function (button) {
            if (button.dataset.bexpBound === 'true') {
                return;
            }
            button.dataset.bexpBound = 'true';

            button.addEventListener('click', function () {
                var container = button.closest('.bexp-metabox-test');
                var feedback = container ? container.querySelector('.bexp-test-feedback') : null;
                var postId = button.getAttribute('data-post-id') || '0';

                if (feedback) {
                    feedback.textContent = '';
                    feedback.classList.remove('is-visible', 'is-success', 'is-error');
                }

                button.disabled = true;
                button.textContent = i18n.sending || 'Enviando prueba...';

                var payload = new FormData();
                payload.append('action', 'bexp_send_test_email');
                payload.append('nonce', config.nonce || '');
                payload.append('post_id', postId);

                fetch(config.ajaxUrl || '/wp-admin/admin-ajax.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: payload
                })
                    .then(function (response) {
                        return response.json().catch(function () {
                            return { success: false, data: { message: i18n.networkError || 'Error inesperado.' } };
                        });
                    })
                    .then(function (result) {
                        if (!feedback) {
                            return;
                        }
                        var msg = (result && result.data && result.data.message)
                            ? result.data.message
                            : (i18n.networkError || 'Error al enviar la prueba.');

                        feedback.textContent = msg;
                        feedback.classList.add('is-visible', result && result.success ? 'is-success' : 'is-error');
                    })
                    .catch(function () {
                        if (!feedback) {
                            return;
                        }
                        feedback.textContent = i18n.networkError || 'Error de conexión.';
                        feedback.classList.add('is-visible', 'is-error');
                    })
                    .finally(function () {
                        button.disabled = false;
                        button.textContent = i18n.defaultLabel || 'Enviar correo de prueba';
                    });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMetabox);
    } else {
        initMetabox();
    }
})();
