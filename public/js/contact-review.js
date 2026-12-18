/*
 * Import review: choose what each column is saved as, fix cells, remove rows,
 * then "Check again" or "Import". Edited rows are sent as one JSON field.
 */
(function () {
    'use strict';

    const form = document.querySelector('[data-review-form]');
    if (!form) {
        return;
    }

    const body = form.querySelector('tbody');
    const rowsJson = form.querySelector('[data-rows-json]');
    const action = form.querySelector('[data-action]');
    const dirtyNote = form.querySelector('[data-dirty-note]');
    const emptyNote = form.querySelector('[data-filter-empty]');
    let rowsChanged = false;
    let changed = false;
    let submitting = false;

    function markChanged(rows) {
        changed = true;
        rowsChanged = rowsChanged || rows;
        dirtyNote.classList.remove('d-none');
    }

    // Column type: an own field needs a name.
    form.querySelectorAll('[data-column-field]').forEach((select) => {
        select.addEventListener('change', () => {
            const name = select.parentElement.querySelector('[data-column-name]');
            name.classList.toggle('d-none', select.value !== 'extra');
            if (select.value === 'extra') {
                name.focus();
                name.select();
            }
        });
    });
    form.querySelectorAll('[data-review-change]').forEach((input) => {
        input.addEventListener('change', () => markChanged(false));
    });

    // Cells: plain text only; Enter moves to the cell below.
    body.addEventListener('input', (event) => {
        const cell = event.target.closest('[data-cell]');
        if (cell) {
            cell.classList.add('review-edited');
            markChanged(true);
        }
    });
    body.addEventListener('paste', (event) => {
        if (!event.target.closest('[data-cell]')) {
            return;
        }
        event.preventDefault();
        const text = (event.clipboardData || window.clipboardData).getData('text').replace(/\s+/g, ' ');
        document.execCommand('insertText', false, text);
    });
    body.addEventListener('keydown', (event) => {
        const cell = event.target.closest('[data-cell]');
        if (!cell || event.key !== 'Enter') {
            return;
        }
        event.preventDefault();
        const index = Array.prototype.indexOf.call(cell.parentElement.children, cell);
        let next = cell.parentElement.nextElementSibling;
        while (next && next.hidden) {
            next = next.nextElementSibling;
        }
        if (next) {
            next.children[index].focus();
        } else {
            cell.blur();
        }
    });

    // Remove a row.
    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-row]');
        if (button) {
            button.closest('[data-row]').remove();
            markChanged(true);
            applyFilter(currentFilter);
        }
    });

    // Show all / to add / to check / skipped.
    let currentFilter = 'all';
    function applyFilter(filter) {
        currentFilter = filter;
        let shown = 0;
        body.querySelectorAll('[data-row]').forEach((row) => {
            const show = filter === 'all'
                || (filter === 'problems' && row.hasAttribute('data-problem'))
                || row.dataset.group === filter;
            row.hidden = !show;
            shown += show ? 1 : 0;
        });
        emptyNote.classList.toggle('d-none', shown > 0);
    }
    form.querySelectorAll('[data-row-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            form.querySelectorAll('[data-row-filter]').forEach((b) => b.classList.toggle('active', b === button));
            applyFilter(button.dataset.rowFilter);
        });
    });

    // Submit: which button, and the rows when they were edited.
    form.querySelectorAll('[data-submit-action]').forEach((button) => {
        button.addEventListener('click', () => {
            action.value = button.dataset.submitAction;
        });
    });
    form.addEventListener('submit', () => {
        if (rowsChanged) {
            const rows = [];
            body.querySelectorAll('[data-row]').forEach((row) => {
                rows.push(Array.from(row.querySelectorAll('[data-cell]'), (cell) => cell.innerText.replace(/\s+/g, ' ').trim()));
            });
            rowsJson.value = JSON.stringify(rows);
        }
        submitting = true;
        const clicked = form.querySelector('[data-submit-action="' + action.value + '"]');
        setTimeout(() => {
            form.querySelectorAll('[data-submit-action]').forEach((b) => { b.disabled = true; });
            if (clicked) {
                clicked.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> '
                    + (action.value === 'import' ? 'Importing…' : 'Checking…');
            }
        }, 0);
    });

    window.addEventListener('beforeunload', (event) => {
        if (changed && !submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
