/* Halaman chat ala WhatsApp Web. Pesan baru diambil dengan polling; badge dan gelembung di halaman lain diatur app.js. */
const app = document.querySelector('[data-chat-app]');
const base = app.dataset.base;
const me = JSON.parse(app.dataset.me);
const canBroadcast = app.dataset.canBroadcast === '1';
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const $ = (selector, root = app) => root.querySelector(selector);

const icon = {
    back: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12H5M11 5l-7 7 7 7"/></svg>',
    close: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    send: '<svg viewBox="0 0 24 24" class="size-6" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10.2 15 12 3.4 13.8z"/></svg>',
    next: '<svg viewBox="0 0 24 24" class="size-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>',
    check: '<svg viewBox="0 0 24 24" class="size-7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
    info: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
    edit: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>',
    users: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></svg>',
    megaphone: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v4a1 1 0 0 0 1 1h2l6 4V5L7 9H5a1 1 0 0 0-1 1zM17 9a4 4 0 0 1 0 6"/></svg>',
    small: '<svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v4a1 1 0 0 0 1 1h2l6 4V5L7 9H5a1 1 0 0 0-1 1z"/></svg>',
    exit: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h5a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-5M10 16l-4-4 4-4M6 12h10"/></svg>',
    plus: '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>',
    dots: '<svg viewBox="0 0 24 24" class="size-6" fill="currentColor"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>',
    clear: '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M9 7V4h6v3"/></svg>',
};

const ticks = (status) => {
    if (status === 'pending') {
        return '<svg class="chat-tick" viewBox="0 0 16 15" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="8" cy="7.5" r="5.5"/><path d="M8 4.5v3l2 1.2"/></svg>';
    }
    if (status === 'sent') {
        return '<svg class="chat-tick" viewBox="0 0 16 11" fill="currentColor"><path d="M11.07.65 10.4.1a.37.37 0 0 0-.5.06L4.65 6.73 2.17 4.38a.36.36 0 0 0-.5.01l-.6.63a.35.35 0 0 0 .01.5l3.38 3.2c.15.14.39.13.52-.03l6.1-7.55a.37.37 0 0 0-.01-.5z"/></svg>';
    }
    return `<svg class="chat-tick${status === 'read' ? ' is-read' : ''}" viewBox="0 0 16 11" fill="currentColor"><path d="M11.07.65 10.4.1a.37.37 0 0 0-.5.06L4.65 6.73 2.17 4.38a.36.36 0 0 0-.5.01l-.6.63a.35.35 0 0 0 .01.5l3.38 3.2c.15.14.39.13.52-.03l6.1-7.55a.37.37 0 0 0-.01-.5z"/><path d="M15.07.65 14.4.1a.37.37 0 0 0-.5.06L8.65 6.73l-.98-.93-.86 1.07 1.48 1.4c.15.14.39.13.52-.03l6.27-7.09a.37.37 0 0 0-.01-.5z"/></svg>`;
};

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const avatar = (person, size = '') => `<span class="chat-avatar ${size}" style="background:${esc(person.color)}">${esc(person.initials)}</span>`;

async function api(path, { method = 'GET', body } = {}) {
    const response = await fetch(base + path, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(data.errors ? Object.values(data.errors)[0][0] : data.message || `Gagal (${response.status})`);
    }
    return data;
}

/* Dialog konfirmasi yang sama dengan halaman lain */
function ask(question, button) {
    if (window.erpConfirm) {
        return window.erpConfirm({ question, title: 'Konfirmasi Chat', buttonText: button, tone: 'danger' });
    }
    const dialog = document.getElementById('confirm');
    if (!dialog) {
        return Promise.resolve(false);
    }
    dialog.dataset.tone = 'danger';
    dialog.querySelector('[data-confirm-title]') && (dialog.querySelector('[data-confirm-title]').textContent = 'Konfirmasi Tindakan');
    dialog.querySelector('[data-confirm-text]').textContent = question;
    dialog.querySelector('[data-confirm-accept]').textContent = button;
    dialog.querySelector('[data-confirm-icon]').classList.add('is-danger');
    dialog.returnValue = '';
    dialog.showModal();
    return new Promise((resolve) => dialog.addEventListener('close', () => resolve(dialog.returnValue === 'yes'), { once: true }));
}

function flash(message) {
    const box = document.querySelector('[data-chat-bubbles]');
    const note = document.createElement('div');
    note.className = 'chat-toast';
    note.style.borderLeftColor = '#ea0038';
    note.innerHTML = `<div class="chat-toast-body"><p class="chat-toast-text" style="-webkit-line-clamp:4">${esc(message)}</p></div>`;
    box.append(note);
    setTimeout(() => note.remove(), 5000);
}

const state = { conversations: [], filter: 'all', query: '', openId: null, room: null, contacts: null, picker: null, loadingOlder: false };

/* ---------- Daftar chat ---------- */
const list = $('[data-list]');

function preview(last, type) {
    if (!last) {
        return type === 'broadcast' ? '<span>Belum ada pesan broadcast</span>' : '<span>Belum ada pesan</span>';
    }
    const parts = [];
    if (last.status) {
        parts.push(ticks(last.status));
    }
    if (last.kind === 'broadcast') {
        parts.push(icon.small);
    }
    parts.push(`<span>${last.sender ? esc(last.sender) + ': ' : ''}${esc(last.body)}</span>`);
    return parts.join('');
}

function renderList() {
    const query = state.query.toLowerCase();
    const shown = state.conversations.filter((chat) => {
        if (state.filter === 'unread' && !chat.unread) return false;
        if (state.filter === 'group' && chat.type !== 'group') return false;
        if (state.filter === 'broadcast' && chat.type !== 'broadcast') return false;
        return !query || chat.title.toLowerCase().includes(query) || (chat.last?.body || '').toLowerCase().includes(query);
    });
    if (!shown.length) {
        list.innerHTML = `<li class="chat-empty">${state.conversations.length ? 'Tidak ada chat yang cocok.' : 'Belum ada chat. Tekan ikon pensil untuk mulai chat baru.'}</li>`;
        return;
    }
    list.innerHTML = shown.map((chat) => `
        <li><button type="button" class="chat-row${chat.unread ? ' is-unread' : ''}" data-open="${chat.id}" aria-current="${chat.id === state.openId}">
            ${chat.type === 'broadcast' ? `<span class="chat-avatar" style="background:#00a884">${icon.megaphone}</span>` : chat.type === 'group' ? `<span class="chat-avatar" style="background:${esc(chat.color)}">${icon.users}</span>` : avatar(chat)}
            <span class="chat-row-text">
                <span class="chat-row-top"><span class="chat-row-name">${esc(chat.title)}</span><span class="chat-row-time">${esc(chat.last?.when || '')}</span></span>
                <span class="chat-row-bottom"><span class="chat-row-preview">${preview(chat.last, chat.type)}</span>${chat.unread ? `<span class="chat-count">${chat.unread > 99 ? '99+' : chat.unread}</span>` : ''}</span>
            </span>
        </button></li>`).join('');
}

async function loadList() {
    try {
        const { data } = await api('/conversations');
        state.conversations = data;
        if (!state.picker) {
            renderList();
        }
    } catch {
        /* dicoba lagi pada putaran berikutnya */
    }
}

list.addEventListener('click', (event) => {
    const row = event.target.closest('[data-open]');
    if (row) openRoom(Number(row.dataset.open));
});
$('[data-search]').addEventListener('input', (event) => {
    state.query = event.target.value.trim();
    renderList();
});
app.querySelectorAll('[data-filter]').forEach((chip) => chip.addEventListener('click', () => {
    state.filter = chip.dataset.filter;
    app.querySelectorAll('[data-filter]').forEach((other) => other.setAttribute('aria-pressed', String(other === chip)));
    renderList();
}));

/* ---------- Percakapan ---------- */
const room = $('[data-room]');
const welcome = $('[data-welcome]');

async function openRoom(id) {
    state.openId = id;
    state.room = null;
    closeInfo();
    app.dataset.mode = 'room';
    welcome.hidden = true;
    room.hidden = false;
    room.innerHTML = '<p class="chat-empty">Memuat…</p>';
    history.replaceState(null, '', `?c=${id}`);
    renderList();
    try {
        const { data } = await api(`/conversations/${id}`);
        if (state.openId !== id) return;
        state.room = data;
        drawRoom();
        markRead();
    } catch (error) {
        room.innerHTML = `<p class="chat-empty">${esc(error.message)}</p>`;
    }
}

function closeRoom() {
    state.openId = null;
    state.room = null;
    app.dataset.mode = 'list';
    room.hidden = true;
    welcome.hidden = false;
    closeInfo();
    history.replaceState(null, '', location.pathname);
    renderList();
}

function drawRoom() {
    const chat = state.room;
    const closed = chat.type === 'direct' && (chat.about === 'Sudah tidak aktif' || chat.about === 'Akun terhapus');
    const lead = chat.type === 'broadcast' ? `<span class="chat-avatar size-10!" style="background:#00a884">${icon.megaphone}</span>` : chat.type === 'group' ? `<span class="chat-avatar size-10!" style="background:${esc(chat.color)}">${icon.users}</span>` : avatar(chat, 'size-10! text-sm!');
    room.innerHTML = `
        <header class="chat-bar gap-3">
            <button type="button" class="chat-icon -ml-2 md:hidden" data-back aria-label="Kembali ke daftar chat">${icon.back}</button>
            <div class="chat-room-head flex min-w-0 flex-1 items-center gap-3" data-info-open title="Info">${lead}
                <div class="min-w-0"><p class="chat-room-title">${esc(chat.title)}</p><p class="chat-room-about">${esc(chat.type === 'broadcast' ? chat.about : chat.type === 'group' ? chat.about : chat.about || 'klik untuk info kontak')}</p></div>
            </div>
            <button type="button" class="chat-icon" data-info-open aria-label="Info">${icon.info}</button>
            <div class="relative">
                <button type="button" class="chat-icon" data-menu-toggle aria-label="Menu chat" aria-haspopup="menu" aria-expanded="false">${icon.dots}</button>
                <div class="chat-menu" data-menu role="menu" hidden>
                    <button type="button" role="menuitem" data-act="info">${{ direct: 'Info kontak', group: 'Info grup', broadcast: 'Info daftar broadcast' }[chat.type]}</button>
                    <button type="button" role="menuitem" data-act="clear">Bersihkan chat</button>
                    <button type="button" role="menuitem" class="is-danger" data-act="remove">${removeLabel(chat)}</button>
                    <button type="button" role="menuitem" data-act="close">Tutup chat</button>
                </div>
            </div>
        </header>
        <div class="chat-messages" data-messages></div>
        ${closed ? '<p class="chat-closed">Akun ini sudah tidak aktif. Pesan tidak bisa dikirim lagi.</p>' : `
        <form class="chat-composer" data-composer>
            <textarea rows="1" data-input placeholder="${chat.type === 'broadcast' ? 'Ketik pesan broadcast' : 'Ketik pesan'}" aria-label="Pesan" maxlength="4000"></textarea>
            <button class="chat-send" aria-label="Kirim">${icon.send}</button>
        </form>`}`;
    drawMessages(true);
    const input = $('[data-input]', room);
    input?.focus();
    input?.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 132)}px`;
    });
    input?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            send();
        }
    });
    $('[data-composer]', room)?.addEventListener('submit', (event) => {
        event.preventDefault();
        send();
    });
    $('[data-back]', room).addEventListener('click', closeRoom);
    const menu = $('[data-menu]', room);
    const toggle = $('[data-menu-toggle]', room);
    const shut = () => {
        menu.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    };
    toggle.addEventListener('click', (event) => {
        event.stopPropagation();
        menu.hidden = !menu.hidden;
        toggle.setAttribute('aria-expanded', String(!menu.hidden));
        if (!menu.hidden) {
            menu.querySelector('button').focus();
            document.addEventListener('click', shut, { once: true });
        }
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            shut();
            toggle.focus();
        }
    });
    menu.querySelectorAll('[data-act]').forEach((button) => button.addEventListener('click', () => {
        shut();
        ({ info: openInfo, clear: clearChat, remove: removeChat, close: closeRoom })[button.dataset.act]();
    }));
    room.querySelectorAll('[data-info-open]').forEach((node) => node.addEventListener('click', openInfo));
    $('[data-messages]', room).addEventListener('scroll', (event) => {
        if (event.target.scrollTop < 60) loadOlder();
    });
}

function drawMessages(toBottom = false) {
    const box = $('[data-messages]', room);
    if (!box || !state.room) return;
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
    const group = state.room.type === 'group';
    let day = null;
    let previous = null;
    const html = [];
    if (state.room.has_more) {
        html.push('<div class="chat-day"><span>Gulir ke atas untuk pesan lama</span></div>');
    } else if (state.room.type !== 'broadcast') {
        html.push('<div class="chat-system"><span>🔒 Pesan di chat ini hanya bisa dibaca oleh peserta chat.</span></div>');
    }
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
        const senderId = message.mine ? 'me' : message.sender?.id ?? 'gone';
        const first = previous !== senderId;
        previous = senderId;
        html.push(`<div class="chat-msg${message.mine ? ' is-mine' : ''}${first ? ' is-first' : ''}"><div class="chat-bubble">
            ${group && !message.mine && first ? `<span class="chat-sender" style="color:${esc(message.sender?.color || '#667781')}">${esc(message.sender?.name || 'Akun terhapus')}</span>` : ''}
            ${message.kind === 'broadcast' ? `<span class="chat-forward">${icon.small} Broadcast</span>` : ''}
            <span class="chat-body">${esc(message.body)}</span><span class="chat-meta">${esc(message.time)}${message.mine ? ticks(message.status) : ''}</span>
        </div></div>`);
    }
    box.innerHTML = html.join('');
    if (toBottom || nearBottom) {
        box.scrollTop = box.scrollHeight;
    }
}

async function loadOlder() {
    const chat = state.room;
    if (!chat?.has_more || state.loadingOlder) return;
    state.loadingOlder = true;
    const box = $('[data-messages]', room);
    const height = box.scrollHeight;
    try {
        const { data } = await api(`/conversations/${chat.id}?before=${chat.messages[0].id}`);
        if (state.room !== chat) return;
        chat.messages = [...data.messages, ...chat.messages];
        chat.has_more = data.has_more;
        drawMessages();
        box.scrollTop = box.scrollHeight - height;
    } finally {
        state.loadingOlder = false;
    }
}

async function send() {
    const input = $('[data-input]', room);
    const body = input.value.trim();
    const chat = state.room;
    if (!body || !chat) return;
    input.value = '';
    input.style.height = 'auto';
    const now = new Date();
    const temp = { id: `tmp-${now.getTime()}`, kind: 'text', body, mine: true, status: 'pending', time: `${String(now.getHours()).padStart(2, '0')}.${String(now.getMinutes()).padStart(2, '0')}`, day: chat.messages.at(-1)?.day ?? 'today', day_label: chat.messages.at(-1)?.day_label ?? 'Hari ini' };
    chat.messages.push(temp);
    drawMessages(true);
    try {
        const { data } = await api(`/conversations/${chat.id}/messages`, { method: 'POST', body: { body } });
        Object.assign(temp, data);
        drawMessages(true);
        loadList();
    } catch (error) {
        chat.messages = chat.messages.filter((message) => message !== temp);
        drawMessages();
        input.value = body;
        flash(error.message);
    }
}

async function refreshRoom() {
    const chat = state.room;
    if (!chat || document.hidden) return;
    try {
        const { data } = await api(`/conversations/${chat.id}`);
        if (state.room !== chat) return;
        const known = new Map(chat.messages.filter((message) => typeof message.id === 'number').map((message) => [message.id, message]));
        let incoming = false;
        for (const message of data.messages) {
            if (known.has(message.id)) {
                Object.assign(known.get(message.id), message);
            } else if (!chat.messages.some((own) => own.status === 'pending' && own.body === message.body && message.mine)) {
                chat.messages.push(message);
                incoming ||= !message.mine;
            }
        }
        chat.messages.sort((a, b) => (typeof a.id === 'number' ? a.id : Infinity) - (typeof b.id === 'number' ? b.id : Infinity));
        Object.assign(chat, { title: data.title, about: data.about, members: data.members, is_admin: data.is_admin, description: data.description });
        drawMessages();
        if (incoming) markRead();
        if (!$('[data-info]').hidden && !$('[data-info] input')) drawInfo();
    } catch (error) {
        if (/404/.test(error.message) || /tidak ditemukan|not found/i.test(error.message)) closeRoom();
    }
}

function markRead() {
    if (!state.room || document.hidden) return;
    const id = state.room.id;
    api(`/conversations/${id}/read`, { method: 'POST' }).then(() => {
        const chat = state.conversations.find((item) => item.id === id);
        if (chat) {
            chat.unread = 0;
            renderList();
        }
    }).catch(() => {});
}

/* ---------- Info chat ---------- */
const info = $('[data-info]');

function openInfo() {
    if (!state.room) return;
    info.hidden = false;
    drawInfo();
}

function closeInfo() {
    info.hidden = true;
    info.innerHTML = '';
}

function drawInfo() {
    const chat = state.room;
    const manage = chat.is_admin && chat.type !== 'direct';
    const heading = { direct: 'Info kontak', group: 'Info grup', broadcast: 'Info daftar broadcast' }[chat.type];
    const big = chat.type === 'broadcast' ? `<span class="chat-avatar size-32! [&_svg]:size-16!" style="background:#00a884">${icon.megaphone}</span>` : chat.type === 'group' ? `<span class="chat-avatar size-32! [&_svg]:size-16!" style="background:${esc(chat.color)}">${icon.users}</span>` : avatar(chat, 'size-32! text-4xl!');
    const members = chat.members.map((member) => `
        <li><div class="chat-row" data-member="${member.id}">${avatar(member)}
            <span class="chat-row-text"><span class="chat-row-top"><span class="chat-row-name">${member.is_me ? 'Anda' : esc(member.name)}</span>${member.is_admin && chat.type === 'group' ? '<span class="chat-tag">Admin grup</span>' : ''}</span>
            <span class="chat-row-bottom"><span class="chat-row-preview"><span>${esc(member.about)}</span></span></span></span>
        </div>
        ${manage && !member.is_me ? `<div class="flex gap-2 px-[75px] pb-2" data-member-actions="${member.id}" hidden>
            ${chat.type === 'group' ? `<button type="button" class="btn btn-sm" data-admin="${member.id}" data-value="${member.is_admin ? 0 : 1}">${member.is_admin ? 'Hapus sebagai admin' : 'Jadikan admin'}</button>` : ''}
            <button type="button" class="btn btn-sm text-danger" data-remove="${member.id}">${chat.type === 'group' ? 'Keluarkan' : 'Hapus dari daftar'}</button>
            ${chat.type === 'group' ? `<button type="button" class="btn btn-sm" data-message="${member.id}">Kirim pesan</button>` : ''}
        </div>` : ''}</li>`).join('');
    info.innerHTML = `
        <header class="chat-bar gap-5 bg-[var(--wa-surface)]!"><button type="button" class="chat-icon" data-info-close aria-label="Tutup info">${icon.close}</button><h2 class="text-[16px]">${heading}</h2></header>
        <div class="chat-card flex flex-col items-center text-center">
            ${big}
            <div class="mt-4 w-full" data-title-view><p class="flex items-center justify-center gap-2 text-[22px]">${esc(chat.title)} ${manage ? `<button type="button" class="chat-icon" data-edit aria-label="Ubah nama">${icon.edit}</button>` : ''}</p>
            <p class="mt-1 text-[15px] text-[var(--wa-muted)]">${chat.type === 'group' ? `Grup · ${chat.members.length} anggota` : chat.type === 'broadcast' ? `${chat.members.length} penerima` : esc(chat.about)}</p></div>
        </div>
        ${chat.type !== 'direct' ? `<div class="chat-card"><p class="chat-card-title">${chat.type === 'group' ? 'Deskripsi grup' : 'Tentang daftar broadcast'}</p><p class="mt-2 text-[15px] whitespace-pre-wrap">${chat.type === 'group' ? esc(chat.description || 'Belum ada deskripsi.') : 'Pesan yang Anda kirim di sini diterima tiap penerima di chat pribadinya dengan Anda. Balasan mereka masuk ke chat pribadi itu.'}</p></div>` : ''}
        ${chat.type !== 'direct' ? `<div class="chat-card px-0! pb-1!"><p class="chat-card-title px-6 pb-2">${chat.members.length} ${chat.type === 'group' ? 'anggota' : 'penerima'}</p>
            ${manage ? `<button type="button" class="chat-row" data-add><span class="chat-avatar" style="background:#00a884">${icon.plus}</span><span class="chat-row-text"><span class="chat-row-name">${chat.type === 'group' ? 'Tambah anggota' : 'Tambah penerima'}</span></span></button>` : ''}
            <ul>${members}</ul></div>` : ''}
        <div class="chat-card flex flex-col items-start gap-5">
            <button type="button" class="flex items-center gap-4 text-[16px] text-[#ea0038]" data-clear>${icon.clear} Bersihkan chat</button>
            <button type="button" class="flex items-center gap-4 text-[16px] text-[#ea0038]" data-leave>${chat.type === 'group' ? icon.exit : icon.clear} ${removeLabel(chat)}</button>
        </div>`;
    $('[data-info-close]', info).addEventListener('click', closeInfo);
    $('[data-edit]', info)?.addEventListener('click', () => editTitle());
    $('[data-add]', info)?.addEventListener('click', () => openPicker('add'));
    $('[data-clear]', info).addEventListener('click', clearChat);
    $('[data-leave]', info).addEventListener('click', removeChat);
    info.querySelectorAll('[data-member]').forEach((row) => row.addEventListener('click', () => {
        const actions = info.querySelector(`[data-member-actions="${row.dataset.member}"]`);
        if (actions) actions.hidden = !actions.hidden;
    }));
    info.querySelectorAll('[data-admin]').forEach((button) => button.addEventListener('click', () => memberCall('PUT', button.dataset.admin, { is_admin: button.dataset.value === '1' })));
    info.querySelectorAll('[data-remove]').forEach((button) => button.addEventListener('click', async () => {
        const member = chat.members.find((person) => person.id === Number(button.dataset.remove));
        if (await ask(`Keluarkan ${member.name} dari ${chat.title}?`, 'Keluarkan')) memberCall('DELETE', member.id);
    }));
    info.querySelectorAll('[data-message]').forEach((button) => button.addEventListener('click', () => startDirect(Number(button.dataset.message))));
}

function editTitle() {
    const chat = state.room;
    const view = $('[data-title-view]', info);
    view.innerHTML = `<form class="text-left" data-title-form>
        <label class="chat-card-title" for="chat-name">Nama</label><input id="chat-name" class="chat-field" maxlength="80" value="${esc(chat.title)}" required>
        ${chat.type === 'group' ? `<label class="chat-card-title mt-4 block" for="chat-about">Deskripsi</label><textarea id="chat-about" class="chat-field" rows="2" maxlength="255">${esc(chat.description || '')}</textarea>` : ''}
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn btn-sm" data-cancel>Batal</button><button class="btn btn-sm btn-primary">Simpan</button></div></form>`;
    $('#chat-name', info).focus();
    $('[data-cancel]', info).addEventListener('click', drawInfo);
    $('[data-title-form]', info).addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api(`/conversations/${chat.id}`, { method: 'PUT', body: { name: $('#chat-name', info).value, description: $('#chat-about', info)?.value ?? null } });
            await refreshRoom();
            drawInfo();
            drawRoom();
            loadList();
        } catch (error) {
            flash(error.message);
        }
    });
}

async function memberCall(method, memberId, body) {
    try {
        await api(`/conversations/${state.room.id}/members/${memberId}`, { method, body });
        await refreshRoom();
        drawInfo();
        loadList();
    } catch (error) {
        flash(error.message);
    }
}

function removeLabel(chat) {
    return { direct: 'Hapus chat', group: 'Keluar dari grup', broadcast: 'Hapus daftar broadcast' }[chat.type];
}

/* Mengosongkan chat hanya untuk akun ini. Pesan yang sudah dibersihkan semua peserta dihapus dari server. */
async function clearChat() {
    const chat = state.room;
    if (!(await ask(`Bersihkan semua pesan di chat ${chat.title}? Pesan hanya hilang dari chat Anda.`, 'Bersihkan chat'))) return;
    try {
        await api(`/conversations/${chat.id}/clear`, { method: 'POST' });
        const item = state.conversations.find((entry) => entry.id === chat.id);
        if (item) Object.assign(item, { last: null, unread: 0 });
        state.room = (await api(`/conversations/${chat.id}`)).data;
        drawRoom();
        if (!info.hidden) drawInfo();
        loadList();
    } catch (error) {
        flash(error.message);
    }
}

/* Chat pribadi: dihapus dari daftar sampai ada pesan baru. Grup: keluar. Broadcast: daftarnya dihapus. */
async function removeChat() {
    const chat = state.room;
    const question = {
        direct: `Hapus chat dengan ${chat.title}? Semua pesannya hilang dari chat Anda. Chat muncul lagi bila ada pesan baru.`,
        group: `Keluar dari grup ${chat.title}? Grup dan pesannya hilang dari daftar Anda, dan Anda tidak menerima pesan grup ini lagi.`,
        broadcast: `Hapus daftar broadcast ${chat.title}? Pesan yang sudah terkirim tetap ada di chat pribadi tiap penerima.`,
    }[chat.type];
    if (!(await ask(question, { direct: 'Hapus chat', group: 'Keluar', broadcast: 'Hapus' }[chat.type]))) return;
    try {
        await api(`/conversations/${chat.id}`, { method: 'DELETE' });
        state.conversations = state.conversations.filter((item) => item.id !== chat.id);
        closeRoom();
        loadList();
    } catch (error) {
        flash(error.message);
    }
}

/* ---------- Chat baru, grup baru, broadcast baru, tambah anggota ---------- */
const listPanel = $('[data-panel="list"]');
const pickerPanel = $('[data-panel="picker"]');

async function contacts() {
    state.contacts ??= (await api('/contacts')).data;
    return state.contacts;
}

async function openPicker(mode) {
    state.picker = { mode, step: 1, chosen: new Set(), query: '', name: '', description: '' };
    app.dataset.mode = 'list';
    listPanel.hidden = true;
    pickerPanel.hidden = false;
    pickerPanel.innerHTML = '<p class="chat-empty">Memuat kontak…</p>';
    try {
        await contacts();
        drawPicker();
    } catch (error) {
        pickerPanel.innerHTML = `<p class="chat-empty">${esc(error.message)}</p>`;
    }
}

function closePicker() {
    state.picker = null;
    pickerPanel.hidden = true;
    listPanel.hidden = false;
    if (state.openId) app.dataset.mode = 'room';
    renderList();
}

function drawPicker() {
    const picker = state.picker;
    const titles = { chat: 'Chat baru', group: picker.step === 1 ? 'Tambah anggota grup' : 'Grup baru', broadcast: picker.step === 1 ? 'Pilih penerima broadcast' : 'Broadcast baru', add: state.room?.type === 'broadcast' ? 'Tambah penerima' : 'Tambah anggota' };
    const head = `<header class="chat-bar is-green gap-6"><button type="button" class="chat-icon" data-picker-back aria-label="Kembali">${icon.back}</button><h2 class="pb-1 text-[19px] font-semibold">${titles[picker.mode]}</h2></header>`;
    if (picker.step === 2) {
        pickerPanel.innerHTML = `${head}
            <form class="flex flex-1 flex-col overflow-y-auto" data-step2>
                <div class="flex flex-col items-center py-7"><span class="chat-avatar size-32! [&_svg]:size-14!" style="background:${picker.mode === 'group' ? '#7e3ff2' : '#00a884'}">${picker.mode === 'group' ? icon.users : icon.megaphone}</span></div>
                <div class="px-8"><label class="chat-card-title" for="picker-name">${picker.mode === 'group' ? 'Nama grup' : 'Nama daftar (opsional)'}</label>
                <input id="picker-name" class="chat-field" maxlength="80" ${picker.mode === 'group' ? 'required' : ''} value="${esc(picker.name)}" placeholder="${picker.mode === 'group' ? 'Contoh: Project FTTH Bekasi' : 'Contoh: Pengumuman HR'}">
                ${picker.mode === 'group' ? '<label class="chat-card-title mt-6 block" for="picker-about">Deskripsi (opsional)</label><textarea id="picker-about" class="chat-field" rows="2" maxlength="255" placeholder="Tujuan grup, lokasi project, dan sebagainya"></textarea>' : ''}
                <p class="mt-6 text-[13.5px] text-[var(--wa-muted)]">${picker.chosen.size} ${picker.mode === 'group' ? 'anggota' : 'penerima'}: ${esc([...picker.chosen].map((id) => state.contacts.find((person) => person.id === id)?.name).join(', '))}</p></div>
                <div class="mt-auto flex justify-center py-8"><button class="chat-fab" aria-label="Buat">${icon.check}</button></div>
            </form>`;
        $('#picker-name', pickerPanel).focus();
        $('[data-picker-back]', pickerPanel).addEventListener('click', () => {
            picker.step = 1;
            drawPicker();
        });
        $('[data-step2]', pickerPanel).addEventListener('submit', (event) => {
            event.preventDefault();
            create($('#picker-name', pickerPanel).value.trim(), $('#picker-about', pickerPanel)?.value.trim() || null);
        });
        return;
    }
    const existing = new Set(picker.mode === 'add' ? state.room.members.map((member) => member.id) : []);
    const multi = picker.mode !== 'chat';
    const query = picker.query.toLowerCase();
    const people = state.contacts.filter((person) => !existing.has(person.id) && (!query || person.name.toLowerCase().includes(query) || person.about.toLowerCase().includes(query)));
    let letter = null;
    const rows = people.map((person) => {
        const first = person.name.charAt(0).toUpperCase();
        const heading = !query && first !== letter ? `<li class="chat-heading py-3!">${esc(first)}</li>` : '';
        letter = first;
        return `${heading}<li><button type="button" class="chat-row" data-person="${person.id}" ${multi ? `role="checkbox" aria-checked="${picker.chosen.has(person.id)}"` : ''}>${avatar(person)}
            <span class="chat-row-text"><span class="chat-row-name">${esc(person.name)}</span><span class="chat-row-preview"><span>${esc(person.about)}</span></span></span>${multi ? '<span class="chat-check"></span>' : ''}</button></li>`;
    }).join('');
    const chips = multi && picker.chosen.size ? `<div class="flex flex-wrap gap-2 px-4 pt-3">${[...picker.chosen].map((id) => {
        const person = state.contacts.find((item) => item.id === id);
        return `<button type="button" class="chat-pill" data-unpick="${id}">${avatar(person)}${esc(person.name.split(' ')[0])} <span class="px-1 text-[var(--wa-muted)]">✕</span></button>`;
    }).join('')}</div>` : '';
    pickerPanel.innerHTML = `${head}${chips}
        <div class="chat-search mt-3!"><svg viewBox="0 0 24 24" class="size-4 text-[var(--wa-muted)]" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.3-4.3"/></svg><input type="search" data-picker-search placeholder="Cari nama atau jabatan" value="${esc(picker.query)}" aria-label="Cari kontak"></div>
        <ul class="chat-list relative">
            ${picker.mode === 'chat' && !query ? `
                <li><button type="button" class="chat-row" data-switch="group"><span class="chat-avatar" style="background:#00a884">${icon.users}</span><span class="chat-row-text"><span class="chat-row-name">Grup baru</span></span></button></li>
                ${canBroadcast ? `<li><button type="button" class="chat-row" data-switch="broadcast"><span class="chat-avatar" style="background:#00a884">${icon.megaphone}</span><span class="chat-row-text"><span class="chat-row-name">Broadcast baru</span></span></button></li>` : ''}
                <li class="chat-heading">Kontak di SI KOCAK</li>` : ''}
            ${rows || '<li class="chat-empty">Tidak ada kontak yang cocok.</li>'}
        </ul>
        ${multi && picker.chosen.size ? `<div class="flex justify-center border-t border-[var(--wa-line)] py-4"><button type="button" class="chat-fab" data-next aria-label="Lanjut">${picker.mode === 'add' ? icon.check : icon.next}</button></div>` : ''}`;
    const search = $('[data-picker-search]', pickerPanel);
    search.addEventListener('input', () => {
        picker.query = search.value.trim();
        drawPicker();
        const again = $('[data-picker-search]', pickerPanel);
        again.focus();
        again.setSelectionRange(again.value.length, again.value.length);
    });
    $('[data-picker-back]', pickerPanel).addEventListener('click', closePicker);
    pickerPanel.querySelectorAll('[data-switch]').forEach((button) => button.addEventListener('click', () => openPicker(button.dataset.switch)));
    pickerPanel.querySelectorAll('[data-unpick]').forEach((button) => button.addEventListener('click', () => {
        picker.chosen.delete(Number(button.dataset.unpick));
        drawPicker();
    }));
    pickerPanel.querySelectorAll('[data-person]').forEach((button) => button.addEventListener('click', () => {
        const id = Number(button.dataset.person);
        if (!multi) {
            startDirect(id);
            return;
        }
        picker.chosen.has(id) ? picker.chosen.delete(id) : picker.chosen.add(id);
        drawPicker();
    }));
    $('[data-next]', pickerPanel)?.addEventListener('click', () => {
        if (picker.mode === 'add') {
            addMembers();
        } else {
            picker.step = 2;
            drawPicker();
        }
    });
}

async function startDirect(userId) {
    try {
        const { data } = await api('/direct', { method: 'POST', body: { user_id: userId } });
        closePicker();
        await loadList();
        openRoom(data.id);
    } catch (error) {
        flash(error.message);
    }
}

async function create(name, description) {
    const picker = state.picker;
    try {
        const path = picker.mode === 'group' ? '/groups' : '/broadcasts';
        const { data } = await api(path, { method: 'POST', body: { name: name || null, description, members: [...picker.chosen] } });
        closePicker();
        await loadList();
        openRoom(data.id);
    } catch (error) {
        flash(error.message);
    }
}

async function addMembers() {
    try {
        await api(`/conversations/${state.room.id}/members`, { method: 'POST', body: { members: [...state.picker.chosen] } });
        closePicker();
        await refreshRoom();
        openInfo();
        loadList();
    } catch (error) {
        flash(error.message);
    }
}

app.querySelectorAll('[data-action]').forEach((button) => button.addEventListener('click', () => {
    const action = button.dataset.action;
    if (action === 'notify') {
        Notification.requestPermission().then(() => ($('[data-notify]').hidden = true));
        return;
    }
    openPicker({ 'new-chat': 'chat', 'new-group': 'group', 'new-broadcast': 'broadcast' }[action]);
}));

/* ---------- Mulai ---------- */
if ('Notification' in window && Notification.permission === 'default') {
    $('[data-notify]').hidden = false;
}
window.chatOpenConversation = () => (document.hidden ? null : state.openId);
window.chatOpen = (id) => {
    if (state.picker) closePicker();
    openRoom(id);
};
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (!info.hidden) closeInfo();
    else if (state.picker) closePicker();
});
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        loadList();
        refreshRoom();
    }
});

app.dataset.mode = 'list';
loadList().then(() => {
    if (app.dataset.open) openRoom(Number(app.dataset.open));
});
setInterval(() => !document.hidden && loadList(), 4000);
setInterval(refreshRoom, 2500);
