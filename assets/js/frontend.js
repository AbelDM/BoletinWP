(function () {
    'use strict';

    var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    function showMessage(container, text, type) {
        container.textContent = text;
        container.classList.remove('is-success', 'is-error');
        container.classList.add('is-visible', type === 'success' ? 'is-success' : 'is-error');
    }

    function clearMessage(container) {
        container.textContent = '';
        container.classList.remove('is-visible', 'is-success', 'is-error');
    }

    function initForm(form) {
        if (form.dataset.bexpBound === 'true') {
            return;
        }
        form.dataset.bexpBound = 'true';

        var nameInput = form.querySelector('input[name="name"]');
        var emailInput = form.querySelector('input[name="email"]');
        var honeypotInput = form.querySelector('input[name="bexp_website"]');
        var nonceInput = form.querySelector('input[name="nonce"]');
        var submitBtn = form.querySelector('button[type="submit"]');
        var buttonLabel = form.querySelector('.bexp-button-label');
        var messageBox = form.querySelector('.bexp-message');

        if (!nameInput || !emailInput || !submitBtn || !messageBox) {
            return;
        }

        var originalLabel = buttonLabel ? buttonLabel.textContent : submitBtn.textContent;
        var config = window.bexpFrontend || {};
        var i18n = config.i18n || {};

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            clearMessage(messageBox);
            nameInput.classList.remove('bexp-input-error');
            emailInput.classList.remove('bexp-input-error');

            var name = nameInput.value.trim();
            var email = emailInput.value.trim();

            if (name.length < 2) {
                nameInput.classList.add('bexp-input-error');
                nameInput.focus();
                showMessage(
                    messageBox,
                    i18n.invalidName || 'Por favor ingresa tu nombre (mínimo 2 caracteres).',
                    'error'
                );
                return;
            }

            if (!emailRegex.test(email)) {
                emailInput.classList.add('bexp-input-error');
                emailInput.focus();
                showMessage(
                    messageBox,
                    i18n.invalidEmail || 'Por favor ingresa un correo electrónico válido.',
                    'error'
                );
                return;
            }

            form.classList.add('is-loading');
            submitBtn.disabled = true;
            if (buttonLabel) {
                buttonLabel.textContent = i18n.sending || 'Enviando...';
            }

            var payload = new FormData();
            payload.append('action', 'bexp_subscribe');
            payload.append('nonce', nonceInput ? nonceInput.value : (config.nonce || ''));
            payload.append('name', name);
            payload.append('email', email);
            payload.append('bexp_website', honeypotInput ? honeypotInput.value : '');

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
                    var msg = (result && result.data && result.data.message)
                        ? result.data.message
                        : (i18n.networkError || 'Ocurrió un error al procesar tu solicitud.');

                    if (result && result.success) {
                        showMessage(messageBox, msg, 'success');
                        form.reset();
                    } else {
                        showMessage(messageBox, msg, 'error');
                    }
                })
                .catch(function () {
                    showMessage(
                        messageBox,
                        i18n.networkError || 'Ocurrió un error de conexión. Inténtalo nuevamente.',
                        'error'
                    );
                })
                .finally(function () {
                    form.classList.remove('is-loading');
                    submitBtn.disabled = false;
                    if (buttonLabel) {
                        buttonLabel.textContent = originalLabel;
                    }
                });
        });
    }

    function initAll() {
        var forms = document.querySelectorAll('form[data-bexp-form="true"]');
        for (var i = 0; i < forms.length; i++) {
            initForm(forms[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
