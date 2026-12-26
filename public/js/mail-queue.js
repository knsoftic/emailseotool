// Admin > Email Queue: brings the figures and the list up to date every half
// minute while the page is on the screen. The speed form between them stays as
// it is, so a choice that is not saved yet is not lost.
(function () {
    var list = document.getElementById('queue-list');
    var figures = document.getElementById('queue-figures');
    if (!list || !figures || !window.fetch) return;

    function busy() {
        // Not under somebody's hands: an open filter, or text being copied.
        var selection = window.getSelection && String(window.getSelection());
        return document.hidden || list.contains(document.activeElement) || !!selection;
    }

    function refresh() {
        if (busy()) return;
        fetch(list.dataset.liveUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                // Signed out meanwhile: the answer is the login page, not the figures.
                return response.ok && !response.redirected ? response.text() : null;
            })
            .then(function (html) {
                if (html === null || busy()) return;
                var fresh = new DOMParser().parseFromString(html, 'text/html');
                [figures, list].forEach(function (box) {
                    var part = fresh.getElementById(box.id);
                    if (part) box.innerHTML = part.innerHTML;
                });
            })
            .catch(function () {});
    }

    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
})();
