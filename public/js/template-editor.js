// Email marketing templates: the Quill editor, placeholder insertion and the preview.
(function () {
    'use strict';

    // ---------- Preview: another contact reloads the frame ----------
    // The test email is filled in for the same contact as the preview.
    var contactSelect = document.querySelector('[data-preview-contact]');
    var previewFrame = document.querySelector('[data-preview-frame]');
    var testContact = document.querySelector('[data-test-contact]');
    if (contactSelect && previewFrame) {
        contactSelect.addEventListener('change', function () {
            var url = contactSelect.getAttribute('data-preview-url');
            previewFrame.src = contactSelect.value ? url + '?contact=' + encodeURIComponent(contactSelect.value) : url;
            if (testContact) {
                testContact.value = contactSelect.value;
            }
        });
        if (testContact) {
            testContact.value = contactSelect.value;
        }
    }

    var form = document.querySelector('[data-template-form]');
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

    var quill = new Quill('#mail-editor', {
        theme: 'snow',
        placeholder: 'Hi {{name}}, …',
        modules: {
            toolbar: [
                [{ font: [false, 'serif', 'monospace'] }, { size: ['small', false, 'large', 'x-large'] }],
                ['bold', 'italic', 'underline', 'strike'],
                [{ color: [] }, { background: [] }],
                [{ list: 'ordered' }, { list: 'bullet' }, { align: [] }],
                ['blockquote', 'link'],
                ['clean']
            ]
        }
    });

    // The saved text (or what was sent back after a validation error).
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
        return quill.getText().trim() === '';
    };

    // ---------- Placeholders: inserted where the cursor was ----------
    var subject = form.querySelector('[data-subject]');
    var target = 'editor';
    var editorRange = null;

    quill.on('selection-change', function (range) {
        if (range) {
            editorRange = range;
            target = 'editor';
        }
    });
    // Typing moves the cursor without a selection-change: read its place when the
    // editor loses focus (opening the placeholder menu), while it is still known.
    quill.root.addEventListener('blur', function () {
        var range = quill.getSelection();
        if (range) {
            editorRange = range;
        }
    });
    subject.addEventListener('focus', function () { target = 'subject'; });

    var insertInSubject = function (tag) {
        var start = subject.selectionStart === null ? subject.value.length : subject.selectionStart;
        var end = subject.selectionEnd === null ? start : subject.selectionEnd;
        subject.value = subject.value.slice(0, start) + tag + subject.value.slice(end);
        subject.focus();
        subject.setSelectionRange(start + tag.length, start + tag.length);
        dirty = true;
    };

    var insertInEditor = function (tag) {
        var range = (quill.hasFocus() && quill.getSelection()) || editorRange || { index: Math.max(0, quill.getLength() - 1), length: 0 };
        if (range.length) {
            quill.deleteText(range.index, range.length, 'user');
        }
        quill.insertText(range.index, tag, 'user');
        quill.setSelection(range.index + tag.length, 0, 'user');
    };

    // Not [data-placeholder]: Quill keeps its empty-editor hint in that attribute on
    // the editor itself, which would turn every click in the editor into an insert.
    Array.prototype.forEach.call(form.querySelectorAll('[data-insert-tag]'), function (button) {
        // Keep the focus (and the cursor) where it is.
        button.addEventListener('mousedown', function (event) { event.preventDefault(); });
        button.addEventListener('click', function () {
            var tag = button.getAttribute('data-insert-tag');
            if (target === 'subject') {
                insertInSubject(tag);
            } else {
                insertInEditor(tag);
            }
        });
    });

    // ---------- Saving ----------
    var dirty = false;
    var submitting = false;
    quill.on('text-change', function () { dirty = true; });
    form.addEventListener('input', function () { dirty = true; });

    form.addEventListener('submit', function () {
        body.value = isEmpty() ? '' : emailHtml();
        submitting = true;
    });

    // Other forms on the page (Delete) leave it on purpose.
    document.addEventListener('submit', function (event) {
        if (!event.defaultPrevented) { submitting = true; }
    });

    var leave = form.querySelector('[data-leave]');
    if (leave) {
        leave.addEventListener('click', function (event) {
            if (dirty && !window.confirm('Leave without saving your changes?')) {
                event.preventDefault();
                return;
            }
            dirty = false;
        });
    }

    window.addEventListener('beforeunload', function (event) {
        if (dirty && !submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
