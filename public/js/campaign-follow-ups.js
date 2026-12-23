// Campaign form: add and remove follow-ups (resources/views/user/marketing/campaigns/create.blade.php).
(() => {
    const list = document.getElementById('follow-ups');
    const empty = document.getElementById('follow-up-row');
    const add = document.getElementById('follow-up-add');
    if (!list || !empty || !add) {
        return;
    }

    const max = parseInt(list.dataset.max || '5', 10);
    const noTemplates = add.disabled; // the user has no templates yet
    const rows = () => list.querySelectorAll('[data-follow-up-row]');
    let next = rows().length;

    const refresh = () => {
        rows().forEach((row, i) => {
            const title = row.querySelector('[data-follow-up-title]');
            if (title) {
                title.textContent = 'Follow-up ' + (i + 1);
            }
        });
        add.disabled = noTemplates || rows().length >= max;
    };

    add.addEventListener('click', () => {
        if (add.disabled) {
            return;
        }
        list.insertAdjacentHTML('beforeend', empty.innerHTML.split('__INDEX__').join(String(next++)));
        refresh();
        const added = rows()[rows().length - 1];
        added?.querySelector('select')?.focus();
    });

    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-follow-up-remove]');
        if (!remove) {
            return;
        }
        remove.closest('[data-follow-up-row]')?.remove();
        refresh();
        add.focus();
    });

    refresh();
})();
