const selector = 'input[type="search"][name], input[name="q"], input[name="search"]';
const searchFields = (main) => [...main.querySelectorAll(selector)].filter((field) => field.form?.method === 'get');
let timer;
let pending;

function schedule(field) {
    const form = field.form;
    if (!field.closest('#isi') || form?.method !== 'get' || form.target || field.readOnly) return;
    clearTimeout(timer);
    pending?.abort();
    timer = setTimeout(() => refresh(field), 280);
}

async function refresh(field) {
    const form = field.form;
    const main = document.querySelector('#isi');
    if (!field.isConnected || !form.checkValidity()) return;

    const url = new URL(form.action);
    if (url.origin !== location.origin) return;
    url.search = '';
    for (const [name, value] of new FormData(form)) {
        if (name !== 'page' && typeof value === 'string' && value.trim() !== '') url.searchParams.append(name, value);
    }
    if (url.href === location.href) return;

    const controller = new AbortController();
    pending = controller;
    main.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { signal: controller.signal, headers: { 'Accept': 'text/html' }, cache: 'no-store' });
        if (controller.signal.aborted) return;
        if (!response.ok || response.redirected) {
            location.assign(response.redirected ? response.url : url);
            return;
        }
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const results = html.querySelector('#isi');
        if (controller.signal.aborted) return;
        const replacement = results && searchFields(results)[searchFields(main).indexOf(field)];
        if (!replacement || replacement.name !== field.name) {
            location.assign(url);
            return;
        }
        if (document.querySelector('dialog[open]')) return;

        // Reuse dialogs with custom inputs and listeners. Their action never depends on the search term.
        for (const dialog of main.querySelectorAll('dialog[id][data-preserve-search]')) {
            const target = results.querySelector('#' + CSS.escape(dialog.id));
            if (target) target.replaceWith(dialog);
        }

        const active = document.activeElement === field;
        const start = field.selectionStart;
        const end = field.selectionEnd;
        replacement.value = field.value;
        main.replaceChildren(...results.childNodes);
        history.replaceState(history.state, '', url);
        if (active) {
            replacement.focus({ preventScroll: true });
            if (start !== null && end !== null) replacement.setSelectionRange(start, end);
        }
        document.dispatchEvent(new CustomEvent('erp:search-rendered', { detail: main }));
    } catch (error) {
        if (!controller.signal.aborted) location.assign(url);
    } finally {
        if (pending === controller) {
            pending = null;
            main.removeAttribute('aria-busy');
        }
    }
}

document.addEventListener('input', (event) => {
    if (!event.isComposing && event.target.matches(selector)) schedule(event.target);
});
document.addEventListener('compositionend', (event) => {
    if (event.target.matches(selector)) schedule(event.target);
});
document.addEventListener('submit', () => {
    clearTimeout(timer);
    pending?.abort();
});

