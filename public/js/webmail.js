// Webmail: list selection, stars, email frames, and new-mail notifications.
(function () {
    'use strict';

    // ---------- Message list: select rows, show the bulk actions ----------
    var list = document.querySelector('[data-mail-list]');
    if (list) {
        var all = list.querySelector('[data-select-all]');
        var actions = list.querySelector('[data-bulk-actions]');
        var rows = function () { return Array.prototype.slice.call(list.querySelectorAll('[data-select-row]')); };

        var refresh = function () {
            var boxes = rows();
            var picked = boxes.filter(function (b) { return b.checked; }).length;
            boxes.forEach(function (b) { b.closest('.mail-row').classList.toggle('selected', b.checked); });
            if (actions) {
                actions.classList.toggle('d-none', picked === 0);
                actions.classList.toggle('d-flex', picked > 0);
            }
            if (all) {
                all.checked = picked > 0 && picked === boxes.length;
                all.indeterminate = picked > 0 && picked < boxes.length;
            }
        };

        list.addEventListener('change', function (event) {
            if (event.target === all) {
                rows().forEach(function (b) { b.checked = all.checked; });
            }
            refresh();
        });
        refresh();
    }

    // ---------- Star / unstar one email in the list ----------
    var starForm = document.getElementById('mail-star-form');
    document.addEventListener('click', function (event) {
        var star = event.target.closest('[data-star]');
        if (!star || !starForm) {
            return;
        }
        event.preventDefault();
        starForm.querySelector('[name="folder"]').value = star.getAttribute('data-folder');
        starForm.querySelector('[name="uids[]"]').value = star.getAttribute('data-uid');
        starForm.querySelector('[name="action"]').value = star.getAttribute('data-star');
        star.disabled = true;
        starForm.submit();
    });

    // ---------- Buttons that ask first (data-confirm-click="Question?") ----------
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-confirm-click]');
        if (button && !window.confirm(button.getAttribute('data-confirm-click'))) {
            event.preventDefault();
        }
    });

    // ---------- Cc / Bcc links ----------
    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-reveal]');
        if (!link) {
            return;
        }
        var row = document.querySelector(link.getAttribute('data-reveal'));
        if (row) {
            row.classList.remove('d-none');
            var input = row.querySelector('input');
            if (input) { input.focus(); }
        }
        link.classList.add('d-none');
    });

    // ---------- Email frames: as tall as their content ----------
    var fit = function (frame) {
        try {
            var doc = frame.contentDocument;
            if (!doc || !doc.body) {
                return;
            }
            var height = Math.max(doc.body.scrollHeight, doc.documentElement.scrollHeight);
            frame.style.height = (height + 4) + 'px';
        } catch (e) {
            frame.style.height = '600px';
        }
    };
    Array.prototype.forEach.call(document.querySelectorAll('[data-mail-frame]'), function (frame) {
        var watch = function () {
            fit(frame);
            try {
                // Pictures that load later change the height.
                Array.prototype.forEach.call(frame.contentDocument.images, function (img) {
                    img.addEventListener('load', function () { fit(frame); });
                });
                if (window.ResizeObserver) {
                    new ResizeObserver(function () { fit(frame); }).observe(frame.contentDocument.body);
                }
            } catch (e) { /* not reachable: keep the fixed height */ }
        };
        frame.addEventListener('load', watch);
        if (frame.contentDocument && frame.contentDocument.readyState === 'complete') {
            watch();
        }
        // Closed <details> (quoted email): measure when opened.
        var details = frame.closest('details');
        if (details) {
            details.addEventListener('toggle', function () { fit(frame); });
        }
    });

    // ---------- New-mail notifications ----------
    var toasts = document.getElementById('mail-toasts');
    var url = toasts && toasts.getAttribute('data-unread-url');
    if (!url || !window.fetch) {
        return;
    }
    var every = Math.max(30, parseInt(toasts.getAttribute('data-interval'), 10) || 60) * 1000;
    var badges = document.querySelectorAll('[data-mail-unread]');
    var storeKey = 'webmail-seen-uidnext';

    var seen = {};
    try { seen = JSON.parse(localStorage.getItem(storeKey) || '{}') || {}; } catch (e) { seen = {}; }

    var toast = function (account) {
        if (!window.bootstrap || !account.latest) {
            return;
        }
        var el = document.createElement('div');
        el.className = 'toast';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');

        var head = document.createElement('div');
        head.className = 'toast-header';
        var icon = document.createElement('i');
        icon.className = 'bi bi-envelope-fill text-primary me-2';
        var title = document.createElement('strong');
        title.className = 'me-auto';
        title.textContent = 'New email';
        var where = document.createElement('small');
        where.className = 'text-body-secondary text-truncate ms-2';
        where.style.maxWidth = '160px';
        where.textContent = account.email;
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close';
        close.setAttribute('data-bs-dismiss', 'toast');
        close.setAttribute('aria-label', 'Close');
        head.append(icon, title, where, close);

        var body = document.createElement('a');
        body.className = 'toast-body d-block text-reset text-decoration-none';
        body.href = account.latest.url;
        var from = document.createElement('div');
        from.className = 'fw-semibold text-truncate';
        from.textContent = account.latest.from;
        var subject = document.createElement('div');
        subject.className = 'text-truncate';
        subject.textContent = account.latest.subject;
        body.append(from, subject);
        if (account.unseen > 1) {
            var more = document.createElement('div');
            more.className = 'small text-body-secondary';
            more.textContent = account.unseen + ' unread in this Inbox';
            body.append(more);
        }

        el.append(head, body);
        toasts.appendChild(el);
        el.addEventListener('hidden.bs.toast', function () { el.remove(); });
        new window.bootstrap.Toast(el, { delay: 8000 }).show();
    };

    // Bell menu in the top bar: the mailboxes with unread email, newest email first.
    var bellList = document.querySelector('[data-bell-list]');
    var renderBell = function (accounts) {
        if (!bellList) {
            return;
        }
        var unread = accounts.filter(function (account) { return account.unseen > 0 && account.latest; });
        bellList.textContent = '';
        if (!unread.length) {
            var empty = document.createElement('div');
            empty.className = 'notify-empty';
            empty.textContent = 'No new emails.';
            bellList.append(empty);
            return;
        }
        unread.slice(0, 6).forEach(function (account) {
            var item = document.createElement('a');
            item.className = 'notify-item';
            item.href = account.latest.url;
            var icon = document.createElement('span');
            icon.className = 'notify-item-icon';
            icon.innerHTML = '<i class="bi bi-envelope-fill"></i>';
            var body = document.createElement('span');
            body.className = 'notify-item-body';
            var from = document.createElement('span');
            from.className = 'd-block fw-semibold text-truncate';
            from.textContent = account.latest.from;
            var subject = document.createElement('span');
            subject.className = 'd-block small text-truncate';
            subject.textContent = account.latest.subject;
            var meta = document.createElement('span');
            meta.className = 'd-block small text-body-secondary text-truncate';
            meta.textContent = account.email + ' · ' + account.unseen + ' unread';
            body.append(from, subject, meta);
            item.append(icon, body);
            bellList.append(item);
        });
    };

    // Also while the tab is hidden (browsers then check about once a minute):
    // that is when a bell is needed (mail-alerts.js).
    var check = function () {
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !data.available) {
                    return;
                }
                Array.prototype.forEach.call(badges, function (badge) {
                    badge.textContent = data.total > 99 ? '99+' : String(data.total);
                    badge.hidden = data.total === 0;
                });
                renderBell(data.accounts);

                var changed = false;
                data.accounts.forEach(function (account) {
                    var key = String(account.id);
                    // A higher UIDNEXT than last time means new mail arrived.
                    if (seen[key] !== undefined && account.uidnext > seen[key] && account.unseen > 0) {
                        toast(account);
                        if (window.HunarioAlerts) { window.HunarioAlerts.newMail(account); }
                    }
                    if (seen[key] !== account.uidnext) {
                        seen[key] = account.uidnext;
                        changed = true;
                    }
                });
                if (changed) {
                    try { localStorage.setItem(storeKey, JSON.stringify(seen)); } catch (e) { /* private mode */ }
                }
            })
            .catch(function () { /* offline: try again next time */ });
    };

    check();
    setInterval(check, every);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { check(); }
    });
})();
