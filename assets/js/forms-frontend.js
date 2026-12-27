(function () {
    'use strict';

    function getFieldValue(form, fieldId) {
        var fieldWrap = form.querySelector('[data-field-id="' + fieldId + '"]');
        if (!fieldWrap) {
            return '';
        }

        var checked = fieldWrap.querySelectorAll('input[type="radio"]:checked, input[type="checkbox"]:checked');
        if (checked.length > 0) {
            return Array.prototype.map.call(checked, function (el) {
                return el.value;
            }).join(', ');
        }

        var input = fieldWrap.querySelector('input:not([type="radio"]):not([type="checkbox"]), select, textarea');
        return input ? String(input.value || '').trim() : '';
    }

    function evaluateConditions(form) {
        var conditionalFields = form.querySelectorAll('[data-bexp-cl]');
        conditionalFields.forEach(function (fieldWrap) {
            var rule;
            try {
                rule = JSON.parse(fieldWrap.getAttribute('data-bexp-cl') || '{}');
            } catch (e) {
                return;
            }

            if (!rule || !rule.enabled || !rule.field_id) {
                return;
            }

            var actual = getFieldValue(form, rule.field_id).toLowerCase();
            var expected = String(rule.value || '').toLowerCase();
            var matched = false;

            if (rule.operator === 'equals') {
                matched = actual === expected;
            } else if (rule.operator === 'not_equals') {
                matched = actual !== expected;
            } else if (rule.operator === 'contains') {
                matched = actual.indexOf(expected) !== -1;
            } else if (rule.operator === 'not_empty') {
                matched = actual.length > 0;
            }

            var shouldShow = rule.action === 'hide' ? !matched : matched;
            fieldWrap.classList.toggle('is-hidden', !shouldShow);

            fieldWrap.querySelectorAll('input, select, textarea').forEach(function (el) {
                el.disabled = !shouldShow;
            });
        });
    }

    function syncChoices(form) {
        form.querySelectorAll('.bexp-pro-choice').forEach(function (label) {
            var input = label.querySelector('.bexp-choice-input');
            if (input) {
                label.classList.toggle('is-checked', Boolean(input.checked));
            }
        });

        form.querySelectorAll('[data-bexp-other-wrap]').forEach(function (wrap) {
            var toggle = wrap.querySelector('[data-bexp-other-toggle]');
            var box = wrap.querySelector('[data-bexp-other-box]');
            var textInput = box ? box.querySelector('input[type="text"]') : null;
            var active = Boolean(toggle && toggle.checked && !toggle.disabled);

            if (box) {
                box.style.display = active ? 'block' : 'none';
            }
            if (textInput) {
                textInput.disabled = !active;
                textInput.required = active;
                if (!active) {
                    textInput.value = '';
                }
            }
        });
    }

    function initRating(form) {
        form.querySelectorAll('[data-bexp-rating]').forEach(function (wrap) {
            var input = wrap.querySelector('input[type="hidden"]');
            var buttons = wrap.querySelectorAll('.bexp-star-btn');

            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var val = parseInt(btn.getAttribute('data-value') || '0', 10);
                    if (input) {
                        input.value = String(val);
                    }
                    buttons.forEach(function (b) {
                        var bVal = parseInt(b.getAttribute('data-value') || '0', 10);
                        b.classList.toggle('is-active', bVal <= val);
                    });
                    evaluateConditions(form);
                });
            });
        });
    }

    function initNps(form) {
        form.querySelectorAll('[data-bexp-nps]').forEach(function (wrap) {
            var input = wrap.querySelector('input[type="hidden"]');
            var buttons = wrap.querySelectorAll('.bexp-nps-btn');

            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var val = btn.getAttribute('data-value') || '';
                    if (input) {
                        input.value = val;
                    }
                    buttons.forEach(function (b) {
                        b.classList.toggle('is-active', b === btn);
                    });
                    evaluateConditions(form);
                });
            });
        });
    }

    function initSignature(form) {
        form.querySelectorAll('[data-bexp-signature]').forEach(function (wrap) {
            var canvas = wrap.querySelector('canvas');
            var input = wrap.querySelector('input[type="hidden"]');
            var clearBtn = wrap.querySelector('.bexp-sig-clear');
            if (!canvas || !canvas.getContext) {
                return;
            }

            var ctx = canvas.getContext('2d');
            ctx.strokeStyle = '#111827';
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            var drawing = false;

            function getPos(e) {
                var rect = canvas.getBoundingClientRect();
                var clientX = e.touches ? e.touches[0].clientX : e.clientX;
                var clientY = e.touches ? e.touches[0].clientY : e.clientY;
                return {
                    x: (clientX - rect.left) * (canvas.width / rect.width),
                    y: (clientY - rect.top) * (canvas.height / rect.height)
                };
            }

            function start(e) {
                drawing = true;
                var p = getPos(e);
                ctx.beginPath();
                ctx.moveTo(p.x, p.y);
            }

            function move(e) {
                if (!drawing) {
                    return;
                }
                e.preventDefault();
                var p = getPos(e);
                ctx.lineTo(p.x, p.y);
                ctx.stroke();
            }

            function end() {
                if (!drawing) {
                    return;
                }
                drawing = false;
                if (input) {
                    input.value = canvas.toDataURL('image/png');
                }
            }

            canvas.addEventListener('mousedown', start);
            canvas.addEventListener('mousemove', move);
            window.addEventListener('mouseup', end);
            canvas.addEventListener('touchstart', start, { passive: false });
            canvas.addEventListener('touchmove', move, { passive: false });
            canvas.addEventListener('touchend', end);

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    if (input) {
                        input.value = '';
                    }
                });
            }
        });
    }

    function initProForm(form) {
        if (form.dataset.bexpProBound === 'true') {
            return;
        }
        form.dataset.bexpProBound = 'true';

        var config = window.bexpForms || {};
        var i18n = config.i18n || {};
        var pages = form.querySelectorAll('[data-bexp-page]');
        var totalPages = pages.length;
        var currentPage = 0;
        var wrap = form.closest('.bexp-pro-wrap');
        var progressBar = wrap ? wrap.querySelector('[data-bexp-progress-bar]') : null;
        var stepText = wrap ? wrap.querySelector('[data-bexp-step-text]') : null;
        var stepPct = wrap ? wrap.querySelector('[data-bexp-step-pct]') : null;
        var feedback = form.querySelector('.bexp-pro-feedback');
        var submitBtn = form.querySelector('.bexp-pro-btn-submit');
        var submitLabel = form.querySelector('.bexp-pro-btn-label');
        var originalSubmitText = submitLabel ? submitLabel.textContent : '';

        function showFeedback(text, type) {
            if (!feedback) {
                return;
            }
            feedback.textContent = text;
            feedback.classList.remove('is-success', 'is-error');
            feedback.classList.add('is-visible', type === 'success' ? 'is-success' : 'is-error');
        }

        function goToPage(index) {
            currentPage = Math.max(0, Math.min(totalPages - 1, index));
            pages.forEach(function (page, i) {
                page.classList.toggle('is-active', i === currentPage);
            });

            if (totalPages > 1) {
                var pct = Math.round(((currentPage + 1) / totalPages) * 100);
                if (progressBar) {
                    progressBar.style.width = pct + '%';
                }
                if (stepText) {
                    stepText.textContent = (i18n.stepLabel || 'Paso') + ' ' + (currentPage + 1) + ' ' + (i18n.ofLabel || 'de') + ' ' + totalPages;
                }
                if (stepPct) {
                    stepPct.textContent = pct + '%';
                }
            }
        }

        function validatePage(pageEl) {
            var inputs = pageEl.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)');
            for (var i = 0; i < inputs.length; i++) {
                var el = inputs[i];
                if (el.hasAttribute('required') && !el.value) {
                    el.focus();
                    showFeedback(i18n.requiredStep || 'Completa los campos obligatorios antes de continuar.', 'error');
                    return false;
                }
                if (el.checkValidity && !el.checkValidity()) {
                    el.focus();
                    showFeedback(el.validationMessage || i18n.requiredStep || 'Revisa los campos marcados.', 'error');
                    return false;
                }
            }
            if (feedback) {
                feedback.classList.remove('is-visible');
            }
            return true;
        }

        form.querySelectorAll('[data-bexp-next]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (validatePage(pages[currentPage])) {
                    goToPage(currentPage + 1);
                }
            });
        });

        form.querySelectorAll('[data-bexp-prev]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                goToPage(currentPage - 1);
            });
        });

        initRating(form);
        initNps(form);
        initSignature(form);
        evaluateConditions(form);
        syncChoices(form);

        form.addEventListener('change', function (e) {
            syncChoices(form);
            if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-bexp-other-toggle') && e.target.checked) {
                var wrap = e.target.closest('[data-bexp-other-wrap]');
                var txt = wrap ? wrap.querySelector('.bexp-other-text') : null;
                if (txt) {
                    txt.focus();
                }
            }
            evaluateConditions(form);
        });
        form.addEventListener('input', function () {
            evaluateConditions(form);
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!validatePage(pages[currentPage])) {
                return;
            }

            form.classList.add('is-loading');
            if (submitBtn) {
                submitBtn.disabled = true;
            }
            if (submitLabel) {
                submitLabel.textContent = i18n.sending || 'Enviando...';
            }

            var payload = new FormData(form);
            payload.append('action', 'bexp_submit_form');

            fetch(config.ajaxUrl || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: payload
            })
                .then(function (r) {
                    return r.json().catch(function () {
                        return { success: false, data: { message: i18n.networkError || 'Error inesperado.' } };
                    });
                })
                .then(function (res) {
                    var msg = (res && res.data && res.data.message) ? res.data.message : (i18n.networkError || 'Error al enviar.');
                    if (res && res.success) {
                        showFeedback(msg, 'success');
                        form.reset();
                        goToPage(0);
                        evaluateConditions(form);
                        syncChoices(form);
                        if (res.data && res.data.redirect_url) {
                            window.location.href = res.data.redirect_url;
                        }
                    } else {
                        showFeedback(msg, 'error');
                    }
                })
                .catch(function () {
                    showFeedback(i18n.networkError || 'Error de conexión.', 'error');
                })
                .finally(function () {
                    form.classList.remove('is-loading');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                    }
                    if (submitLabel) {
                        submitLabel.textContent = originalSubmitText;
                    }
                });
        });
    }

    function boot() {
        document.querySelectorAll('form[data-bexp-pro-form="true"]').forEach(initProForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
