(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var selectAll = document.getElementById('bexp-select-all');
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                var boxes = document.querySelectorAll('.bexp-row-checkbox');
                boxes.forEach(function (box) {
                    box.checked = selectAll.checked;
                });
            });
        }

        document.querySelectorAll('[data-bexp-confirm]').forEach(function (btn) {
            btn.addEventListener('click', function (event) {
                var message = btn.getAttribute('data-bexp-confirm') || '¿Confirmas esta acción?';
                if (!window.confirm(message)) {
                    event.preventDefault();
                }
            });
        });

        var bulkForm = document.getElementById('bexp-bulk-subscribers-form');
        if (bulkForm) {
            bulkForm.addEventListener('submit', function (event) {
                var select = bulkForm.querySelector('select[name="bulk_action"]');
                if (select && select.value === 'delete') {
                    if (!window.confirm('¿Eliminar definitivamente los suscriptores seleccionados?')) {
                        event.preventDefault();
                    }
                }
            });
        }
    });
})();
