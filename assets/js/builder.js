(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('bexp-builder-root');
        if (!root) {
            return;
        }

        var data;
        try {
            data = JSON.parse(root.getAttribute('data-bootstrap') || '{}');
        } catch (e) {
            return;
        }

        var state = {
            formId: data.formId || 0,
            title: data.title || '',
            status: data.status || 'published',
            fields: Array.isArray(data.fields) ? data.fields : [],
            settings: data.settings || {},
            fieldTypes: data.fieldTypes || {},
            selectedIndex: -1,
            dragIndex: -1
        };

        var canvas = document.getElementById('bexp-b-canvas');
        var inspector = document.getElementById('bexp-b-inspector');
        var settingsPanel = document.getElementById('bexp-form-settings-panel');
        var titleInput = document.getElementById('bexp-b-title');
        var statusSelect = document.getElementById('bexp-b-status');
        var saveBtn = document.getElementById('bexp-b-save');
        var saveStatus = document.getElementById('bexp-b-save-status');

        function escHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function createField(type) {
            var meta = state.fieldTypes[type] || {};
            var def = meta.default || {};
            var id = type + '_' + Math.floor(1000 + Math.random() * 9000);

            return {
                id: id,
                type: type,
                label: def.label || meta.label || type,
                placeholder: def.placeholder || '',
                description: def.description || '',
                required: Boolean(def.required),
                width: def.width || 'full',
                options: Array.isArray(def.options) ? def.options.slice() : [],
                allow_other: typeof def.allow_other === 'boolean' ? def.allow_other : (type === 'checkbox'),
                other_label: def.other_label || 'Otro',
                default_value: def.default_value || '',
                conditional_logic: {
                    enabled: false,
                    action: 'show',
                    field_id: '',
                    operator: 'equals',
                    value: ''
                }
            };
        }

        function renderCanvas() {
            if (!state.fields.length) {
                canvas.innerHTML = '<div class="bexp-canvas-empty"><h3>Tu formulario está vacío</h3><p>Haz clic o arrastra campos desde el panel izquierdo para comenzar.</p></div>';
                return;
            }

            var html = '';
            state.fields.forEach(function (field, index) {
                var selectedClass = index === state.selectedIndex ? ' is-selected' : '';
                var widthClass = field.width === 'half' ? ' is-half' : ' is-full';
                var typeMeta = state.fieldTypes[field.type] || { label: field.type };
                var hasCl = field.conditional_logic && field.conditional_logic.enabled && field.conditional_logic.field_id;

                html += '<div class="bexp-canvas-field' + widthClass + selectedClass + '" draggable="true" data-index="' + index + '">';
                html += '<div class="bexp-canvas-field-head">';
                html += '<span class="bexp-canvas-field-title">' + escHtml(field.label || typeMeta.label) + (field.required ? ' <span style="color:#dc2626">*</span>' : '') + '</span>';
                html += '<div class="bexp-canvas-field-meta">';
                if (hasCl) {
                    html += '<span class="bexp-mini-tag is-cl">Condicional</span>';
                }
                html += '<span class="bexp-mini-tag">' + escHtml(typeMeta.label || field.type) + '</span>';
                html += '</div></div>';
                html += '<div class="bexp-canvas-preview-box">' + escHtml(field.placeholder || ('ID: ' + field.id)) + '</div>';
                html += '<div class="bexp-canvas-actions">';
                html += '<button type="button" data-act="up" data-idx="' + index + '">&uarr;</button>';
                html += '<button type="button" data-act="down" data-idx="' + index + '">&darr;</button>';
                html += '<button type="button" data-act="dup" data-idx="' + index + '">Duplicar</button>';
                html += '<button type="button" class="is-danger" data-act="del" data-idx="' + index + '">Eliminar</button>';
                html += '</div></div>';
            });

            canvas.innerHTML = html;

            canvas.querySelectorAll('.bexp-canvas-field').forEach(function (el) {
                var idx = parseInt(el.getAttribute('data-index'), 10);

                el.addEventListener('click', function (e) {
                    if (e.target.tagName === 'BUTTON') {
                        return;
                    }
                    state.selectedIndex = idx;
                    renderCanvas();
                    renderInspector();
                });

                el.addEventListener('dragstart', function () {
                    state.dragIndex = idx;
                });

                el.addEventListener('dragover', function (e) {
                    e.preventDefault();
                });

                el.addEventListener('drop', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var addType = e.dataTransfer.getData('text/bexp-add-type');
                    if (addType) {
                        var nf = createField(addType);
                        state.fields.splice(idx, 0, nf);
                        state.selectedIndex = idx;
                        renderCanvas();
                        renderInspector();
                        return;
                    }
                    if (state.dragIndex >= 0 && state.dragIndex !== idx) {
                        var moved = state.fields.splice(state.dragIndex, 1)[0];
                        state.fields.splice(idx, 0, moved);
                        state.selectedIndex = idx;
                        state.dragIndex = -1;
                        renderCanvas();
                        renderInspector();
                    }
                });
            });

            canvas.querySelectorAll('.bexp-canvas-actions button').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var act = btn.getAttribute('data-act');
                    var idx = parseInt(btn.getAttribute('data-idx'), 10);
                    if (act === 'up' && idx > 0) {
                        var tmp = state.fields[idx - 1];
                        state.fields[idx - 1] = state.fields[idx];
                        state.fields[idx] = tmp;
                        state.selectedIndex = idx - 1;
                    } else if (act === 'down' && idx < state.fields.length - 1) {
                        var tmp2 = state.fields[idx + 1];
                        state.fields[idx + 1] = state.fields[idx];
                        state.fields[idx] = tmp2;
                        state.selectedIndex = idx + 1;
                    } else if (act === 'dup') {
                        var copy = JSON.parse(JSON.stringify(state.fields[idx]));
                        copy.id = copy.type + '_' + Math.floor(1000 + Math.random() * 9000);
                        state.fields.splice(idx + 1, 0, copy);
                        state.selectedIndex = idx + 1;
                    } else if (act === 'del') {
                        state.fields.splice(idx, 1);
                        state.selectedIndex = -1;
                    }
                    renderCanvas();
                    renderInspector();
                });
            });
        }

        function renderInspector() {
            if (state.selectedIndex < 0 || !state.fields[state.selectedIndex]) {
                inspector.innerHTML = '<div class="bexp-inspector-empty"><p>Selecciona un campo en el lienzo para editar sus propiedades, opciones y lógica condicional.</p></div>';
                return;
            }

            var f = state.fields[state.selectedIndex];
            var meta = state.fieldTypes[f.type] || {};
            var cl = f.conditional_logic || { enabled: false, action: 'show', field_id: '', operator: 'equals', value: '' };

            var fieldOptionsHtml = '<option value="">— Elegir campo —</option>';
            state.fields.forEach(function (other, i) {
                if (i !== state.selectedIndex && other.type !== 'divider' && other.type !== 'html' && other.type !== 'page_break') {
                    fieldOptionsHtml += '<option value="' + escHtml(other.id) + '"' + (cl.field_id === other.id ? ' selected' : '') + '>' + escHtml(other.label || other.id) + '</option>';
                }
            });

            var html = '<h3>Propiedades del campo</h3>';
            html += '<div class="bexp-inspector-group"><label>ID del campo (Smart Tag)</label><input type="text" id="bexp-f-id" value="' + escHtml(f.id) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Etiqueta</label><input type="text" id="bexp-f-label" value="' + escHtml(f.label) + '" /></div>';

            if (f.type !== 'divider' && f.type !== 'html' && f.type !== 'page_break') {
                html += '<div class="bexp-inspector-group"><label>Placeholder</label><input type="text" id="bexp-f-placeholder" value="' + escHtml(f.placeholder) + '" /></div>';
                html += '<div class="bexp-inspector-group"><label>Descripción / Ayuda</label><input type="text" id="bexp-f-desc" value="' + escHtml(f.description) + '" /></div>';
                html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="bexp-f-req"' + (f.required ? ' checked' : '') + ' /> Campo obligatorio</label></div>';
                html += '<div class="bexp-inspector-group"><label>Ancho en cuadrícula</label><select id="bexp-f-width"><option value="full"' + (f.width === 'full' ? ' selected' : '') + '>100% (Ancho completo)</option><option value="half"' + (f.width === 'half' ? ' selected' : '') + '>50% (Media columna)</option></select></div>';
            }

            if (meta.has_opts) {
                html += '<div class="bexp-inspector-group"><label>Opciones (una por línea)</label><textarea id="bexp-f-options" rows="4">' + escHtml((f.options || []).join('\n')) + '</textarea></div>';
            }

            if (f.type === 'checkbox') {
                var allowOther = f.allow_other !== false;
                html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="bexp-f-allow-other"' + (allowOther ? ' checked' : '') + ' /> Incluir opción "Otro" (permite escribir respuesta)</label></div>';
                html += '<div class="bexp-inspector-group"><label>Etiqueta de opción "Otro"</label><input type="text" id="bexp-f-other-label" value="' + escHtml(f.other_label || 'Otro') + '" /></div>';
            }

            if (f.type === 'html' || f.type === 'hidden') {
                html += '<div class="bexp-inspector-group"><label>' + (f.type === 'html' ? 'Código HTML' : 'Valor por defecto / Smart Tag') + '</label><textarea id="bexp-f-default" rows="3">' + escHtml(f.default_value) + '</textarea></div>';
            }

            if (f.type !== 'hidden' && f.type !== 'page_break') {
                html += '<div class="bexp-inspector-section"><h4>Lógica Condicional</h4>';
                html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="bexp-cl-enabled"' + (cl.enabled ? ' checked' : '') + ' /> Activar lógica condicional</label></div>';
                html += '<div class="bexp-inspector-group"><label>Acción</label><select id="bexp-cl-action"><option value="show"' + (cl.action === 'show' ? ' selected' : '') + '>Mostrar este campo si...</option><option value="hide"' + (cl.action === 'hide' ? ' selected' : '') + '>Ocultar este campo si...</option></select></div>';
                html += '<div class="bexp-inspector-group"><label>Campo origen</label><select id="bexp-cl-field">' + fieldOptionsHtml + '</select></div>';
                html += '<div class="bexp-inspector-group"><label>Condición</label><select id="bexp-cl-op"><option value="equals"' + (cl.operator === 'equals' ? ' selected' : '') + '>Es igual a</option><option value="not_equals"' + (cl.operator === 'not_equals' ? ' selected' : '') + '>Es distinto de</option><option value="contains"' + (cl.operator === 'contains' ? ' selected' : '') + '>Contiene</option><option value="not_empty"' + (cl.operator === 'not_empty' ? ' selected' : '') + '>No está vacío</option></select></div>';
                html += '<div class="bexp-inspector-group"><label>Valor esperado</label><input type="text" id="bexp-cl-val" value="' + escHtml(cl.value) + '" /></div>';
                html += '</div>';
            }

            inspector.innerHTML = html;

            function bind(id, cb) {
                var el = document.getElementById(id);
                if (el) {
                    el.addEventListener('input', function () { cb(el); renderCanvas(); });
                    el.addEventListener('change', function () { cb(el); renderCanvas(); });
                }
            }

            bind('bexp-f-id', function (el) { f.id = el.value.toLowerCase().replace(/[^a-z0-9_-]/g, ''); });
            bind('bexp-f-label', function (el) { f.label = el.value; });
            bind('bexp-f-placeholder', function (el) { f.placeholder = el.value; });
            bind('bexp-f-desc', function (el) { f.description = el.value; });
            bind('bexp-f-req', function (el) { f.required = el.checked; });
            bind('bexp-f-width', function (el) { f.width = el.value; });
            bind('bexp-f-options', function (el) {
                f.options = el.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
            });
            bind('bexp-f-allow-other', function (el) { f.allow_other = el.checked; });
            bind('bexp-f-other-label', function (el) { f.other_label = el.value; });
            bind('bexp-f-default', function (el) { f.default_value = el.value; });

            function ensureCl() {
                if (!f.conditional_logic) {
                    f.conditional_logic = { enabled: false, action: 'show', field_id: '', operator: 'equals', value: '' };
                }
                return f.conditional_logic;
            }
            bind('bexp-cl-enabled', function (el) { ensureCl().enabled = el.checked; });
            bind('bexp-cl-action', function (el) { ensureCl().action = el.value; });
            bind('bexp-cl-field', function (el) { ensureCl().field_id = el.value; });
            bind('bexp-cl-op', function (el) { ensureCl().operator = el.value; });
            bind('bexp-cl-val', function (el) { ensureCl().value = el.value; });
        }

        function renderSettingsPanel() {
            var s = state.settings;
            var notif = (s.notifications && s.notifications[0]) ? s.notifications[0] : { enabled: true, to: '{admin_email}', subject: 'Nuevo envío en {form_title}', body: '{all_fields}' };
            var ns = s.newsletter_sync || { enabled: true, status: 'active' };
            var anti = s.antispam || { honeypot: true, min_seconds: 2, blocked_words: '', captcha_type: 'none', captcha_site: '', captcha_secret: '' };
            var wh = s.webhook || { enabled: false, url: '', secret: '' };
            var ur = s.user_registration || { enabled: false, role: 'subscriber', email_field: '', name_field: '' };
            var ps = s.post_submission || { enabled: false, post_status: 'pending', title_field: '', content_field: '' };
            var pay = s.payment || { enabled: false, provider: 'stripe', currency: 'USD', amount: '0.00', pay_url: '' };

            var html = '';
            html += '<div class="bexp-inspector-section" style="border-top:none;padding-top:0;margin-top:0;"><h4>Diseño, Visibilidad y Tipografía</h4>';
            html += '<div class="bexp-inspector-group"><label>Tema visual</label><select id="s-theme"><option value="modern"' + (s.theme === 'modern' ? ' selected' : '') + '>Moderno</option><option value="minimal"' + (s.theme === 'minimal' ? ' selected' : '') + '>Minimalista</option><option value="classic"' + (s.theme === 'classic' ? ' selected' : '') + '>Clásico</option><option value="dark"' + (s.theme === 'dark' ? ' selected' : '') + '>Oscuro</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Modo de visualización</label><select id="s-layout"><option value="standard"' + (s.layout_mode === 'standard' ? ' selected' : '') + '>Estándar / Multipaso</option><option value="conversational"' + (s.layout_mode === 'conversational' ? ' selected' : '') + '>Conversacional (1 pregunta a la vez)</option></select></div>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-show-title"' + (s.show_title !== false ? ' checked' : '') + ' /> Mostrar título del formulario</label></div>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-show-labels"' + (s.show_labels !== false ? ' checked' : '') + ' /> Mostrar nombre de los campos (etiquetas)</label></div>';
            html += '<div class="bexp-inspector-group"><label>Color del título</label><input type="color" id="s-title-color" value="' + escHtml(s.title_color || '#111827') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Tamaño del título (px)</label><input type="number" id="s-title-size" min="12" max="48" value="' + escHtml(s.title_size || 22) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Grosor del título</label><select id="s-title-weight"><option value="400"' + (String(s.title_weight) === '400' ? ' selected' : '') + '>Normal (400)</option><option value="500"' + (String(s.title_weight) === '500' ? ' selected' : '') + '>Medio (500)</option><option value="600"' + (String(s.title_weight) === '600' ? ' selected' : '') + '>Semi-negrita (600)</option><option value="700"' + (String(s.title_weight || '700') === '700' ? ' selected' : '') + '>Negrita (700)</option><option value="800"' + (String(s.title_weight) === '800' ? ' selected' : '') + '>Extra negrita (800)</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Color de acento general</label><input type="color" id="s-accent" value="' + escHtml(s.accent_color || '#2563eb') + '" /></div>';
            html += '</div>';

            html += '<div class="bexp-inspector-section"><h4>Estilo y Animación del Botón</h4>';
            html += '<div class="bexp-inspector-group"><label>Texto del botón</label><input type="text" id="s-submit" value="' + escHtml(s.submit_text || 'Enviar') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Color de fondo del botón</label><input type="color" id="s-btn-bg" value="' + escHtml(s.btn_bg_color || s.accent_color || '#2563eb') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Color de fondo Hover</label><input type="color" id="s-btn-hbg" value="' + escHtml(s.btn_hover_bg_color || '#1d4ed8') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Color del texto del botón</label><input type="color" id="s-btn-col" value="' + escHtml(s.btn_text_color || '#ffffff') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Color del texto Hover</label><input type="color" id="s-btn-hcol" value="' + escHtml(s.btn_hover_text_color || '#ffffff') + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Tamaño de texto del botón (px)</label><input type="number" id="s-btn-size" min="11" max="28" value="' + escHtml(s.btn_font_size || 15) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Grosor de texto del botón</label><select id="s-btn-weight"><option value="400"' + (String(s.btn_font_weight) === '400' ? ' selected' : '') + '>Normal (400)</option><option value="500"' + (String(s.btn_font_weight) === '500' ? ' selected' : '') + '>Medio (500)</option><option value="600"' + (String(s.btn_font_weight || '600') === '600' ? ' selected' : '') + '>Semi-negrita (600)</option><option value="700"' + (String(s.btn_font_weight) === '700' ? ' selected' : '') + '>Negrita (700)</option><option value="800"' + (String(s.btn_font_weight) === '800' ? ' selected' : '') + '>Extra negrita (800)</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Animación al pasar el cursor (Hover)</label><select id="s-btn-anim"><option value="lift"' + ((s.btn_animation || 'lift') === 'lift' ? ' selected' : '') + '>Elevar suave (Lift)</option><option value="shine"' + (s.btn_animation === 'shine' ? ' selected' : '') + '>Brillo deslizante (Shine)</option><option value="glow"' + (s.btn_animation === 'glow' ? ' selected' : '') + '>Resplandor (Glow)</option><option value="scale"' + (s.btn_animation === 'scale' ? ' selected' : '') + '>Zoom suave (Scale)</option><option value="pulse"' + (s.btn_animation === 'pulse' ? ' selected' : '') + '>Pulso (Pulse)</option><option value="none"' + (s.btn_animation === 'none' ? ' selected' : '') + '>Sin animación</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Confirmación</label><select id="s-conf-type"><option value="message"' + (s.confirmation_type === 'message' ? ' selected' : '') + '>Mostrar mensaje</option><option value="redirect"' + (s.confirmation_type === 'redirect' ? ' selected' : '') + '>Redirigir a URL</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Mensaje de confirmación</label><textarea id="s-conf-msg" rows="2">' + escHtml(s.confirmation_msg || '') + '</textarea></div>';
            html += '<div class="bexp-inspector-group"><label>URL de redirección</label><input type="url" id="s-conf-url" value="' + escHtml(s.confirmation_url || '') + '" placeholder="https://" /></div>';
            html += '</div>';

            html += '<div class="bexp-inspector-section"><h4>Notificación por Correo (Smart Tags)</h4>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-n-en"' + (notif.enabled ? ' checked' : '') + ' /> Enviar correo al recibir envío</label></div>';
            html += '<div class="bexp-inspector-group"><label>Destinatarios</label><input type="text" id="s-n-to" value="' + escHtml(notif.to) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Asunto</label><input type="text" id="s-n-sub" value="' + escHtml(notif.subject) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Cuerpo ({all_fields}, {form_title})</label><textarea id="s-n-body" rows="3">' + escHtml(notif.body) + '</textarea></div>';
            html += '</div>';

            html += '<div class="bexp-inspector-section"><h4>Sincronizar con Boletin WP</h4>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-ns-en"' + (ns.enabled ? ' checked' : '') + ' /> Guardar correo en lista de suscriptores</label></div>';
            html += '<div class="bexp-inspector-group"><label>Estado al sincronizar</label><select id="s-ns-st"><option value="active"' + (ns.status === 'active' ? ' selected' : '') + '>Activo</option><option value="pending"' + (ns.status === 'pending' ? ' selected' : '') + '>Pendiente</option></select></div>';
            html += '</div>';

            html += '<div class="bexp-inspector-section"><h4>Anti-Spam Pro</h4>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-a-hp"' + (anti.honeypot ? ' checked' : '') + ' /> Honeypot oculto</label></div>';
            html += '<div class="bexp-inspector-group"><label>Tiempo mínimo (seg)</label><input type="number" id="s-a-sec" min="0" max="60" value="' + escHtml(anti.min_seconds) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Palabras bloqueadas (comas)</label><input type="text" id="s-a-words" value="' + escHtml(anti.blocked_words) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>CAPTCHA</label><select id="s-a-cap"><option value="none"' + (anti.captcha_type === 'none' ? ' selected' : '') + '>Desactivado</option><option value="turnstile"' + (anti.captcha_type === 'turnstile' ? ' selected' : '') + '>Cloudflare Turnstile</option><option value="recaptcha"' + (anti.captcha_type === 'recaptcha' ? ' selected' : '') + '>Google reCAPTCHA v2</option></select></div>';
            html += '<div class="bexp-inspector-group"><label>Site Key</label><input type="text" id="s-a-site" value="' + escHtml(anti.captcha_site) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label>Secret Key</label><input type="text" id="s-a-secret" value="' + escHtml(anti.captcha_secret) + '" /></div>';
            html += '</div>';

            html += '<div class="bexp-inspector-section"><h4>Webhooks, Usuarios, Posts y Pagos</h4>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-wh-en"' + (wh.enabled ? ' checked' : '') + ' /> Activar Webhook saliente</label></div>';
            html += '<div class="bexp-inspector-group"><label>Webhook URL</label><input type="url" id="s-wh-url" value="' + escHtml(wh.url) + '" placeholder="https://" /></div>';
            html += '<div class="bexp-inspector-group"><label>Webhook Secret (HMAC)</label><input type="text" id="s-wh-sec" value="' + escHtml(wh.secret) + '" /></div>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-ur-en"' + (ur.enabled ? ' checked' : '') + ' /> Registrar usuario WordPress</label></div>';
            html += '<div class="bexp-inspector-group"><label>ID campo correo (registro)</label><input type="text" id="s-ur-em" value="' + escHtml(ur.email_field) + '" placeholder="correo" /></div>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-ps-en"' + (ps.enabled ? ' checked' : '') + ' /> Crear entrada (Post) al enviar</label></div>';
            html += '<div class="bexp-inspector-group"><label>ID campo título / contenido</label><input type="text" id="s-ps-ti" value="' + escHtml(ps.title_field) + '" placeholder="asunto" /><input type="text" id="s-ps-co" value="' + escHtml(ps.content_field) + '" placeholder="mensaje" style="margin-top:4px;" /></div>';
            html += '<div class="bexp-inspector-group"><label><input type="checkbox" id="s-pay-en"' + (pay.enabled ? ' checked' : '') + ' /> Activar pago (Stripe/PayPal Link)</label></div>';
            html += '<div class="bexp-inspector-group"><label>Monto y moneda</label><input type="text" id="s-pay-cur" value="' + escHtml(pay.currency) + '" placeholder="USD" /><input type="text" id="s-pay-amt" value="' + escHtml(pay.amount) + '" placeholder="25.00" style="margin-top:4px;" /></div>';
            html += '<div class="bexp-inspector-group"><label>URL de checkout (Stripe/PayPal)</label><input type="url" id="s-pay-url" value="' + escHtml(pay.pay_url) + '" placeholder="https://buy.stripe.com/..." /></div>';
            html += '</div>';

            settingsPanel.innerHTML = html;

            function sbind(id, fn) {
                var el = document.getElementById(id);
                if (el) {
                    el.addEventListener('input', function () { fn(el); });
                    el.addEventListener('change', function () { fn(el); });
                }
            }

            sbind('s-theme', function (el) { state.settings.theme = el.value; });
            sbind('s-layout', function (el) { state.settings.layout_mode = el.value; });
            sbind('s-show-title', function (el) { state.settings.show_title = el.checked; });
            sbind('s-show-labels', function (el) { state.settings.show_labels = el.checked; });
            sbind('s-title-color', function (el) { state.settings.title_color = el.value; });
            sbind('s-title-size', function (el) { state.settings.title_size = parseInt(el.value || '22', 10); });
            sbind('s-title-weight', function (el) { state.settings.title_weight = el.value; });
            sbind('s-accent', function (el) { state.settings.accent_color = el.value; });
            sbind('s-submit', function (el) { state.settings.submit_text = el.value; });
            sbind('s-btn-bg', function (el) { state.settings.btn_bg_color = el.value; });
            sbind('s-btn-hbg', function (el) { state.settings.btn_hover_bg_color = el.value; });
            sbind('s-btn-col', function (el) { state.settings.btn_text_color = el.value; });
            sbind('s-btn-hcol', function (el) { state.settings.btn_hover_text_color = el.value; });
            sbind('s-btn-size', function (el) { state.settings.btn_font_size = parseInt(el.value || '15', 10); });
            sbind('s-btn-weight', function (el) { state.settings.btn_font_weight = el.value; });
            sbind('s-btn-anim', function (el) { state.settings.btn_animation = el.value; });
            sbind('s-conf-type', function (el) { state.settings.confirmation_type = el.value; });
            sbind('s-conf-msg', function (el) { state.settings.confirmation_msg = el.value; });
            sbind('s-conf-url', function (el) { state.settings.confirmation_url = el.value; });

            if (!Array.isArray(state.settings.notifications) || !state.settings.notifications.length) {
                state.settings.notifications = [notif];
            }
            sbind('s-n-en', function (el) { state.settings.notifications[0].enabled = el.checked; });
            sbind('s-n-to', function (el) { state.settings.notifications[0].to = el.value; });
            sbind('s-n-sub', function (el) { state.settings.notifications[0].subject = el.value; });
            sbind('s-n-body', function (el) { state.settings.notifications[0].body = el.value; });

            state.settings.newsletter_sync = ns;
            sbind('s-ns-en', function (el) { state.settings.newsletter_sync.enabled = el.checked; });
            sbind('s-ns-st', function (el) { state.settings.newsletter_sync.status = el.value; });

            state.settings.antispam = anti;
            sbind('s-a-hp', function (el) { state.settings.antispam.honeypot = el.checked; });
            sbind('s-a-sec', function (el) { state.settings.antispam.min_seconds = parseInt(el.value || '0', 10); });
            sbind('s-a-words', function (el) { state.settings.antispam.blocked_words = el.value; });
            sbind('s-a-cap', function (el) { state.settings.antispam.captcha_type = el.value; });
            sbind('s-a-site', function (el) { state.settings.antispam.captcha_site = el.value; });
            sbind('s-a-secret', function (el) { state.settings.antispam.captcha_secret = el.value; });

            state.settings.webhook = wh;
            sbind('s-wh-en', function (el) { state.settings.webhook.enabled = el.checked; });
            sbind('s-wh-url', function (el) { state.settings.webhook.url = el.value; });
            sbind('s-wh-sec', function (el) { state.settings.webhook.secret = el.value; });

            state.settings.user_registration = ur;
            sbind('s-ur-en', function (el) { state.settings.user_registration.enabled = el.checked; });
            sbind('s-ur-em', function (el) { state.settings.user_registration.email_field = el.value; });

            state.settings.post_submission = ps;
            sbind('s-ps-en', function (el) { state.settings.post_submission.enabled = el.checked; });
            sbind('s-ps-ti', function (el) { state.settings.post_submission.title_field = el.value; });
            sbind('s-ps-co', function (el) { state.settings.post_submission.content_field = el.value; });

            state.settings.payment = pay;
            sbind('s-pay-en', function (el) { state.settings.payment.enabled = el.checked; });
            sbind('s-pay-cur', function (el) { state.settings.payment.currency = el.value; });
            sbind('s-pay-amt', function (el) { state.settings.payment.amount = el.value; });
            sbind('s-pay-url', function (el) { state.settings.payment.pay_url = el.value; });
        }

        // Pestañas izquierda (Campos / Ajustes Pro)
        root.querySelectorAll('[data-bexp-left-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-bexp-left-tab');
                root.querySelectorAll('[data-bexp-left-tab]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                root.querySelectorAll('[data-bexp-pane]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-bexp-pane') === target); });
            });
        });

        // Paleta de campos (clic o drag & drop)
        root.querySelectorAll('[data-add-type]').forEach(function (btn) {
            var type = btn.getAttribute('data-add-type');
            btn.addEventListener('click', function () {
                var nf = createField(type);
                state.fields.push(nf);
                state.selectedIndex = state.fields.length - 1;
                renderCanvas();
                renderInspector();
            });
            btn.addEventListener('dragstart', function (e) {
                e.dataTransfer.setData('text/bexp-add-type', type);
            });
        });

        canvas.addEventListener('dragover', function (e) {
            e.preventDefault();
            canvas.classList.add('is-drag-over');
        });
        canvas.addEventListener('dragleave', function () {
            canvas.classList.remove('is-drag-over');
        });
        canvas.addEventListener('drop', function (e) {
            e.preventDefault();
            canvas.classList.remove('is-drag-over');
            var addType = e.dataTransfer.getData('text/bexp-add-type');
            if (addType) {
                var nf = createField(addType);
                state.fields.push(nf);
                state.selectedIndex = state.fields.length - 1;
                renderCanvas();
                renderInspector();
            }
        });

        if (titleInput) {
            titleInput.addEventListener('input', function () { state.title = titleInput.value; });
        }
        if (statusSelect) {
            statusSelect.addEventListener('change', function () { state.status = statusSelect.value; });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                saveBtn.disabled = true;
                saveStatus.textContent = 'Guardando...';

                var payload = new FormData();
                payload.append('action', 'bexp_save_form');
                payload.append('nonce', data.nonce || '');
                payload.append('form_id', String(state.formId));
                payload.append('title', state.title);
                payload.append('status', state.status);
                payload.append('fields_json', JSON.stringify(state.fields));
                payload.append('settings_json', JSON.stringify(state.settings));

                fetch(data.ajaxUrl || '/wp-admin/admin-ajax.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: payload
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success) {
                            saveStatus.textContent = res.data.message || 'Guardado';
                        } else {
                            saveStatus.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error al guardar';
                        }
                    })
                    .catch(function () {
                        saveStatus.textContent = 'Error de conexión';
                    })
                    .finally(function () {
                        saveBtn.disabled = false;
                    });
            });
        }

        renderCanvas();
        renderInspector();
        renderSettingsPanel();
    });
})();
