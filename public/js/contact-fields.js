/*
 * Contact form: add and remove the user's own fields (name + value rows).
 */
(function () {
    'use strict';

    const list = document.querySelector('[data-extra-fields]');
    const template = document.querySelector('[data-extra-template]');
    const add = document.querySelector('[data-add-field]');
    if (!list || !template || !add) {
        return;
    }

    const max = 20;

    function update() {
        add.disabled = list.querySelectorAll('[data-extra-field]').length >= max;
    }

    add.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        list.appendChild(row);
        row.querySelector('input').focus();
        update();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-field]');
        if (button) {
            button.closest('[data-extra-field]').remove();
            update();
        }
    });

    update();
})();
