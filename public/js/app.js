// Light / dark theme switch (saved in this browser).
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-theme-toggle]');
    if (!button) {
        return;
    }
    var next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-bs-theme', next);
    localStorage.setItem('theme', next);

    // User panel: also save the choice to the account (works on every device).
    var url = document.body.getAttribute('data-theme-url');
    if (url) {
        fetch(url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ theme: next })
        });
    }
});

// On/off switches that send their form when moved (admin user page):
// ask the form's data-confirm question first and put the switch back when cancelled.
document.addEventListener('change', function (event) {
    var input = event.target;
    var form = input && input.type === 'checkbox' && input.closest ? input.closest('form[data-switch-form]') : null;
    if (!form) {
        return;
    }
    var question = form.getAttribute('data-confirm');
    if (question && !window.confirm(question)) {
        input.checked = !input.checked;
        return;
    }
    input.disabled = true;
    HTMLFormElement.prototype.submit.call(form); // already asked: skip the submit handler below
});

// Ask before submitting forms that have data-confirm="Question?" (e.g. delete).
document.addEventListener('submit', function (event) {
    var question = event.target.getAttribute('data-confirm');
    if (question && !window.confirm(question)) {
        event.preventDefault();
    }
});

// Copy buttons: <button data-copy="text">.
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-copy]');
    if (!button || !navigator.clipboard) {
        return;
    }
    navigator.clipboard.writeText(button.getAttribute('data-copy')).then(function () {
        var icon = button.querySelector('i');
        if (icon) {
            icon.className = 'bi bi-check2';
            setTimeout(function () { icon.className = 'bi bi-clipboard'; }, 1500);
        }
    });
});

// Mailbox form: show how much storage the chosen user has left.
(function () {
    var select = document.querySelector('[data-quota-user]');
    var hint = document.querySelector('[data-quota-hint]');
    if (!select || !hint) {
        return;
    }
    var original = hint.textContent;
    function update() {
        var option = select.options[select.selectedIndex];
        if (!option || !option.value) {
            hint.textContent = original;
            return;
        }
        hint.textContent = option.textContent.split(' (')[0] + ' can still give ' + option.getAttribute('data-free') +
            ' MB to mailboxes (storage limit ' + option.getAttribute('data-limit') + ' MB).';
    }
    select.addEventListener('change', update);
    update();
})();

// Chart tooltips: hover or keyboard focus on [data-tip-title] marks.
// Built with textContent only (labels can contain user data).
(function () {
    var tip = null;

    function show(target, x, y) {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'viz-tooltip viz';
            tip.setAttribute('role', 'tooltip');
            document.body.appendChild(tip);
        }
        tip.replaceChildren();

        var title = document.createElement('div');
        title.className = 'tip-title';
        title.textContent = target.getAttribute('data-tip-title');
        tip.appendChild(title);

        var rows = target.getAttribute('data-tip-rows');
        if (rows) {
            JSON.parse(rows).forEach(function (row) {
                var line = document.createElement('div');
                line.className = 'tip-row';
                var key = document.createElement('span');
                key.className = 'tip-key fill-' + row[2];
                var value = document.createElement('strong');
                value.textContent = row[1];
                var name = document.createElement('span');
                name.className = 'text-body-secondary';
                name.textContent = row[0];
                line.append(key, value, name);
                tip.appendChild(line);
            });
        } else {
            var text = document.createElement('strong');
            text.textContent = target.getAttribute('data-tip');
            tip.appendChild(text);
        }

        var box = tip.getBoundingClientRect();
        var left = Math.min(x + 14, window.innerWidth - box.width - 8);
        var top = y - box.height - 12 < 8 ? y + 16 : y - box.height - 12;
        tip.style.left = Math.max(8, left) + 'px';
        tip.style.top = top + 'px';
        tip.hidden = false;
    }

    function hide() {
        if (tip) {
            tip.hidden = true;
        }
    }

    document.addEventListener('pointermove', function (event) {
        var target = event.target.closest('[data-tip-title]');
        if (target) {
            show(target, event.clientX, event.clientY);
        } else {
            hide();
        }
    });

    document.addEventListener('focusin', function (event) {
        var target = event.target.closest('[data-tip-title]');
        if (target) {
            var r = target.getBoundingClientRect();
            show(target, r.left + r.width / 2, r.top);
        }
    });

    document.addEventListener('focusout', hide);
    window.addEventListener('scroll', hide, { passive: true });
})();

// "/" jumps to the search box at the top (not while typing somewhere).
document.addEventListener('keydown', function (event) {
    if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }
    var target = event.target;
    if (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)) {
        return;
    }
    var box = document.querySelector('[data-search-box]');
    if (box && box.offsetParent !== null) {
        event.preventDefault();
        box.focus();
        box.select();
    }
});

// Help tips (<x-help>): hover or keyboard focus shows them; on touch screens a tap does.
(function () {
    if (!window.bootstrap || !window.bootstrap.Tooltip) {
        return;
    }
    var touch = window.matchMedia && window.matchMedia('(hover: none)').matches;
    document.querySelectorAll('.help-tip[data-bs-toggle="tooltip"]').forEach(function (el) {
        window.bootstrap.Tooltip.getOrCreateInstance(el, { trigger: touch ? 'click' : 'hover focus', container: 'body' });
    });
    if (touch) {
        // A tap elsewhere closes an open tip.
        document.addEventListener('click', function (event) {
            document.querySelectorAll('.help-tip[aria-describedby]').forEach(function (el) {
                if (!el.contains(event.target)) {
                    window.bootstrap.Tooltip.getOrCreateInstance(el).hide();
                }
            });
        });
    }
})();

// "Tick all" buttons: data-tick-all="<id of the box with the checkboxes>"; a second click unticks them.
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-tick-all]');
    if (!button) {
        return;
    }
    var box = document.getElementById(button.getAttribute('data-tick-all'));
    if (!box) {
        return;
    }
    var boxes = box.querySelectorAll('input[type="checkbox"]:not(:disabled)');
    var tick = Array.prototype.some.call(boxes, function (input) { return !input.checked; });
    boxes.forEach(function (input) { input.checked = tick; });
    button.textContent = tick ? 'Untick all' : 'Tick all';
});

// data-picks="<id>": ticking this box also picks that radio (e.g. "Only these domains").
document.addEventListener('change', function (event) {
    var input = event.target;
    if (!input.matches || !input.matches('[data-picks]') || !input.checked) {
        return;
    }
    var radio = document.getElementById(input.getAttribute('data-picks'));
    if (radio) {
        radio.checked = true;
    }
});
