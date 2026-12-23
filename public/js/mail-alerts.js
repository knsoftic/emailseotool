// Alerts for new email when the user is away from the screen: a bell sound
// and a desktop notification (webmail.js calls HunarioAlerts.newMail).
// "Away" comes from screen-time.js: page hidden, another window in front, or
// no mouse/keyboard for a minute. Settings are kept in this browser
// (Profile & Settings > New email alerts).
(function () {
    'use strict';

    var SOUND_KEY = 'hunario-alert-sound';
    var DESKTOP_KEY = 'hunario-alert-desktop';
    var LAST_KEY = 'hunario-alert-last';
    var AWAY_SECONDS = 60;

    var get = function (key, fallback) {
        try { var v = localStorage.getItem(key); return v === null ? fallback : v; } catch (e) { return fallback; }
    };
    var set = function (key, value) {
        try { localStorage.setItem(key, value); } catch (e) { /* private mode */ }
    };

    // ---------- Bell ----------
    // Browsers only allow sound after the user has clicked or typed on the
    // page once; the first click or key unlocks it.
    var audio = null;
    var unlock = function () {
        var Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) { return null; }
        if (!audio) { audio = new Ctx(); }
        if (audio.state === 'suspended') { audio.resume().catch(function () {}); }
        return audio;
    };
    ['pointerdown', 'keydown'].forEach(function (name) {
        window.addEventListener(name, unlock, { capture: true, passive: true });
    });

    var tone = function (ctx, freq, start, length) {
        var osc = ctx.createOscillator();
        var gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.3, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
        osc.connect(gain).connect(ctx.destination);
        osc.start(start);
        osc.stop(start + length + 0.05);
    };

    // "Ding-dong", twice.
    var ring = function () {
        var ctx = unlock();
        if (!ctx || ctx.state !== 'running') { return false; }
        var t = ctx.currentTime + 0.05;
        [0, 1.4].forEach(function (offset) {
            tone(ctx, 1046.5, t + offset, 0.9);       // C6
            tone(ctx, 784, t + offset + 0.45, 1.1);   // G5
        });
        return true;
    };

    // ---------- Desktop notification ----------
    var canNotify = function () {
        return 'Notification' in window && Notification.permission === 'granted' && get(DESKTOP_KEY, 'on') === 'on';
    };

    var notify = function (title, body, url, tag) {
        if (!canNotify()) { return false; }
        try {
            var n = new Notification(title, { body: body, tag: tag, icon: '/favicon.ico' });
            n.onclick = function () {
                window.focus();
                if (url) { window.location.href = url; }
                n.close();
            };
            return true;
        } catch (e) {
            return false;
        }
    };

    window.HunarioAlerts = {
        // A new email arrived in `account` (from /mail/unread).
        newMail: function (account) {
            var presence = window.HunarioPresence;
            if (!presence || !presence.isAway(AWAY_SECONDS)) {
                return; // someone is looking: the toast is enough
            }
            // Several open tabs see the same email: only one rings.
            var last = parseInt(get(LAST_KEY, '0'), 10) || 0;
            if (Date.now() - last < 20000) { return; }
            set(LAST_KEY, String(Date.now()));

            if (get(SOUND_KEY, 'on') === 'on') { ring(); }
            var latest = account.latest || {};
            notify('New email: ' + (latest.from || account.email),
                (latest.subject || '') + (account.unseen > 1 ? '\n' + account.unseen + ' unread in ' + account.email : ''),
                latest.url, 'hunario-mail-' + account.id);
        },
        ring: ring,
    };

    // ---------- Settings (Profile & Settings, and the bell menu) ----------
    var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-mail-alerts]'));
    if (!boxes.length) { return; }

    var showAll = function () {
        var supported = 'Notification' in window;
        var permission = supported ? Notification.permission : 'unsupported';
        var text = {
            granted: 'Desktop notifications are allowed in this browser.',
            denied: 'Desktop notifications are blocked. Allow them in the browser\'s site settings (the lock icon next to the address).',
            default: 'Desktop notifications are not allowed yet.',
            unsupported: 'This browser cannot show desktop notifications.',
        }[permission];
        boxes.forEach(function (box) {
            var desktop = box.querySelector('[data-alert-desktop]');
            box.querySelector('[data-alert-status]').textContent = text;
            box.querySelector('[data-alert-allow]').hidden = permission !== 'default';
            desktop.disabled = permission !== 'granted';
            desktop.checked = permission === 'granted' && get(DESKTOP_KEY, 'on') === 'on';
            box.querySelector('[data-alert-sound]').checked = get(SOUND_KEY, 'on') === 'on';
        });
    };

    boxes.forEach(function (box) {
        var sound = box.querySelector('[data-alert-sound]');
        var desktop = box.querySelector('[data-alert-desktop]');
        var test = box.querySelector('[data-alert-test]');

        box.querySelector('[data-alert-allow]').addEventListener('click', function () {
            Notification.requestPermission().then(showAll, showAll);
        });
        sound.addEventListener('change', function () { set(SOUND_KEY, sound.checked ? 'on' : 'off'); showAll(); });
        desktop.addEventListener('change', function () { set(DESKTOP_KEY, desktop.checked ? 'on' : 'off'); showAll(); });
        test.addEventListener('click', function () {
            var rang = sound.checked && ring();
            var shown = notify('Test: new email', 'This is how a new email is announced when you are away.', null, 'hunario-mail-test');
            test.nextElementSibling.textContent = (rang ? 'Bell played. ' : (sound.checked ? 'The sound could not play. ' : ''))
                + (shown ? 'Notification shown.' : 'No desktop notification (not allowed or turned off).');
        });
    });

    showAll();
})();
