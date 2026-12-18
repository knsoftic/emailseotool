// Webmail compose: the Quill rich text editor and the attachment list.
(function () {
    'use strict';

    var form = document.querySelector('[data-compose]');
    if (!form || !window.Quill) {
        return;
    }
    var Quill = window.Quill;

    // Inline styles instead of Quill's CSS classes: other mail programs do not have
    // Quill's stylesheet, so classes would lose the formatting.
    var Align = Quill.import('attributors/style/align');
    var Font = Quill.import('attributors/style/font');
    var Size = Quill.import('attributors/style/size');
    Font.whitelist = ['serif', 'monospace'];
    Size.whitelist = ['small', 'large', 'x-large'];
    Quill.register(Align, true);
    Quill.register(Font, true);
    Quill.register(Size, true);

    var maxImageBytes = 3 * 1024 * 1024;

    var quill = new Quill('#mail-editor', {
        theme: 'snow',
        placeholder: 'Write your email…',
        modules: {
            toolbar: {
                container: [
                    [{ font: [false, 'serif', 'monospace'] }, { size: ['small', false, 'large', 'x-large'] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ color: [] }, { background: [] }],
                    [{ list: 'ordered' }, { list: 'bullet' }, { align: [] }],
                    ['blockquote', 'link', 'image'],
                    ['clean']
                ],
                handlers: {
                    // Pictures go in the email itself (sent as inline images).
                    image: function () {
                        var input = document.createElement('input');
                        input.type = 'file';
                        input.accept = 'image/png,image/jpeg,image/gif,image/webp';
                        input.addEventListener('change', function () {
                            var file = input.files && input.files[0];
                            if (!file) {
                                return;
                            }
                            if (file.size > maxImageBytes) {
                                window.alert('This picture is larger than 3 MB. Attach it as a file instead.');
                                return;
                            }
                            var reader = new FileReader();
                            reader.onload = function () {
                                var range = quill.getSelection(true);
                                quill.insertEmbed(range.index, 'image', reader.result, 'user');
                                quill.setSelection(range.index + 1, 0);
                            };
                            reader.readAsDataURL(file);
                        });
                        input.click();
                    }
                }
            }
        }
    });

    // Text from a draft (or after a failed send).
    var body = form.querySelector('[data-body]');
    if (body.value.trim() !== '') {
        quill.setContents(quill.clipboard.convert({ html: body.value }), 'silent');
    }

    // Quill 2 writes every space as &nbsp;, so lines would not wrap in other mail
    // programs: keep &nbsp; only where it keeps several spaces in a row. Empty lines
    // get a <br> so they stay visible.
    var emailHtml = function () {
        return quill.getSemanticHTML()
            .replace(/(&nbsp;)+/g, function (run) {
                var n = run.length / 6;
                return n === 1 ? ' ' : ' ' + new Array(n).join('&nbsp;');
            })
            .replace(/<p><\/p>/g, '<p><br></p>');
    };

    var isEmpty = function () {
        return quill.getText().trim() === '' && !quill.root.querySelector('img');
    };

    // ---------- Attachments ----------
    var input = form.querySelector('[data-file-input]');
    var fileList = form.querySelector('[data-file-list]');
    var summary = form.querySelector('[data-file-summary]');
    var maxBytes = (parseInt(form.getAttribute('data-max-mb'), 10) || 18) * 1024 * 1024;
    var maxFiles = parseInt(form.getAttribute('data-max-files'), 10) || 10;
    var originalSummary = summary ? summary.textContent : '';
    var chosen = new DataTransfer();

    var formatBytes = function (bytes) {
        if (bytes >= 1048576) { return (bytes / 1048576).toFixed(1).replace(/\.0$/, '') + ' MB'; }
        if (bytes >= 1024) { return Math.round(bytes / 1024) + ' KB'; }
        return bytes + ' B';
    };

    var keptBoxes = function () {
        return Array.prototype.slice.call(form.querySelectorAll('input[name="keep[]"]:checked'));
    };

    var totals = function () {
        var bytes = 0;
        Array.prototype.forEach.call(chosen.files, function (f) { bytes += f.size; });
        keptBoxes().forEach(function (box) { bytes += parseInt(box.getAttribute('data-size'), 10) || 0; });
        return { bytes: bytes, count: chosen.files.length + keptBoxes().length };
    };

    var render = function () {
        input.files = chosen.files;
        fileList.textContent = '';
        Array.prototype.forEach.call(chosen.files, function (file, i) {
            var item = document.createElement('div');
            item.className = 'mail-attachment';
            var icon = document.createElement('i');
            icon.className = 'bi bi-file-earmark';
            var text = document.createElement('span');
            text.className = 'min-w-0 flex-grow-1';
            var name = document.createElement('span');
            name.className = 'd-block text-truncate small fw-semibold';
            name.textContent = file.name;
            var size = document.createElement('span');
            size.className = 'd-block small text-body-secondary';
            size.textContent = formatBytes(file.size);
            text.append(name, size);
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-link text-body-secondary px-1';
            remove.setAttribute('aria-label', 'Remove ' + file.name);
            remove.innerHTML = '<i class="bi bi-x-lg"></i>';
            remove.addEventListener('click', function () {
                var next = new DataTransfer();
                Array.prototype.forEach.call(chosen.files, function (f, j) { if (j !== i) { next.items.add(f); } });
                chosen = next;
                render();
            });
            item.append(icon, text, remove);
            fileList.appendChild(item);
        });

        var t = totals();
        if (!summary) {
            return;
        }
        if (t.count === 0) {
            summary.textContent = originalSummary;
            summary.classList.remove('text-danger');
        } else {
            summary.textContent = t.count + (t.count === 1 ? ' file, ' : ' files, ') + formatBytes(t.bytes) + ' of ' + formatBytes(maxBytes);
            summary.classList.toggle('text-danger', t.bytes > maxBytes || t.count > maxFiles);
        }
    };

    if (input) {
        input.addEventListener('change', function () {
            Array.prototype.forEach.call(input.files, function (f) { chosen.items.add(f); });
            render();
        });
        form.addEventListener('change', function (event) {
            if (event.target.name === 'keep[]') { render(); }
        });
    }

    // ---------- Sending ----------
    var dirty = false;
    var submitting = false;
    quill.on('text-change', function () { dirty = true; });
    form.addEventListener('input', function () { dirty = true; });

    form.addEventListener('submit', function (event) {
        var button = event.submitter;
        var sending = button && button.value === 'send';
        var t = totals();

        if (t.bytes > maxBytes || t.count > maxFiles) {
            event.preventDefault();
            window.alert('Too many or too large attachments: at most ' + maxFiles + ' files and ' + formatBytes(maxBytes) + ' together.');
            return;
        }
        if (sending && isEmpty() && form.querySelector('[name="subject"]').value.trim() === '' &&
            !window.confirm('Send this email without a subject and text?')) {
            event.preventDefault();
            return;
        }

        body.value = isEmpty() ? '' : emailHtml();
        submitting = true;

        // One click only: show that it is working.
        if (button && button.getAttribute('data-busy')) {
            setTimeout(function () {
                Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (b) { b.disabled = true; });
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + button.getAttribute('data-busy');
            }, 0);
        }
    });

    // Other forms on the page (Delete draft) leave it on purpose.
    document.addEventListener('submit', function (event) {
        if (!event.defaultPrevented) { submitting = true; }
    });

    window.addEventListener('beforeunload', function (event) {
        if (dirty && !submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    var discard = form.querySelector('[data-discard]');
    if (discard) {
        discard.addEventListener('click', function (event) {
            if (dirty && !window.confirm('Discard this email?')) {
                event.preventDefault();
                return;
            }
            dirty = false;
        });
    }
})();
