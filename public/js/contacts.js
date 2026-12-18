// Email marketing contacts: ticking rows for the bulk actions, and the import button.
(function () {
    'use strict';

    // ---------- Bulk actions: shown while rows are ticked ----------
    var bar = document.querySelector('[data-bulk-bar]');
    var all = document.querySelector('[data-select-all]');
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-select-row]'));

    var refresh = function () {
        var ticked = rows.filter(function (box) { return box.checked; }).length;
        if (bar) {
            bar.classList.toggle('d-none', ticked === 0);
            bar.classList.toggle('d-flex', ticked > 0);
            bar.querySelector('[data-bulk-count]').textContent = String(ticked);
        }
        if (all) {
            all.checked = ticked > 0 && ticked === rows.length;
            all.indeterminate = ticked > 0 && ticked < rows.length;
        }
        rows.forEach(function (box) {
            box.closest('tr').classList.toggle('table-active', box.checked);
        });
    };

    if (all) {
        all.addEventListener('change', function () {
            rows.forEach(function (box) { box.checked = all.checked; });
            refresh();
        });
    }
    rows.forEach(function (box) { box.addEventListener('change', refresh); });
    refresh(); // the browser may keep ticks after "back"

    // ---------- Import: one click only, the file may take a moment ----------
    var importForm = document.querySelector('[data-import-form]');
    if (importForm) {
        importForm.addEventListener('submit', function () {
            var button = importForm.querySelector('[data-busy-text]');
            window.setTimeout(function () {
                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + button.getAttribute('data-busy-text');
            }, 0);
        });
    }
})();
