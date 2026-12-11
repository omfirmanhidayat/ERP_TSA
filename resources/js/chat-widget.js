/* Live chat sebagai jendela pop-up: daftar chat dan percakapan tanpa meninggalkan halaman. Jendela bisa digeser lewat
   kepalanya, diubah ukurannya dari pojok kanan bawah, diperkecil menjadi bilah judul, dan diperbesar hampir selayar. */
const root = document.querySelector('[data-chat-widget]');
const base = root.dataset.base;
const fullUrl = root.dataset.chatUrl;
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const svg = {
    chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 20.5l1.3-4.2A8.5 8.5 0 1 1 8 19.3z"/><path d="M8.2 12h.01M12 12h.01M15.8 12h.01" stroke-width="2.6"/></svg>',
    back: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12H5M11 5l-7 7 7 7"/></svg>',
    min: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 12h12"/></svg>',
    max: '<svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><rect x="4.5" y="4.5" width="15" height="15" rx="2"/></svg>',
    restore: '<svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><rect x="4" y="8" width="12" height="12" rx="2"/><path d="M8 8V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2"/></svg>',
    close: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    full: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-8 8M10 5H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-5"/></svg>',
    send: '<svg viewBox="0 0 24 24" class="size-6" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10.2 15 12 3.4 13.8z"/></svg>',
    users: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></svg>',
    megaphone: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v4a1 1 0 0 0 1 1h2l6 4V5L7 9H5a1 1 0 0 0-1 1zM17 9a4 4 0 0 1 0 6"/></svg>',
};
const tick = (status) => {
    const one = '<path d="M11.07.65 10.4.1a.37.37 0 0 0-.5.06L4.65 6.73 2.17 4.38a.36.36 0 0 0-.5.01l-.6.63a.35.35 0 0 0 .01.5l3.38 3.2c.15.14.39.13.52-.03l6.1-7.55a.37.37 0 0 0-.01-.5z"/>';
    const two = '<path d="M15.07.65 14.4.1a.37.37 0 0 0-.5.06L8.65 6.73l-.98-.93-.86 1.07 1.48 1.4c.15.14.39.13.52-.03l6.27-7.09a.37.37 0 0 0-.01-.5z"/>';
    if (status === 'pending') return '<svg class="chat-tick" viewBox="0 0 16 15" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="8" cy="7.5" r="5.5"/><path d="M8 4.5v3l2 1.2"/></svg>';
    if (status === 'sent') return `<svg class="chat-tick" viewBox="0 0 16 11" fill="currentColor">${one}</svg>`;
    return `<svg class="chat-tick${status === 'read' ? ' is-read' : ''}" viewBox="0 0 16 11" fill="currentColor">${one}${two}</svg>`;
};
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const avatarOf = (chat) => {
    if (chat.type === 'broadcast') return `<span class="chat-avatar" style="background:#00a884">${svg.megaphone}</span>`;
    if (chat.type === 'group') return `<span class="chat-avatar" style="background:${esc(chat.color)}">${svg.users}</span>`;
    return `<span class="chat-avatar" style="background:${esc(chat.color)}">${esc(chat.initials)}</span>`;
};

async function api(path, { method = 'GET', body } = {}) {
    const response = await fetch(base + path, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : data.message || `Gagal (${response.status})`);
    return data;
}

root.className = 'cw';
root.innerHTML = `
    <section class="cw-panel" role="dialog" aria-label="Chat" hidden>
        <header class="cw-head" data-head></header>
        <div class="cw-body flex min-h-0 flex-1 flex-col" data-body></div>
    </section>
    <button type="button" class="cw-launcher" data-launch aria-label="Buka chat" aria-expanded="false">${svg.chat}<span class="cw-badge" data-count hidden></span></button>
    <button type="button" class="cw-hide" data-hide aria-label="Sembunyikan tombol chat" title="Sembunyikan">✕</button>
    <button type="button" class="cw-tab" data-unhide aria-label="Tampilkan tombol chat">${svg.chat}<span>Chat</span><span class="cw-badge static! border-0!" data-count hidden></span></button>`;

const panel = root.querySelector('.cw-panel');
const head = root.querySelector('[data-head]');
const body = root.querySelector('[data-body]');
const launcher = root.querySelector('[data-launch]');
const state = { view: null, chats: [], room: null, timer: null };

/* ---------- Jendela: posisi, ukuran, perkecil, perbesar ---------- */
const SMALL = () => window.matchMedia('(width < 40rem)').matches;
const win = { mode: 'normal', x: null, y: null, w: 380, h: 600, ...JSON.parse(localStorage.getItem('cw-window') || '{}') };
const saveWindow = () => localStorage.setItem('cw-window', JSON.stringify(win));
const clampWindow = () => {
    const width = Math.min(win.w, window.innerWidth - 16);
    const height = Math.min(win.h, window.innerHeight - 64);
    if (win.x === null || win.y === null) {
        win.x = window.innerWidth - width - 20;
        win.y = window.innerHeight - height - 20;
    }
    win.x = Math.min(Math.max(8, win.x), window.innerWidth - Math.min(width, 160));
    win.y = Math.min(Math.max(56, win.y), window.innerHeight - 60);
    return { width, height };
};
function applyWindow() {
    root.dataset.window = win.mode;
    if (SMALL() || win.mode === 'max') {
        panel.style.cssText = '';
        return;
    }
    const { width, height } = clampWindow();
    panel.style.left = `${win.x}px`;
    panel.style.top = `${win.y}px`;
    panel.style.width = `${width}px`;
    panel.style.height = win.mode === 'min' ? '' : `${height}px`;
}
function setMode(mode) {
    win.mode = mode;
    applyWindow();
    saveWindow();
    if (mode !== 'min') body.querySelector('[data-messages]')?.scrollTo({ top: 1e9 });
}
function windowButtons() {
    const max = win.mode === 'max';
    return `<button type="button" data-min aria-label="${win.mode === 'min' ? 'Pulihkan' : 'Perkecil'} jendela chat" title="${win.mode === 'min' ? 'Pulihkan' : 'Perkecil'}">${svg.min}</button>
        <button type="button" data-max aria-label="${max ? 'Kembalikan ukuran' : 'Perbesar'} jendela chat" title="${max ? 'Kembalikan ukuran' : 'Perbesar'}" class="cw-max">${max ? svg.restore : svg.max}</button>
        <button type="button" data-close aria-label="Tutup chat" title="Tutup">${svg.close}</button>`;
}
function bindWindowButtons() {
    head.querySelector('[data-min]')?.addEventListener('click', () => {
        setMode(win.mode === 'min' ? 'normal' : 'min');
        redrawButtons();
    });
    head.querySelector('[data-max]')?.addEventListener('click', () => {
        setMode(win.mode === 'max' ? 'normal' : 'max');
        redrawButtons();
    });
    head.querySelector('[data-close]')?.addEventListener('click', close);
}
function redrawButtons() {
    head.querySelectorAll('[data-min], [data-max], [data-close]').forEach((button) => button.remove());
    head.insertAdjacentHTML('beforeend', windowButtons());
    bindWindowButtons();
}

/* Geser lewat kepala jendela; klik dua kali memperbesar atau mengembalikan, klik kepala yang diperkecil memulihkan */
let dragging = null;
head.addEventListener('pointerdown', (event) => {
    if (event.button !== 0 || event.target.closest('button, a') || SMALL() || win.mode === 'max') return;
    const rect = panel.getBoundingClientRect();
    dragging = { dx: event.clientX - rect.left, dy: event.clientY - rect.top, moved: false };
    head.setPointerCapture(event.pointerId);
});
head.addEventListener('pointermove', (event) => {
    if (!dragging) return;
    const x = event.clientX - dragging.dx;
    const y = event.clientY - dragging.dy;
    if (!dragging.moved && Math.abs(x - win.x) + Math.abs(y - win.y) < 4) return;
    dragging.moved = true;
    root.classList.add('is-dragging');
    win.x = x;
    win.y = y;
    applyWindow();
});
head.addEventListener('pointerup', (event) => {
    if (!dragging) return;
    const { moved } = dragging;
    dragging = null;
    root.classList.remove('is-dragging');
    saveWindow();
    if (!moved && win.mode === 'min' && !event.target.closest('button, a')) {
        setMode('normal');
        redrawButtons();
    }
});
head.addEventListener('dblclick', (event) => {
    if (event.target.closest('button, a') || SMALL()) return;
    setMode(win.mode === 'max' ? 'normal' : 'max');
    redrawButtons();
});
/* Ukuran baru dari pegangan pojok kanan bawah disimpan */
new ResizeObserver(() => {
    if (panel.hidden || SMALL() || win.mode !== 'normal' || dragging) return;
    const rect = panel.getBoundingClientRect();
    if (Math.round(rect.width) === win.w && Math.round(rect.height) === win.h) return;
    win.w = Math.round(rect.width);
    win.h = Math.round(rect.height);
    saveWindow();
}).observe(panel);
window.addEventListener('resize', applyWindow);

function setState(next) {
    root.dataset.state = next;
    document.documentElement.dataset.chatWidget = next;
    panel.hidden = next !== 'open';
    if (next === 'open') applyWindow();
    launcher.setAttribute('aria-expanded', String(next === 'open'));
    localStorage.setItem('cw-hidden', next === 'hidden' ? '1' : '0');
}

/* Badge diisi dari poller global di app.js */
window.addEventListener('chat:unread', (event) => {
    root.querySelectorAll('[data-count]').forEach((badge) => {
        badge.hidden = !event.detail;
        badge.textContent = event.detail > 99 ? '99+' : String(event.detail);
    });
    if (state.view === 'list') loadList();
});

function stopTimer() {
    clearInterval(state.timer);
    state.timer = null;
}

function close() {
    stopTimer();
    state.view = null;
    state.room = null;
    sessionStorage.removeItem('cw-open');
    setState('closed');
    launcher.focus();
}

/* ---------- Daftar chat ---------- */
async function showList() {
    stopTimer();
    state.view = 'list';
    state.room = null;
    sessionStorage.setItem('cw-open', 'list');
    setState('open');
    head.innerHTML = `<div class="min-w-0 flex-1"><p class="cw-title">Chat</p><p class="cw-about">Pesan dengan rekan kerja</p></div>
        <a href="${fullUrl}" aria-label="Buka halaman chat penuh" title="Buka halaman chat">${svg.full}</a>
        ${windowButtons()}`;
    bindWindowButtons();
    body.innerHTML = '<ul class="cw-list" data-list><li class="cw-empty">Memuat…</li></ul>';
    await loadList();
    body.querySelector('[data-list] button')?.focus();
}

async function loadList() {
    try {
        state.chats = (await api('/conversations')).data;
    } catch {
        return;
    }
    const box = body.querySelector('[data-list]');
    if (!box || state.view !== 'list') return;
    if (!state.chats.length) {
        box.innerHTML = `<li class="cw-empty">Belum ada chat.<br><a class="font-semibold text-[var(--wa-green-dark)]" href="${fullUrl}">Mulai chat baru</a></li>`;
        return;
    }
    box.innerHTML = state.chats.map((chat) => `
        <li><button type="button" class="chat-row${chat.unread ? ' is-unread' : ''}" data-open="${chat.id}">
            ${avatarOf(chat)}
            <span class="chat-row-text">
                <span class="chat-row-top"><span class="chat-row-name">${esc(chat.title)}</span><span class="chat-row-time">${esc(chat.last?.when || '')}</span></span>
                <span class="chat-row-bottom"><span class="chat-row-preview">${chat.last?.status ? tick(chat.last.status) : ''}<span>${chat.last ? (chat.last.sender ? esc(chat.last.sender) + ': ' : '') + esc(chat.last.body) : 'Belum ada pesan'}</span></span>${chat.unread ? `<span class="chat-count">${chat.unread > 99 ? '99+' : chat.unread}</span>` : ''}</span>
            </span>
        </button></li>`).join('');
    box.querySelectorAll('[data-open]').forEach((row) => row.addEventListener('click', () => openChat(Number(row.dataset.open))));
}

/* ---------- Percakapan ---------- */
async function openChat(id) {
    stopTimer();
    state.view = 'room';
    sessionStorage.setItem('cw-open', String(id));
    setState('open');
    head.innerHTML = `<button type="button" data-back aria-label="Kembali ke daftar chat">${svg.back}</button><div class="min-w-0 flex-1"><p class="cw-title">Memuat…</p></div>${windowButtons()}`;
    head.querySelector('[data-back]').addEventListener('click', showList);
    bindWindowButtons();
    body.innerHTML = '<div class="chat-messages" data-messages></div>';
    try {
        state.room = (await api(`/conversations/${id}`)).data;
    } catch (error) {
        body.innerHTML = `<p class="cw-empty">${esc(error.message)}</p>`;
        return;
    }
    drawRoom();
    read();
    state.timer = setInterval(refresh, 3000);
}

function drawRoom() {
    const chat = state.room;
    const closed = chat.type === 'direct' && (chat.about === 'Sudah tidak aktif' || chat.about === 'Akun terhapus');
    head.innerHTML = `<button type="button" data-back aria-label="Kembali ke daftar chat">${svg.back}</button>${avatarOf(chat)}
        <div class="min-w-0 flex-1"><p class="cw-title">${esc(chat.title)}</p><p class="cw-about">${esc(chat.about || '')}</p></div>
        <a href="${fullUrl}?c=${chat.id}" aria-label="Buka di halaman chat penuh" title="Buka di halaman chat">${svg.full}</a>
        ${windowButtons()}`;
    head.querySelector('[data-back]').addEventListener('click', showList);
    bindWindowButtons();
    body.innerHTML = `<div class="chat-messages" data-messages></div>
        ${closed ? '<p class="chat-closed">Akun ini sudah tidak aktif.</p>' : `<form class="chat-composer" data-composer>
            <textarea rows="1" data-input placeholder="Ketik pesan" aria-label="Pesan" maxlength="4000"></textarea>
            <button class="chat-send" aria-label="Kirim">${svg.send}</button></form>`}`;
    drawMessages(true);
    const input = body.querySelector('[data-input]');
    input?.focus();
    input?.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 110)}px`;
    });
    input?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            send();
        }
    });
    body.querySelector('[data-composer]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        send();
    });
}

function drawMessages(toBottom = false) {
    const box = body.querySelector('[data-messages]');
    if (!box || !state.room) return;
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 100;
    const group = state.room.type === 'group';
    let day = null;
    let previous = null;
    const html = state.room.has_more ? [`<div class="chat-day"><span><a href="${fullUrl}?c=${state.room.id}">Pesan lama ada di halaman chat</a></span></div>`] : [];
    for (const message of state.room.messages) {
        if (message.day !== day) {
            day = message.day;
            previous = null;
            html.push(`<div class="chat-day"><span>${esc(message.day_label)}</span></div>`);
        }
        if (message.kind === 'system') {
            previous = null;
            html.push(`<div class="chat-system"><span>${esc(message.body)}</span></div>`);
            continue;
        }
        const sender = message.mine ? 'me' : message.sender?.id ?? 'gone';
        const first = previous !== sender;
        previous = sender;
        html.push(`<div class="chat-msg${message.mine ? ' is-mine' : ''}${first ? ' is-first' : ''}"><div class="chat-bubble">
            ${group && !message.mine && first ? `<span class="chat-sender" style="color:${esc(message.sender?.color || '#667781')}">${esc(message.sender?.name || 'Akun terhapus')}</span>` : ''}
            <span class="chat-body">${esc(message.body)}</span><span class="chat-meta">${esc(message.time)}${message.mine ? tick(message.status) : ''}</span>
        </div></div>`);
    }
    if (!state.room.messages.length) html.push('<p class="cw-empty">Belum ada pesan. Tulis pesan pertama.</p>');
    box.innerHTML = html.join('');
    if (toBottom || nearBottom) box.scrollTop = box.scrollHeight;
}

async function send() {
    const input = body.querySelector('[data-input]');
    const text = input.value.trim();
    if (!text || !state.room) return;
    const chat = state.room;
    const now = new Date();
    const temp = { id: `t${Date.now()}`, kind: 'text', body: text, mine: true, status: 'pending', time: `${String(now.getHours()).padStart(2, '0')}.${String(now.getMinutes()).padStart(2, '0')}`, day: chat.messages.at(-1)?.day ?? '', day_label: 'Hari ini' };
    chat.messages.push(temp);
    input.value = '';
    input.style.height = 'auto';
    drawMessages(true);
    try {
        const { data } = await api(`/conversations/${chat.id}/messages`, { method: 'POST', body: { body: text } });
        Object.assign(temp, data);
    } catch (error) {
        chat.messages.splice(chat.messages.indexOf(temp), 1);
        input.value = text;
        window.erpNotice?.(error.message);
    }
    drawMessages(true);
}

async function refresh() {
    const chat = state.room;
    if (!chat || document.hidden) return;
    try {
        const { data } = await api(`/conversations/${chat.id}`);
        if (state.room !== chat) return;
        const pending = chat.messages.filter((message) => message.status === 'pending');
        const incoming = data.messages.length && data.messages.at(-1).id !== chat.messages.filter((m) => typeof m.id === 'number').at(-1)?.id && !data.messages.at(-1).mine;
        chat.messages = [...data.messages, ...pending];
        chat.about = data.about;
        drawMessages();
        if (incoming) read();
    } catch (error) {
        if (/404|tidak ditemukan|not found/i.test(error.message)) showList();
    }
}

function read() {
    if (state.room) api(`/conversations/${state.room.id}/read`, { method: 'POST' }).catch(() => {});
}

/* ---------- Tombol ---------- */
launcher.addEventListener('click', showList);
/* Ikon chat di header membuka jendela pop-up, bukan pindah halaman. Ctrl/Cmd-klik tetap membuka halaman chat. */
document.querySelector('[data-chat-link]')?.addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
    event.preventDefault();
    if (root.dataset.state !== 'open') {
        if (win.mode === 'min') win.mode = 'normal';
        showList();
    } else if (win.mode === 'min') {
        setMode('normal');
        redrawButtons();
    } else {
        close();
    }
});
root.querySelector('[data-hide]').addEventListener('click', (event) => {
    event.stopPropagation();
    setState('hidden');
    root.querySelector('[data-unhide]').focus();
});
root.querySelector('[data-unhide]').addEventListener('click', () => {
    setState('closed');
    launcher.focus();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && root.dataset.state === 'open' && root.contains(document.activeElement)) close();
});

if (window.chatUnread) window.dispatchEvent(new CustomEvent('chat:unread', { detail: window.chatUnread }));

/* Dipakai gelembung pesan masuk dan poller global */
window.chatWidget = { open: openChat, openId: () => (state.view === 'room' ? state.room?.id ?? null : null) };

/* Keadaan dipertahankan saat pindah halaman */
const remembered = sessionStorage.getItem('cw-open');
if (localStorage.getItem('cw-hidden') === '1') {
    setState('hidden');
} else if (remembered === 'list') {
    showList();
} else if (remembered) {
    openChat(Number(remembered));
} else {
    setState('closed');
}
