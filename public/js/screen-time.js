// Screen time in the user panel (App\Services\ScreenTime).
//
// Counts, for this page:
//   - on screen: the tab is shown and the browser window has focus;
//   - active:    on screen, with mouse, keyboard, scroll or touch in the last
//                data-idle seconds (idle = on screen, nobody moving).
// Only the two numbers are sent; nothing typed or clicked is recorded.
//
// Also tells other scripts whether the user is away (window.HunarioPresence),
// so a new email can ring a bell when nobody is looking (webmail.js).
(function () {
    'use strict';

    var lastInput = Date.now();
    ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'pointerdown'].forEach(function (name) {
        window.addEventListener(name, function () { lastInput = Date.now(); }, { passive: true, capture: true });
    });

    var onScreen = function () {
        return document.visibilityState === 'visible' && document.hasFocus();
    };

    window.HunarioPresence = {
        // Away: the page is hidden, another window has focus, or no mouse or
        // keyboard for `seconds`.
        isAway: function (seconds) {
            return !onScreen() || Date.now() - lastInput > (seconds || 60) * 1000;
        },
    };

    var box = document.getElementById('screen-time');
    var url = box && box.getAttribute('data-url');
    var token = document.querySelector('meta[name="csrf-token"]');
    if (!url || !token || !window.FormData) {
        return;
    }

    var idleAfter = (parseInt(box.getAttribute('data-idle'), 10) || 15) * 1000;
    var every = parseInt(box.getAttribute('data-every'), 10) || 30;
    var visible = 0;
    var active = 0;
    var lastTick = Date.now();

    var send = function () {
        var v = Math.floor(visible);
        var a = Math.min(Math.floor(active), v);
        if (v < 1) {
            return;
        }
        visible -= v;
        active = Math.max(0, active - a);

        var data = new FormData();
        data.append('_token', token.getAttribute('content'));
        data.append('visible', String(v));
        data.append('active', String(a));
        // sendBeacon still goes out while the page is closing.
        if (!(navigator.sendBeacon && navigator.sendBeacon(url, data))) {
            fetch(url, { method: 'POST', body: data, credentials: 'same-origin', keepalive: true }).catch(function () {});
        }
    };

    setInterval(function () {
        var now = Date.now();
        // At most 5 s per tick: a sleeping laptop does not add its sleep time.
        var step = Math.min(now - lastTick, 5000) / 1000;
        lastTick = now;
        if (onScreen()) {
            visible += step;
            if (now - lastInput < idleAfter) {
                active += step;
            }
        }
        if (visible >= every) {
            send();
        }
    }, 1000);

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') { send(); }
    });
    window.addEventListener('blur', send);
    window.addEventListener('pagehide', send);
})();
