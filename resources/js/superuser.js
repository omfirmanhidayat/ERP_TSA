/* Portal superuser: pratinjau langsung untuk identitas, logo, warna, dan pengumuman sebelum disimpan. */
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

/* [data-mirror="nama"] menampilkan isian bernama itu saat diketik, atau data-mirror-empty bila kosong */
$$('[data-mirror]').forEach((node) => {
    const field = document.querySelector(`[name="${node.dataset.mirror}"]`);
    if (!field) return;
    const show = () => {
        const value = field.value.trim();
        node.textContent = value || node.dataset.mirrorEmpty || '';
        node.classList.toggle('opacity-50', !value);
        node.closest('[data-mirror-box]')?.toggleAttribute('hidden', !value);
    };
    field.addEventListener('input', show);
    show();
});

/* [data-mirror-tone="nama"] memberi kelas is-<nilai> mengikuti pilihan radio bernama itu */
$$('[data-mirror-tone]').forEach((node) => {
    const radios = $$(`input[name="${node.dataset.mirrorTone}"]`);
    const show = () => {
        const value = radios.find((radio) => radio.checked)?.value;
        node.classList.remove('is-info', 'is-warn', 'is-danger');
        node.classList.add(`is-${value}`);
    };
    radios.forEach((radio) => radio.addEventListener('change', show));
    show();
});

/* Berkas logo: pratinjau langsung di [data-image-preview] milik kartu yang sama */
$$('input[type="file"][data-logo-input]').forEach((input) => {
    input.addEventListener('change', () => {
        const file = input.files?.[0];
        const card = input.closest('[data-logo-card]');
        if (!file || !card) return;
        const url = URL.createObjectURL(file);
        $$('[data-image-preview]', card).forEach((image) => {
            image.src = url;
            image.hidden = false;
        });
        $$('[data-image-empty]', card).forEach((node) => (node.hidden = true));
        const name = $('[data-file-name]', card);
        if (name) name.textContent = file.name;
    });
});

/* Warna utama: palet, kode hex, dan pratinjau tombol dengan kontras terhadap tulisan putih */
const picker = $('input[type="color"][data-accent]');
if (picker) {
    const code = $('[data-accent-code]');
    const preview = $('[data-accent-preview]');
    const contrastNote = $('[data-accent-contrast]');
    const contrast = (hex) => {
        const [r, g, b] = [1, 3, 5].map((i) => {
            const value = parseInt(hex.slice(i, i + 2), 16) / 255;
            return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
        });
        return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05);
    };
    const apply = (hex) => {
        hex = hex.toLowerCase();
        picker.value = hex;
        if (code && code !== document.activeElement) code.value = hex;
        preview?.style.setProperty('--color-fiber', hex);
        preview?.style.setProperty('--color-fiber-ink', hex);
        preview?.style.setProperty('--color-fiber-soft', `color-mix(in srgb, ${hex} 10%, #fff)`);
        const ratio = contrast(hex);
        if (contrastNote) {
            contrastNote.textContent = ratio >= 4.5 ? `Kontras ${ratio.toFixed(1)}:1, tulisan putih terbaca jelas.` : `Kontras ${ratio.toFixed(1)}:1, terlalu terang untuk tulisan putih. Pilih warna lebih gelap.`;
            contrastNote.classList.toggle('text-danger', ratio < 4.5);
        }
        $$('[data-swatch]').forEach((swatch) => swatch.setAttribute('aria-pressed', String(swatch.dataset.swatch === hex)));
    };
    picker.addEventListener('input', () => apply(picker.value));
    code?.addEventListener('input', () => /^#[0-9a-f]{6}$/i.test(code.value) && apply(code.value));
    $$('[data-swatch]').forEach((swatch) => swatch.addEventListener('click', () => apply(swatch.dataset.swatch)));
    apply(picker.value);
}

/* Kosongkan tabel: tombol aktif setelah nama tabel diketik persis */
$$('[data-confirm-name]').forEach((field) => {
    const button = $('[data-confirm-target]', field.form);
    const check = () => (button.disabled = field.value !== field.dataset.confirmName);
    field.addEventListener('input', check);
    check();
});

/* Diagram database: kotak tabel dengan kolom dan kunci, garis untuk setiap foreign key. Kotak bisa digeser,
   latar digeser untuk berpindah, roda tetikus memperbesar. Susunan disimpan di browser; tabel baru ditempatkan otomatis. */
const diagramSource = $('#diagram-data');
if (diagramSource) drawDiagram(JSON.parse(diagramSource.textContent));

function drawDiagram({ tables, relations }) {
    const stage = $('[data-diagram]');
    const world = $('[data-diagram-world]');
    const lines = $('[data-diagram-lines]');
    const scaleLabel = $('[data-diagram-scale]');
    const STORE = 'db-diagram-v1';
    const WIDTH = 236;
    const svgNs = 'http://www.w3.org/2000/svg';
    const saved = JSON.parse(localStorage.getItem(STORE) || '{}');
    const positions = saved.positions || {};
    const view = saved.view || null;
    const boxes = new Map();
    const hiddenGroups = new Set();
    let scale = 1;
    let pan = { x: 24, y: 24 };
    let groupLabels = [];

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    // Kotak tabel
    tables.forEach((table) => {
        const box = el('div', 'er-table');
        box.dataset.table = table.name;
        const head = el('div', 'er-head');
        head.append(el('b', '', table.name));
        const meta = el('span');
        meta.append(el('span', '', table.label), el('span', 'num', `${table.rows.toLocaleString('id-ID')} baris`));
        head.append(meta);
        box.append(head);
        table.columns.forEach((column) => {
            const row = el('div', `er-row${column.pk || column.fk ? ' is-key' : ''}`);
            row.dataset.column = column.name;
            row.append(el('span', `er-key ${column.pk ? 'is-pk' : column.fk ? 'is-fk' : 'is-none'}`, column.pk ? 'PK' : 'FK'));
            row.append(el('span', 'er-name', column.name + (column.nullable ? '' : '')));
            const type = el('span', 'er-type', column.type);
            type.title = column.type + (column.nullable ? ', boleh kosong' : '');
            row.append(type);
            box.append(row);
        });
        if (!table.known) head.title = 'Tabel baru, dikelompokkan otomatis';
        world.append(box);
        boxes.set(table.name, { box, table });
    });

    // Susunan awal: setiap kelompok berdampingan, tabelnya ditumpuk dalam beberapa lajur setinggi maksimal 1100px.
    const autoLayout = (only = null) => {
        const groups = [...new Set(tables.map((table) => table.group))];
        let x = only ? Math.max(0, ...Object.values(positions).map((p) => p.x + WIDTH)) + 80 : 0;
        groups.forEach((group) => {
            const members = tables.filter((table) => table.group === group && (!only || only.includes(table.name)));
            if (!members.length) return;
            let y = 28;
            let column = 0;
            members.forEach((table) => {
                const height = boxes.get(table.name).box.offsetHeight;
                if (y > 28 && y + height > 1100) {
                    column += 1;
                    y = 28;
                }
                positions[table.name] = { x: x + column * (WIDTH + 36), y };
                y += height + 28;
            });
            x += (column + 1) * (WIDTH + 36) + 70;
        });
    };

    // Nama kelompok di atas tabel paling kiri atas kelompok itu.
    const placeLabels = () => {
        groupLabels.forEach((label) => label.remove());
        groupLabels = [...new Set(tables.map((table) => table.group))].map((group) => {
            const members = tables.filter((table) => table.group === group && positions[table.name]);
            const label = el('div', 'er-group-label', group);
            label.dataset.group = group;
            label.hidden = hiddenGroups.has(group) || !members.length;
            if (members.length) {
                const x = Math.min(...members.map((table) => positions[table.name].x));
                const y = Math.min(...members.map((table) => positions[table.name].y));
                label.style.transform = `translate(${x}px, ${y - 24}px)`;
            }
            world.prepend(label);
            return label;
        });
    };

    const place = (name) => {
        const { box } = boxes.get(name);
        const { x, y } = positions[name];
        box.style.transform = `translate(${x}px, ${y}px)`;
    };

    // Garis relasi: dari kolom foreign key ke kolom yang dirujuk, lewat sisi kotak yang paling dekat.
    const anchor = (name, column) => {
        const { box } = boxes.get(name);
        const row = box.querySelector(`[data-column="${CSS.escape(column)}"]`);
        const visible = row && row.offsetParent !== null;
        const head = box.firstElementChild;
        return { x: positions[name].x, y: positions[name].y + (visible ? row.offsetTop + row.offsetHeight / 2 : head.offsetHeight / 2) };
    };
    const paths = relations.map((relation) => {
        const group = document.createElementNS(svgNs, 'g');
        const path = document.createElementNS(svgNs, 'path');
        path.setAttribute('class', 'er-line');
        const end = document.createElementNS(svgNs, 'circle');
        end.setAttribute('class', 'er-end');
        end.setAttribute('r', '3.5');
        group.append(path, end);
        lines.append(group);
        return { relation, group, path, end };
    });
    const drawLine = ({ relation, group, path, end }) => {
        const shown = !boxes.get(relation.from).box.hidden && !boxes.get(relation.to).box.hidden;
        group.style.display = shown ? '' : 'none';
        if (!shown) return;
        const from = anchor(relation.from, relation.fromColumn);
        const to = anchor(relation.to, relation.toColumn);
        let x1;
        let x2;
        let bend;
        if (relation.from === relation.to) {
            x1 = from.x + WIDTH;
            x2 = to.x + WIDTH;
            bend = 40;
            path.setAttribute('d', `M${x1} ${from.y} C${x1 + bend} ${from.y} ${x2 + bend} ${to.y} ${x2} ${to.y}`);
        } else {
            const rightward = from.x + WIDTH / 2 <= to.x + WIDTH / 2;
            x1 = rightward ? from.x + WIDTH : from.x;
            x2 = rightward ? to.x : to.x + WIDTH;
            bend = Math.max(40, Math.abs(x2 - x1) / 2);
            const c1 = rightward ? x1 + bend : x1 - bend;
            const c2 = rightward ? x2 - bend : x2 + bend;
            path.setAttribute('d', `M${x1} ${from.y} C${c1} ${from.y} ${c2} ${to.y} ${x2} ${to.y}`);
        }
        end.setAttribute('cx', String(x1));
        end.setAttribute('cy', String(from.y));
    };
    const drawLinesFor = (name) => paths.forEach((line) => (!name || line.relation.from === name || line.relation.to === name) && drawLine(line));

    const applyView = () => {
        world.style.transform = `translate(${pan.x}px, ${pan.y}px) scale(${scale})`;
        scaleLabel.textContent = `${Math.round(scale * 100)}%`;
    };
    const save = () => localStorage.setItem(STORE, JSON.stringify({ positions, view: { scale, pan }, keys: $('[data-diagram-keys]').checked }));
    const fit = () => {
        const shown = [...boxes.values()].filter(({ box }) => !box.hidden);
        if (!shown.length) return;
        const left = Math.min(...shown.map(({ table }) => positions[table.name].x));
        const top = Math.min(...shown.map(({ table }) => positions[table.name].y)) - 28;
        const right = Math.max(...shown.map(({ table }) => positions[table.name].x + WIDTH));
        const bottom = Math.max(...shown.map(({ table, box }) => positions[table.name].y + box.offsetHeight));
        scale = Math.min(1.2, Math.max(0.15, Math.min((stage.clientWidth - 48) / (right - left), (stage.clientHeight - 48) / (bottom - top))));
        pan = { x: 24 - left * scale + (stage.clientWidth - 48 - (right - left) * scale) / 2, y: 24 - top * scale + (stage.clientHeight - 48 - (bottom - top) * scale) / 2 };
        applyView();
        save();
    };
    const zoomAt = (factor, cx = stage.clientWidth / 2, cy = stage.clientHeight / 2) => {
        const next = Math.min(2, Math.max(0.15, scale * factor));
        pan = { x: cx - ((cx - pan.x) * next) / scale, y: cy - ((cy - pan.y) * next) / scale };
        scale = next;
        applyView();
        save();
    };

    // Mulai: pakai susunan tersimpan, tabel baru diletakkan di sebelah kanan.
    $('[data-diagram-keys]').checked = Boolean(saved.keys);
    boxes.forEach(({ box }) => box.classList.toggle('keys-only', Boolean(saved.keys)));
    const missing = tables.map((table) => table.name).filter((name) => !positions[name]);
    if (missing.length === tables.length) autoLayout();
    else if (missing.length) autoLayout(missing);
    Object.keys(positions).forEach((name) => (boxes.has(name) ? place(name) : delete positions[name]));
    drawLinesFor();
    placeLabels();
    if (view && !missing.length) {
        scale = view.scale;
        pan = view.pan;
        applyView();
    } else {
        fit();
    }

    // Geser kotak lewat kepalanya, geser latar untuk berpindah.
    let drag = null;
    stage.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        const head = event.target.closest('.er-head');
        const box = event.target.closest('.er-table');
        if (box && !head) return;
        stage.setPointerCapture(event.pointerId);
        if (head) {
            const name = box.dataset.table;
            drag = { type: 'box', name, startX: event.clientX, startY: event.clientY, origin: { ...positions[name] } };
            world.append(box);
        } else {
            drag = { type: 'pan', startX: event.clientX, startY: event.clientY, origin: { ...pan } };
            stage.classList.add('is-panning');
        }
    });
    stage.addEventListener('pointermove', (event) => {
        if (!drag) return;
        const dx = event.clientX - drag.startX;
        const dy = event.clientY - drag.startY;
        if (drag.type === 'box') {
            positions[drag.name] = { x: Math.round(drag.origin.x + dx / scale), y: Math.round(drag.origin.y + dy / scale) };
            place(drag.name);
            drawLinesFor(drag.name);
        } else {
            pan = { x: drag.origin.x + dx, y: drag.origin.y + dy };
            applyView();
        }
    });
    const stop = () => {
        if (!drag) return;
        if (drag.type === 'box') placeLabels();
        drag = null;
        stage.classList.remove('is-panning');
        save();
    };
    stage.addEventListener('pointerup', stop);
    stage.addEventListener('pointercancel', stop);
    stage.addEventListener('wheel', (event) => {
        event.preventDefault();
        const rect = stage.getBoundingClientRect();
        zoomAt(event.deltaY < 0 ? 1.1 : 1 / 1.1, event.clientX - rect.left, event.clientY - rect.top);
    }, { passive: false });

    // Sorot relasi tabel di bawah kursor.
    const focus = (name) => {
        stage.classList.toggle('is-focusing', Boolean(name));
        const related = new Set(name ? [name] : []);
        paths.forEach(({ relation, group }) => {
            const on = Boolean(name) && (relation.from === name || relation.to === name);
            group.classList.toggle('is-focus', on);
            if (on) related.add(relation.from).add(relation.to);
        });
        boxes.forEach(({ box }, key) => box.classList.toggle('is-focus', related.has(key)));
    };
    stage.addEventListener('pointerover', (event) => !drag && focus(event.target.closest('.er-table')?.dataset.table));
    stage.addEventListener('pointerleave', () => focus(null));
    stage.addEventListener('dblclick', (event) => {
        const box = event.target.closest('.er-table');
        if (box) location.assign(stage.dataset.tableUrl.replace('__table__', encodeURIComponent(box.dataset.table)));
    });

    // Alat
    $$('[data-diagram-zoom]').forEach((button) => button.addEventListener('click', () => zoomAt(button.dataset.diagramZoom === 'in' ? 1.2 : 1 / 1.2)));
    $('[data-diagram-fit]').addEventListener('click', fit);
    $('[data-diagram-reset]').addEventListener('click', () => {
        Object.keys(positions).forEach((name) => delete positions[name]);
        autoLayout();
        boxes.forEach((_, name) => place(name));
        drawLinesFor();
        placeLabels();
        fit();
    });
    $('[data-diagram-keys]').addEventListener('change', (event) => {
        boxes.forEach(({ box }) => box.classList.toggle('keys-only', event.target.checked));
        drawLinesFor();
        save();
    });
    $$('[data-diagram-group]').forEach((check) => check.addEventListener('change', () => {
        check.checked ? hiddenGroups.delete(check.value) : hiddenGroups.add(check.value);
        boxes.forEach(({ box, table }) => (box.hidden = hiddenGroups.has(table.group)));
        groupLabels.forEach((label) => (label.hidden = hiddenGroups.has(label.dataset.group)));
        drawLinesFor();
    }));
    const search = $('[data-diagram-search]');
    const locateTable = () => {
        const term = search.value.trim().toLowerCase();
        const matches = term ? tables.filter((table) => (table.name + ' ' + table.label).toLowerCase().includes(term)) : [];
        const found = matches.find((table) => table.name === term) || matches[0];
        const matching = new Set(matches.map((table) => table.name));
        boxes.forEach(({ box, table }) => box.classList.toggle('is-found', matching.has(table.name)));
        if (!found) {
            boxes.forEach(({ box, table }) => (box.hidden = hiddenGroups.has(table.group)));
            drawLinesFor();
            return;
        }
        const { box } = boxes.get(found.name);
        box.hidden = false;
        box.classList.add('is-found');
        scale = Math.max(scale, 0.8);
        pan = { x: stage.clientWidth / 2 - (positions[found.name].x + WIDTH / 2) * scale, y: 60 - positions[found.name].y * scale };
        applyView();
        drawLinesFor(found.name);
    };
    search.addEventListener('input', locateTable);
    search.addEventListener('change', locateTable);
}

/* Latar chat: memilih berkas langsung memilih "Unggah gambar sendiri"; pilihan "Tanpa gambar" menampilkan pola polos */
$$('input[type="file"][data-pick-custom]').forEach((input) => {
    input.addEventListener('change', () => {
        const option = $('[data-mode-option="custom"]', input.closest('[data-logo-card]'));
        if (input.files?.length && option) option.checked = true;
    });
});
$$('[data-mode-option]').forEach((option) => {
    option.addEventListener('change', () => {
        const card = option.closest('[data-logo-card]');
        const preview = $('[data-image-preview]', card);
        const showPicture = option.value !== 'none' && !!preview?.getAttribute('src');
        if (preview) preview.hidden = !showPicture;
        $$('[data-image-empty]', card).forEach((node) => (node.hidden = showPicture));
    });
});

/* Tombol [data-copy] menyalin teksnya ke papan klip */
$$('[data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const label = button.innerHTML;
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            button.textContent = 'Tersalin';
        } catch {
            window.erpNotice?.(`Salin tautan ini: ${button.dataset.copy}`, 'info', 'Salin Tautan');
        }
        setTimeout(() => (button.innerHTML = label), 1600);
    });
});

/* Aplikasi mobile: APK dikirim per potongan 1 MB (batas unggah server 2 MB), lalu form diterbitkan dengan nomor unggahannya */
$$('form[data-apk-upload]').forEach((form) => {
    const input = $('[data-apk-file]', form);
    const bar = $('[data-apk-bar]', form);
    const progress = $('[data-apk-progress]', form);
    const error = $('[data-apk-error]', form);
    const submit = $('[data-apk-submit]', form);
    const size = Number(form.dataset.chunkBytes);
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const fail = (message) => {
        error.textContent = message;
        error.hidden = false;
        submit.disabled = false;
    };
    input.addEventListener('change', () => {
        $('[data-apk-name]', form).textContent = input.files[0]?.name ?? '';
        error.hidden = true;
    });
    form.addEventListener('submit', async (event) => {
        if ($('[data-upload-id]', form).value) return;
        event.preventDefault();
        const file = input.files[0];
        if (!file) return fail('Pilih berkas APK terlebih dahulu.');
        if (!file.name.toLowerCase().endsWith('.apk')) return fail('Pilih berkas berakhiran .apk.');
        submit.disabled = true;
        error.hidden = true;
        progress.hidden = false;
        const upload = crypto.randomUUID?.() ?? String(Date.now()) + Math.random().toString(16).slice(2);
        const total = Math.max(1, Math.ceil(file.size / size));
        for (let index = 0; index < total; index++) {
            const body = new FormData();
            body.append('upload', upload);
            body.append('index', index);
            body.append('chunk', file.slice(index * size, (index + 1) * size), 'chunk.bin');
            let response;
            try {
                response = await fetch(form.dataset.chunkUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
            } catch {
                return fail('Koneksi terputus saat mengunggah. Coba lagi.');
            }
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                return fail(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'Unggahan gagal. Coba lagi.');
            }
            bar.style.width = Math.round(((index + 1) / total) * 100) + '%';
        }
        $('[data-upload-id]', form).value = upload;
        form.submit();
    });
});
