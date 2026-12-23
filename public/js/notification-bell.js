// Bell menu in the top bar (user/partials/notification-bell.blade.php):
// saves "Email me about new mail" as soon as a choice is clicked.
(function () {
    'use strict';

    var form = document.querySelector('[data-bell-mode]');
    if (!form || !window.fetch || !window.FormData) {
        return;
    }
    var save = form.querySelector('[data-bell-save]');
    var saved = form.querySelector('[data-bell-saved]');
    save.hidden = true;

    form.addEventListener('change', function () {
        saved.textContent = 'Saving…';
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
            .then(function () { saved.textContent = 'Saved'; })
            .catch(function () {
                saved.textContent = 'Not saved. Try again.';
                save.hidden = false;
            });
    });
})();
