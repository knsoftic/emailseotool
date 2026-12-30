// Admin > Email Queue. The server reports every ten seconds (every two seconds
// while it does what a button asked for); in between, the progress bar and the
// times to the next emails move on every second. The speed form is never
// replaced, so a choice that is not saved yet is not lost.
(function () {
    var list = document.getElementById('queue-list');
    var figures = document.getElementById('queue-figures');
    if (!list || !figures) return;

    var run = null;     // the bar on the page now
    var breaks = [];    // buttons that wait until they can be pressed again
    var ahead = 0;
    var rounds = 0;
    var beats = 0;

    function span(seconds) {
        if (seconds < 60) return seconds + ' s';
        if (seconds < 3600) return Math.floor(seconds / 60) + ' min ' + ('0' + seconds % 60).slice(-2) + ' s';
        return Math.floor(seconds / 3600) + 'h ' + ('0' + Math.floor(seconds % 3600 / 60)).slice(-2) + 'm';
    }

    function find() {
        var box = figures.querySelector('[data-queue-run]');
        run = box && {
            box: box,
            from: +box.dataset.from,
            until: +box.dataset.until,
            due: box.dataset.queueRun === 'send' ? 'trying now' : 'any moment now',
            // The server's clock counts, not this computer's.
            ahead: Date.now() / 1000 - box.dataset.now,
        };

        var server = figures.querySelector('[data-queue-server]');
        ahead = server ? Date.now() / 1000 - server.dataset.now : 0;
        breaks = Array.prototype.slice.call(figures.querySelectorAll('[data-queue-from]'));
    }

    function tickButtons() {
        breaks = breaks.filter(function (button) {
            var left = Math.ceil(button.dataset.queueFrom - (Date.now() / 1000 - ahead));
            button.disabled = left > 0;
            button.querySelector('[data-queue-wait]').textContent = left > 0 ? '(' + span(left) + ')' : '';
            return left > 0;
        });
    }

    function tick() {
        tickButtons();
        if (!run) return;
        var now = Date.now() / 1000 - run.ahead;
        var left = Math.max(0, Math.ceil(run.until - now));
        var percent = run.until > run.from ? Math.min(100, Math.max(0, (now - run.from) / (run.until - run.from) * 100)) : 100;
        var bar = run.box.querySelector('[data-queue-bar]');

        run.box.querySelector('[data-queue-left]').textContent = left > 0 ? 'in ' + span(left) : run.due;
        bar.style.width = percent + '%';
        bar.parentNode.setAttribute('aria-valuenow', Math.round(percent));
        run.box.querySelectorAll('[data-queue-step]').forEach(function (step) {
            step.textContent = 'in ' + span(Math.max(0, Math.ceil(step.dataset.queueStep - now)));
        });
    }

    function busy(box) {
        // Not under somebody's hands: an open filter, a column being read, text being copied.
        var selection = window.getSelection && String(window.getSelection());
        var active = document.activeElement;
        return !!selection || (box.contains(active) && !isServerButton(active)) || !!box.querySelector('.viz-group:hover');
    }

    function isServerButton(element) {
        return !!element && !!element.id && !!element.closest('[data-queue-server]');
    }

    function replace(box, part) {
        if (!part || busy(box)) return false;
        var open = Array.prototype.map.call(box.querySelectorAll('details[open][id]'), function (d) { return d.id; });
        var focus = box.contains(document.activeElement) ? document.activeElement.id : '';
        box.innerHTML = part.innerHTML;
        if (focus && document.getElementById(focus)) document.getElementById(focus).focus({ preventScroll: true });
        open.forEach(function (id) {
            var details = document.getElementById(id);
            if (details) details.open = true;
        });
        return true;
    }

    function refresh() {
        if (document.hidden || !window.fetch) return;
        fetch(list.dataset.liveUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                // Signed out meanwhile: the answer is the login page, not the figures.
                return response.ok && !response.redirected ? response.text() : null;
            })
            .then(function (html) {
                if (html === null) return;
                var fresh = new DOMParser().parseFromString(html, 'text/html');
                if (replace(figures, fresh.getElementById('queue-figures'))) find();
                // The long list only every half minute.
                if (rounds++ % 3 === 0) replace(list, fresh.getElementById('queue-list'));
                tick();
            })
            .catch(function () {});
    }

    find();
    tick();
    setInterval(tick, 1000);
    setInterval(function () {
        beats++;
        if (figures.querySelector('[data-queue-pending]') || beats % 5 === 0) refresh();
    }, 2000);
    document.addEventListener('visibilitychange', refresh);
})();
