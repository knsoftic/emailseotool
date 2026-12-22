/*
 * Campaign builder: counts the matching contacts while the filters change,
 * shows the first ones, and keeps the schedule and template parts in step.
 */
(function () {
    'use strict';

    const form = document.getElementById('campaign-form');
    if (!form) {
        return;
    }

    const countEl = document.getElementById('audience-count');
    const detailEl = document.getElementById('audience-detail');
    const rowsEl = document.getElementById('audience-rows');
    const errorEl = document.getElementById('audience-error');
    const loadingEl = document.getElementById('audience-loading');
    const submitBtn = document.getElementById('campaign-submit');
    const submitNote = document.getElementById('submit-note');
    const templateSelect = document.getElementById('c-template');
    const previewLink = document.getElementById('template-preview');
    const testBtn = document.getElementById('template-test');
    const testResult = document.getElementById('template-test-result');
    const subjectEl = document.getElementById('template-subject');
    const scheduleBox = document.getElementById('schedule-box');
    const priceSelect = document.getElementById('f-price');

    let timer = null;
    let request = 0;
    let firstContact = null;
    let emails = null;

    const number = (n) => (n === null || n === undefined || n === '') ? '–' : Number(n).toLocaleString();
    const compact = (n) => (n === null || n === undefined || n === '') ? '–' : new Intl.NumberFormat(undefined, { notation: 'compact' }).format(n);

    /** The filters as query parameters: filters[niches][] → niches[] */
    function query() {
        const params = new URLSearchParams();
        for (const [key, value] of new FormData(form)) {
            if (key.startsWith('filters[')) {
                const name = key.replace(/^filters\[([a-z_]+)\]/, '$1');
                if (value !== '') {
                    params.append(name, value);
                }
            }
        }
        const sendTo = form.querySelector('input[name="send_to"]:checked');
        params.set('send_to', sendTo ? sendTo.value : 'first');
        return params;
    }

    function cell(text, className) {
        const td = document.createElement('td');
        td.textContent = text;
        if (className) {
            td.className = className;
        }
        return td;
    }

    function render(data) {
        countEl.textContent = number(data.count);
        firstContact = data.contacts.length ? data.contacts[0].id : null;
        emails = data.emails;

        let detail = '';
        if (data.count > data.taking) {
            detail = 'The first ' + number(data.taking) + ' are taken (at most ' + number(data.max) + ' per campaign, or the "At most" number). ';
        }
        if (data.emails !== null) {
            detail += number(data.emails) + (data.emails === 1 ? ' email' : ' emails') + ' will be sent.';
        }
        detailEl.textContent = detail;

        rowsEl.replaceChildren();
        if (!data.contacts.length) {
            const tr = document.createElement('tr');
            tr.appendChild(cell('No contact matches these filters.', 'text-body-secondary'));
            tr.firstChild.colSpan = 4;
            rowsEl.appendChild(tr);
        }
        for (const c of data.contacts) {
            const tr = document.createElement('tr');
            const site = document.createElement('td');
            const name = document.createElement('div');
            name.className = 'fw-semibold text-truncate';
            name.style.maxWidth = '140px';
            name.textContent = c.name;
            const mail = document.createElement('div');
            mail.className = 'text-body-secondary text-truncate';
            mail.style.maxWidth = '140px';
            mail.textContent = (c.email || '') + (c.more_emails ? ' +' + c.more_emails : '') + (c.niche ? ' · ' + c.niche : '');
            site.append(name, mail);
            tr.append(site, cell(number(c.da) + ' / ' + number(c.dr), 'text-end text-nowrap'), cell(compact(c.traffic), 'text-end'), cell(c.price || '–', 'text-end'));
            rowsEl.appendChild(tr);
        }
        if (data.count > data.contacts.length && data.contacts.length) {
            const tr = document.createElement('tr');
            tr.appendChild(cell('… and ' + number(data.count - data.contacts.length) + ' more', 'text-body-secondary'));
            tr.firstChild.colSpan = 4;
            rowsEl.appendChild(tr);
        }

        updatePreview();
        updateSubmit();
    }

    function load() {
        const id = ++request;
        loadingEl.classList.remove('d-none');
        errorEl.classList.add('d-none');

        fetch(form.dataset.audienceUrl + '?' + query().toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((response) => {
                if (response.status === 429) {
                    throw new Error('Too many checks in a minute. Wait a moment, the count updates again.');
                }
                if (!response.ok) {
                    throw new Error('The contacts could not be counted (error ' + response.status + '). Reload the page.');
                }
                return response.json();
            })
            .then((data) => {
                if (id === request) {
                    render(data);
                }
            })
            .catch((error) => {
                if (id === request) {
                    errorEl.textContent = error.message;
                    errorEl.classList.remove('d-none');
                }
            })
            .finally(() => {
                if (id === request) {
                    loadingEl.classList.add('d-none');
                }
            });
    }

    function later() {
        clearTimeout(timer);
        timer = setTimeout(load, 450);
    }

    function updatePreview() {
        if (!templateSelect) {
            return;
        }
        const option = templateSelect.selectedOptions[0];
        const id = templateSelect.value;
        subjectEl.textContent = id && option ? 'Subject: ' + option.dataset.subject : '';
        if (id) {
            previewLink.href = form.dataset.previewBase + '/' + encodeURIComponent(id) + '/preview' + (firstContact ? '?contact=' + firstContact : '');
            previewLink.classList.remove('d-none');
        } else {
            previewLink.classList.add('d-none');
        }
        if (testBtn) {
            testBtn.classList.toggle('d-none', !id);
        }
    }

    /** "Send a test to me": the chosen template, from the first ticked mailbox, to the user's login email. */
    function sendTest() {
        const id = templateSelect && templateSelect.value;
        const box = form.querySelector('input[name="email_account_ids[]"]:checked');
        testResult.className = 'small mt-1';
        if (!id) {
            return;
        }
        if (!box) {
            testResult.classList.add('text-danger');
            testResult.textContent = 'Tick a mailbox under "Send from" first.';
            return;
        }

        const body = new URLSearchParams();
        body.set('email_account_id', box.value);
        if (firstContact) {
            body.set('contact', firstContact);
        }
        testBtn.disabled = true;
        testResult.classList.add('text-body-secondary');
        testResult.textContent = 'Sending…';

        fetch(form.dataset.previewBase + '/' + encodeURIComponent(id) + '/test', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
            },
            credentials: 'same-origin',
            body: body,
        })
            .then((response) => response.json().catch(() => ({})).then((data) => {
                if (response.status === 429) {
                    throw new Error('Too many test emails in a minute. Wait a moment and try again.');
                }
                if (!response.ok) {
                    throw new Error(data.message || ('The test email was not sent (error ' + response.status + ').'));
                }
                return data;
            }))
            .then((data) => {
                testResult.className = 'small mt-1 text-success';
                testResult.textContent = data.message;
            })
            .catch((error) => {
                testResult.className = 'small mt-1 text-danger';
                testResult.textContent = error.message;
            })
            .finally(() => {
                testBtn.disabled = false;
            });
    }

    if (testBtn) {
        testBtn.addEventListener('click', sendTest);
    }

    function updateSchedule() {
        const later = form.querySelector('input[name="when"]:checked');
        scheduleBox.classList.toggle('d-none', !(later && later.value === 'later'));
        updateSubmit();
    }

    function updatePrice() {
        const none = priceSelect && priceSelect.value === 'none';
        form.querySelectorAll('[data-price-range]').forEach((el) => el.classList.toggle('d-none', none));
    }

    function updateSubmit() {
        if (!submitBtn || submitBtn.hasAttribute('data-locked')) {
            return;
        }
        const label = submitBtn.querySelector('span');
        const when = form.querySelector('input[name="when"]:checked');
        const isLater = when && when.value === 'later';
        label.textContent = isLater ? 'Schedule campaign' : 'Start campaign';
        submitNote.textContent = emails ? number(emails) + (emails === 1 ? ' email' : ' emails') + (isLater ? ' at the chosen time.' : ', starting within a minute.') : '';
    }

    form.addEventListener('input', (event) => {
        if (event.target.matches('[data-filter]')) {
            if (event.target === priceSelect) {
                updatePrice();
            }
            later();
        }
    });
    form.addEventListener('change', (event) => {
        if (event.target.name === 'when') {
            updateSchedule();
        }
        if (event.target === templateSelect) {
            updatePreview();
        }
        if (event.target.matches('input[type="checkbox"][data-filter], input[type="radio"][data-filter], select[data-filter]')) {
            if (event.target === priceSelect) {
                updatePrice();
            }
            later();
        }
    });
    form.addEventListener('submit', (event) => {
        // One click only: the campaign is made once ("Save filters" posts the form elsewhere).
        if (submitBtn && (!event.submitter || event.submitter === submitBtn)) {
            submitBtn.setAttribute('data-locked', '1');
            submitBtn.disabled = true;
            submitBtn.querySelector('span').textContent = 'Saving…';
        }
    });

    updateSchedule();
    updatePrice();
    updatePreview();
    load();
})();
