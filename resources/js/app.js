import './live-search.js';

const $ = (selector, root = document) => root.querySelector(selector);

/* Angka di beranda menghitung naik sekali saat dibuka */
if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.querySelectorAll('[data-count]').forEach((node) => {
        const text = node.textContent.trim();
        const goal = Number(text.replaceAll('.', '').replace(',', '.'));
        const digits = text.split(',')[1]?.length ?? 0;
        if (!goal) return;
        const start = performance.now();
        const step = (now) => {
            const progress = Math.min(1, Math.max(0, (now - start) / 650));
            node.textContent = progress === 1 ? text : (goal * (1 - (1 - progress) ** 3)).toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });
            if (progress < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    });
}

/* Menu samping di layar lebar: diciutkan jadi ikon saja, pilihan diingat di perangkat ini */
const collapseButton = document.querySelector('[data-nav-collapse]');
const showCollapse = () => {
    const collapsed = document.documentElement.hasAttribute('data-nav-collapsed');
    collapseButton.setAttribute('aria-expanded', String(!collapsed));
    collapseButton.setAttribute('aria-label', collapsed ? 'Lebarkan menu' : 'Ciutkan menu');
    collapseButton.title = collapseButton.getAttribute('aria-label');
};
collapseButton?.addEventListener('click', () => {
    const collapsed = document.documentElement.toggleAttribute('data-nav-collapsed');
    localStorage.setItem('nav', collapsed ? 'collapsed' : 'open');
    showCollapse();
});
if (collapseButton) showCollapse();

/* Menu samping di layar kecil */
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-nav-toggle]');
    if (toggle) {
        document.documentElement.toggleAttribute('data-nav-open');
        return;
    }
    document.querySelectorAll('details[data-menu][open]').forEach((menu) => {
        if (!menu.contains(event.target)) menu.open = false;
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.documentElement.removeAttribute('data-nav-open');
    document.querySelectorAll('details[data-menu][open]').forEach((menu) => (menu.open = false));
});

/* Dialog: data-open="id" membuka (data-fill mengisi formulir, data-action mengganti tujuannya), data-close atau Esc menutup. Klik di luar tidak menutup agar isian tidak hilang; dialog bergoyang sebagai tanda */
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-open]');
    if (opener) {
        const dialog = document.getElementById(opener.dataset.open);
        opener.closest('details[data-menu]')?.removeAttribute('open');
        if (opener.dataset.action) $('form', dialog).action = opener.dataset.action;
        Object.entries(JSON.parse(opener.dataset.fill || '{}')).forEach(([name, value]) => {
            dialog.querySelectorAll(`[name="${name}"]`).forEach((field) => {
                if (field.type === 'checkbox') field.checked = Array.isArray(value) ? value.map(String).includes(field.value) : Boolean(value);
                else if (field.type === 'radio') field.checked = field.value === String(value);
                else field.value = value ?? '';
            });
            dialog.querySelectorAll(`[data-text="${name}"]`).forEach((node) => (node.textContent = value ?? ''));
        });
        formatMoney(dialog);
        dialog.showModal();
        return;
    }
    if (event.target.closest('[data-close]')) event.target.closest('dialog').close();
    else if (event.target.matches('dialog.sheet, dialog.box')) {
        event.target.classList.remove('nudge');
        void event.target.offsetWidth;
        event.target.classList.add('nudge');
    }
});
document.querySelectorAll('dialog[data-autoopen]').forEach((dialog) => dialog.showModal());

/* Rincian absensi dibuka di panel samping tanpa meninggalkan daftar */
const panel = $('#panel');
async function openPanel(url) {
    const parsed = new URL(url, location.href);
    if (parsed.origin !== location.origin) {
        location.assign(parsed.href);
        return;
    }
    const body = $('[data-panel-body]', panel);
    body.innerHTML = '<p class="p-6 text-muted">Memuat…</p>';
    if (!panel.open) panel.showModal();
    try {
        const response = await fetch(parsed.href, { headers: { 'X-Panel': '1' } });
        if (!response.ok || response.redirected) throw new Error(String(response.status));
        body.innerHTML = await response.text();
    } catch {
        location.assign(url);
    }
}
document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
    const link = event.target.closest('a[data-panel]');
    if (link && panel) {
        event.preventDefault();
        openPanel(link.href);
        return;
    }
    const row = event.target.closest('tr[data-row]');
    if (row && !event.target.closest('a, button, input, select, label')) $('a[data-main]', row)?.click();
});

/* Centang semua: data-check-group="nama[]" mencentang semua kotak bernama itu yang tampil */
document.addEventListener('change', ({ target }) => {
    if (!target.matches('input[data-check-group]')) return;
    document.querySelectorAll('input[type="checkbox"]').forEach((box) => {
        if (box.name === target.dataset.checkGroup && box.offsetParent !== null) box.checked = target.checked;
    });
});
document.addEventListener('submit', ({ target }) => {
    if (!target.matches('form[data-filter]')) return;
    const empty = [...target.elements].filter((field) => !field.disabled && field.matches('input, select') && field.value === '');
    empty.forEach((field) => (field.disabled = true));
    setTimeout(() => empty.forEach((field) => (field.disabled = false)));
});

/* Saringan langsung berlaku saat diganti */
document.addEventListener('change', ({ target }) => {
    const form = target.form;
    if (!form?.matches('form[data-filter]')) return;
    if (target.matches('select') || (target.matches('input[type="date"], input[type="month"]') && target.value)) form.requestSubmit();
});

/* Nominal rupiah: titik ribuan saat diketik, angka polos saat dikirim */
const groupDigits = (value) => value.replace(/\D/g, '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+$)/g, '.');
const formatMoney = (root = document) => root.querySelectorAll('[data-money]').forEach((field) => (field.value = groupDigits(field.value)));
formatMoney();
document.addEventListener('erp:search-rendered', (event) => formatMoney(event.detail));

document.querySelectorAll('[data-rab-form]').forEach((form) => {
    const list = form.querySelector('[data-rab-rows]');
    const template = form.querySelector('[data-rab-template]');
    const add = form.querySelector('[data-rab-add]');
    const defaults = JSON.parse(form.dataset.rabAccounts);
    const limit = Number(form.dataset.rabLimit);
    const format = new Intl.NumberFormat('id-ID');
    const rows = () => [...list.querySelectorAll('[data-rab-row]')];
    const recalculate = () => {
        let total = 0n;
        rows().forEach((row) => {
            const quantity = row.querySelector('[data-rab-field="quantity"]').value.trim();
            const price = row.querySelector('[data-rab-field="unit_price"]').value.replace(/\D/g, '');
            let subtotal = 0n;
            if (/^\d{1,6}(?:[.,]\d{1,3})?$/.test(quantity) && /^\d{1,9}$/.test(price)) {
                const [whole, fraction = ''] = quantity.split(/[.,]/);
                const thousandths = BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
                subtotal = (thousandths * BigInt(price) + 500n) / 1000n;
            }
            row.querySelector('[data-rab-subtotal]').textContent = 'Rp ' + format.format(subtotal);
            total += subtotal;
        });
        form.querySelector('[data-rab-total]').textContent = 'Rp ' + format.format(total);
    };
    const renumber = () => {
        const current = rows();
        current.forEach((row, index) => {
            row.querySelector('[data-rab-number]').textContent = 'Komponen ' + (index + 1);
            row.querySelector('[data-rab-remove]').disabled = current.length === 1;
            row.querySelectorAll('[data-rab-field]').forEach((input) => {
                const label = input.closest('fieldset').querySelector('label[for="' + input.id + '"]');
                input.name = input.id = 'items[' + index + '][' + input.dataset.rabField + ']';
                if (label) label.htmlFor = input.id;
            });
        });
        add.disabled = current.length >= limit;
        recalculate();
    };
    add.addEventListener('click', () => {
        if (rows().length >= limit) return;
        list.append(template.content.cloneNode(true));
        renumber();
        rows().at(-1).querySelector('[data-rab-field="category"]').focus();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-rab-remove]');
        if (!remove || rows().length === 1) return;
        remove.closest('[data-rab-row]').remove();
        renumber();
        add.focus();
    });
    list.addEventListener('change', (event) => {
        if (event.target.dataset.rabField !== 'category') return;
        const account = event.target.closest('[data-rab-row]').querySelector('[data-rab-field="account_id"]');
        if (!account.value && defaults[event.target.value]) account.value = defaults[event.target.value];
    });
    list.addEventListener('input', recalculate);
    renumber();
});
document.addEventListener('input', (event) => {
    if (!event.target.matches('[data-money]')) return;
    const fromEnd = event.target.value.length - event.target.selectionEnd;
    event.target.value = groupDigits(event.target.value);
    const caret = Math.max(0, event.target.value.length - fromEnd);
    event.target.setSelectionRange(caret, caret);
});
document.addEventListener('formdata', (event) => {
    event.target.querySelectorAll('[data-money]').forEach((field) => event.formData.set(field.name, field.value.replace(/\D/g, '')));
});

/* Baris jurnal diberi nomor ulang agar nama field tetap berurutan saat baris dihapus. */
document.querySelectorAll('[data-journal-lines]').forEach((panel) => {
    const list = panel.querySelector('[data-journal-rows]');
    const template = panel.querySelector('[data-journal-template]');
    const add = panel.querySelector('[data-journal-add]');
    const limit = Number(panel.dataset.limit);
    const numberFormat = new Intl.NumberFormat('id-ID');
    const rupiah = (value) => 'Rp ' + numberFormat.format(value);
    const updateTotals = () => {
        const total = (side) => [...list.querySelectorAll('[data-journal-field="' + side + '"]')]
            .reduce((sum, field) => sum + Number(field.value.replace(/\D/g, '')), 0);
        const debit = total('debit');
        const credit = total('credit');
        panel.querySelector('[data-journal-total="debit"]').textContent = rupiah(debit);
        panel.querySelector('[data-journal-total="credit"]').textContent = rupiah(credit);
        panel.querySelector('[data-journal-difference]').textContent = rupiah(debit - credit);
    };
    const updateRows = () => {
        const rows = [...list.querySelectorAll('[data-journal-row]')];
        rows.forEach((row, index) => {
            row.querySelector('[data-journal-number]').textContent = index + 1;
            row.querySelectorAll('[data-journal-field]').forEach((field) => {
                const key = field.dataset.journalField;
                field.id = 'journal-' + index + '-' + key;
                field.name = 'lines[' + index + '][' + key + ']';
                if (key === 'account') field.required = index < 2;
                row.querySelector('[data-journal-label="' + key + '"]').htmlFor = field.id;
            });
            const remove = row.querySelector('[data-journal-remove]');
            remove.disabled = rows.length <= 2;
            remove.setAttribute('aria-label', 'Hapus baris ' + (index + 1));
        });
        add.disabled = rows.length >= limit;
        panel.querySelector('[data-journal-count]').textContent = rows.length + ' dari ' + limit + ' baris';
        updateTotals();
    };

    add.addEventListener('click', () => {
        if (list.childElementCount >= limit) return;
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-journal-field]').forEach((field) => { field.value = ''; });
        list.append(row);
        updateRows();
        row.querySelector('select').focus();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-journal-remove]');
        if (!remove || list.childElementCount <= 2) return;
        const row = remove.closest('[data-journal-row]');
        const next = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        updateRows();
        next?.querySelector('select')?.focus();
    });
    panel.addEventListener('input', updateTotals);
    updateRows();
});

/* Konfirmasi: form atau tombol submit dengan data-confirm="pertanyaan" menampilkan dialog #confirm yang dinamis menyesuaikan tema & layout. */
const confirmDialog = $('#confirm');
let confirmTarget = null;
const setupConfirmDialog = ({
    question,
    title = '',
    buttonText = '',
    tone = '',
    showCancel = true,
}) => {
    const resolvedTone = tone || (/^(Hapus|Batalkan|Keluarkan|Tolak|Kosongkan|Lepas|Reset|Nonaktifkan|Putuskan)/i.test(question)
        ? 'danger'
        : (/^(Setujui|Posting|Terima|Kirim|Aktifkan|Selesaikan|Terbitkan|Proses|Cairkan|Bayar)/i.test(question)
            ? 'ok'
            : (/^(Sinkron|Ekspor|Unduh|Salin)/i.test(question) ? 'info' : 'warn')));
    const isDanger = resolvedTone === 'danger';
    const resolvedTitle = title || (isDanger
        ? 'Konfirmasi Tindakan'
        : (resolvedTone === 'ok' ? 'Konfirmasi Persetujuan' : (resolvedTone === 'info' ? 'Konfirmasi Proses' : 'Konfirmasi')));
    const resolvedButton = buttonText || (isDanger ? question.split(' ')[0].replace(/\W+$/, '') : 'Lanjutkan');

    if (!confirmDialog) return false;
    confirmDialog.dataset.tone = resolvedTone;
    const titleEl = $('[data-confirm-title]', confirmDialog);
    if (titleEl) titleEl.textContent = resolvedTitle;
    $('[data-confirm-text]', confirmDialog).textContent = question;
    const cancelBtn = $('[data-confirm-cancel]', confirmDialog);
    if (cancelBtn) cancelBtn.hidden = !showCancel;
    const accept = $('[data-confirm-accept]', confirmDialog);
    accept.textContent = resolvedButton;
    accept.classList.toggle('btn-danger', isDanger);
    accept.classList.toggle('btn-primary', !isDanger);

    const icon = $('[data-confirm-icon]', confirmDialog);
    icon?.classList.toggle('is-danger', isDanger);
    confirmDialog.querySelectorAll('[data-confirm-svg]').forEach((el) => {
        const key = el.dataset.confirmSvg;
        const activeKey = isDanger ? 'danger' : (['ok', 'info'].includes(resolvedTone) ? resolvedTone : 'warn');
        el.hidden = key !== activeKey;
    });
    return true;
};
window.erpConfirm = ({ question, title = '', buttonText = 'Lanjutkan', tone = '' }) => {
    if (!confirmDialog || !setupConfirmDialog({ question, title, buttonText, tone, showCancel: true })) {
        return Promise.resolve(false);
    }
    confirmTarget = null;
    confirmDialog.returnValue = '';
    confirmDialog.showModal();
    $('[data-confirm-accept]', confirmDialog)?.focus();
    return new Promise((resolve) => confirmDialog.addEventListener('close', () => resolve(confirmDialog.returnValue === 'yes'), { once: true }));
};
window.erpNotice = (message, tone = 'danger', title = 'Perhatian') => {
    if (!confirmDialog || !setupConfirmDialog({ question: message, title, buttonText: 'Mengerti', tone, showCancel: false })) {
        return;
    }
    confirmTarget = null;
    confirmDialog.returnValue = '';
    confirmDialog.showModal();
    $('[data-confirm-accept]', confirmDialog)?.focus();
};
confirmDialog?.addEventListener('click', (event) => {
    if (event.target === confirmDialog) confirmDialog.close('no');
});
confirmDialog?.addEventListener('close', () => {
    if (confirmDialog.returnValue === 'yes' && confirmTarget) {
        const [form, submitter] = confirmTarget;
        form.dataset.confirmed = '1';
        form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
    }
    confirmTarget = null;
});
document.addEventListener('submit', (event) => {
    const source = event.submitter?.dataset?.confirm ? event.submitter : event.target;
    const question = source?.dataset?.confirm;
    if (question && event.target.dataset.confirmed !== '1') {
        event.preventDefault();
        const ready = setupConfirmDialog({
            question,
            title: source.dataset.confirmTitle || event.target.dataset.confirmTitle || '',
            buttonText: source.dataset.confirmButton || event.target.dataset.confirmButton || '',
            tone: source.dataset.confirmTone || event.target.dataset.confirmTone || '',
            showCancel: true,
        });
        if (!ready) {
            if (confirm(question)) {
                event.target.dataset.confirmed = '1';
                event.target.requestSubmit(event.submitter);
            }
            return;
        }
        confirmTarget = [event.target, event.submitter];
        confirmDialog.returnValue = '';
        confirmDialog.showModal();
        $('[data-confirm-accept]', confirmDialog)?.focus();
        return;
    }
    if (event.target.dataset) {
        delete event.target.dataset.confirmed;
    }
    if (event.target.method === 'post' && !event.defaultPrevented) {
        const button = event.submitter;
        if (button) setTimeout(() => (button.disabled = true));
    }
});

/* Kolom tanggal berakhir hanya wajib untuk kontrak, magang, atau karyawan keluar */
const employeeForm = $('[data-employee-form]');
if (employeeForm) {
    const type = employeeForm.elements.employment_type;
    const status = employeeForm.elements.employment_status;
    const end = employeeForm.elements.end_date;
    const sync = () => {
        const leaving = status.value === 'resigned';
        end.required = leaving || ['contract', 'intern'].includes(type.value);
        $('[data-end-label]', employeeForm).textContent = leaving ? 'Hari kerja terakhir' : 'Kontrak berakhir';
    };
    type.addEventListener('change', sync);
    status.addEventListener('change', sync);
    sync();

    const position = $('[data-position-select]', employeeForm);
    const manager = $('[data-manager-select]', employeeForm);
    const managerMessage = $('[data-manager-message]', employeeForm);
    const unit = $('[data-unit-select]', employeeForm);
    const unitWarning = $('[data-unit-warning]', employeeForm);
    const unitFix = $('[data-unit-fix]', employeeForm);
    /* Unit lain dari unit jabatan ditolak server: beri tahu sebelum disimpan */
    const checkUnit = () => {
        const chosen = position?.selectedOptions[0];
        const positionUnit = chosen?.dataset.unit;
        const mismatch = Boolean(unit && positionUnit && unit.value && unit.value !== positionUnit);
        if (unitFix) unitFix.hidden = !mismatch;
        if (!unitWarning) return;
        unitWarning.hidden = !mismatch;
        if (!mismatch) return;
        const name = chosen.textContent.split(' · ')[0].trim();
        const unitName = (id) => [...unit.options].find((option) => option.value === id)?.textContent.trim();
        unitWarning.textContent = `Jabatan ${name} terdaftar di unit ${unitName(positionUnit)}. Pilih unit itu, pilih jabatan lain, atau ubah dulu unit jabatannya di Jabatan & unit.`;
    };
    position?.addEventListener('change', () => {
        const positionUnit = position.selectedOptions[0]?.dataset.unit;
        if (unit && positionUnit) unit.value = positionUnit;
        checkUnit();
    });
    unit?.addEventListener('change', checkUnit);
    checkUnit();
    const filterManagers = () => {
        if (!manager) return;
        const selected = position?.selectedOptions[0];
        const parent = selected?.dataset.parent;
        const { currentPosition, currentManager } = manager.dataset;
        const unchanged = selected?.value !== '' && selected?.value === currentPosition;
        const needsManager = selected?.dataset.supervisor === '1' && (manager.dataset.new === '1' || !unchanged || !!currentManager);
        const [placeholder, ...options] = manager.options;
        const eligible = options.filter((option) => {
            const matches = !!parent && option.dataset.position === parent && option.dataset.active === '1';
            option.disabled = option.hidden = !matches && !(unchanged && option.value === currentManager);
            return matches;
        });
        if (manager.selectedOptions[0]?.disabled) manager.value = '';
        if (!manager.value && eligible.length === 1 && (!unchanged || manager.dataset.new === '1')) {
            manager.value = eligible[0].value;
        }
        manager.required = needsManager;
        placeholder.textContent = !selected?.value ? 'Pilih jabatan dahulu'
            : selected.dataset.supervisor === '0' ? 'Jabatan puncak tanpa atasan' : 'Pilih atasan langsung';
        if (managerMessage) {
            managerMessage.hidden = !needsManager || !!manager.value || eligible.length > 0;
            managerMessage.textContent = parent ? 'Jabatan atasan ini belum memiliki karyawan aktif.'
                : 'Tentukan jabatan atasan di Pengaturan › Jabatan & unit sebelum menyimpan.';
        }
    };
    position?.addEventListener('change', filterManagers);
    filterManagers();

    const sites = $('[data-require-work-site]', employeeForm);
    const siteBoxes = [...(sites?.querySelectorAll('input[type=checkbox]') ?? [])];
    if (siteBoxes.length) {
        const requireSite = () => siteBoxes[0].setCustomValidity(siteBoxes.some((box) => box.checked) ? '' : 'Pilih minimal satu lokasi absen.');
        sites.addEventListener('change', requireSite);
        requireSite();
    }
}

/* Alur persetujuan: tampilkan pilihan yang sesuai dengan caranya */
document.querySelectorAll('[data-approval-form]').forEach((form) => {
    form.addEventListener('change', ({ target }) => {
        if (target.name !== 'approval_mode') return;
        form.querySelectorAll('[data-mode]').forEach((part) => {
            part.hidden = part.dataset.mode !== target.value;
            part.querySelectorAll('select, input').forEach((field) => (field.disabled = part.hidden));
        });
    });
});

/* Isi koordinat lokasi kerja dari posisi perangkat */
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-use-location]');
    if (!button) return;
    const form = button.closest('form');
    const note = $('[data-location-note]', form);
    note.textContent = 'Mencari posisi…';
    navigator.geolocation?.getCurrentPosition(
        ({ coords }) => {
            form.elements.latitude.value = coords.latitude.toFixed(7);
            form.elements.longitude.value = coords.longitude.toFixed(7);
            note.textContent = `Posisi terisi, akurasi sekitar ${Math.round(coords.accuracy)} m.`;
        },
        () => (note.textContent = 'Posisi tidak bisa dibaca. Izinkan akses lokasi atau isi koordinat dari Google Maps.'),
        { enableHighAccuracy: true, timeout: 15000 },
    );
});

/* Absen dari web: posisi GPS + foto, diperiksa ulang di server */
const clock = $('#clock-dialog');
if (clock) {
    const form = $('form', clock);
    const video = $('video', clock);
    const preview = $('[data-preview]', clock);
    const position = $('[data-position]', clock);
    const submit = $('[data-submit]', clock);
    const shoot = $('[data-shoot]', clock);
    const retake = $('[data-retake]', clock);
    const upload = $('[data-upload]', clock);
    const file = form.elements.photo;
    const site = form.elements.work_site_id;
    let stream = null;
    let coords = null;
    let insideRadius = false;

    const metres = (a, b) => {
        const rad = (degree) => (degree * Math.PI) / 180;
        const h = Math.sin(rad(b.lat - a.lat) / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(rad(b.lng - a.lng) / 2) ** 2;
        return Math.round(12742000 * Math.asin(Math.sqrt(h)));
    };
    const refresh = () => (submit.disabled = !(insideRadius && file.files.length));
    const showDistance = () => {
        if (!coords) return;
        const { lat, lng, radius, name } = site.selectedOptions ? site.selectedOptions[0].dataset : site.dataset;
        const distance = metres({ lat: coords.latitude, lng: coords.longitude }, { lat: +lat, lng: +lng });
        insideRadius = distance <= +radius;
        position.textContent = insideRadius
            ? `${distance} m dari ${name}, di dalam radius.`
            : `${distance.toLocaleString('id-ID')} m dari ${name}. Mendekatlah sampai kurang dari ${radius} m.`;
        position.classList.toggle('text-danger', !insideRadius);
        refresh();
    };
    const locate = () => {
        coords = null;
        insideRadius = false;
        position.textContent = 'Mencari posisi Anda…';
        position.classList.remove('text-danger');
        const fail = (message) => {
            position.textContent = message;
            position.classList.add('text-danger');
        };
        if (!navigator.geolocation) return fail('Peramban ini tidak mendukung lokasi.');
        navigator.geolocation.getCurrentPosition(
            (result) => {
                coords = result.coords;
                form.elements.latitude.value = coords.latitude;
                form.elements.longitude.value = coords.longitude;
                form.elements.accuracy_meters.value = Math.min(1000, Math.round(coords.accuracy));
                showDistance();
            },
            (error) => fail(error.code === 1 ? 'Akses lokasi ditolak. Izinkan lokasi untuk situs ini, lalu cari ulang.' : 'Posisi belum ditemukan. Coba cari ulang.'),
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    };
    const stopCamera = () => {
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
    };
    const startCamera = async () => {
        preview.hidden = true;
        retake.hidden = true;
        file.value = '';
        refresh();
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: 720 }, audio: false });
            if (!clock.open) return stopCamera();
            video.srcObject = stream;
            video.hidden = false;
            shoot.hidden = false;
            upload.hidden = true;
        } catch {
            video.hidden = true;
            shoot.hidden = true;
            upload.hidden = false;
        }
    };
    const showPhoto = () => {
        if (!file.files.length) return;
        preview.src = URL.createObjectURL(file.files[0]);
        preview.hidden = false;
        video.hidden = true;
        shoot.hidden = true;
        refresh();
    };

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-clock]')) return;
        clock.showModal();
        locate();
        startCamera();
    });
    shoot.addEventListener('click', () => {
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        canvas.toBlob(
            (blob) => {
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], 'selfie.jpg', { type: 'image/jpeg' }));
                file.files = transfer.files;
                stopCamera();
                showPhoto();
                retake.hidden = false;
            },
            'image/jpeg',
            0.85,
        );
    });
    retake.addEventListener('click', startCamera);
    file.addEventListener('change', showPhoto);
    site.addEventListener?.('change', showDistance);
    $('[data-relocate]', clock).addEventListener('click', locate);
    clock.addEventListener('close', stopCamera);
}

/* Kotak centang yang memunculkan isian lain */
document.addEventListener('change', (event) => {
    const target = event.target.dataset?.toggleTarget;
    if (target) document.getElementById(target)?.classList.toggle('hidden', !event.target.checked);
});

/* Tanda tangan di layar: digambar dengan mouse, pena, atau jari, dikirim sebagai PNG */
document.querySelectorAll('[data-signature]').forEach((box) => {
    const canvas = box.querySelector('canvas');
    const field = box.querySelector('input[type=hidden]');
    const pen = canvas.getContext('2d');
    let drawing = false;
    let sized = false;
    const fit = () => {
        const ratio = window.devicePixelRatio || 1;
        const { width, height } = canvas.getBoundingClientRect();
        if (!width) return;
        sized = true;
        canvas.width = width * ratio;
        canvas.height = height * ratio;
        pen.setTransform(ratio, 0, 0, ratio, 0, 0);
        pen.lineWidth = 2.2;
        pen.lineCap = 'round';
        pen.lineJoin = 'round';
        pen.strokeStyle = '#141b3a';
        field.value = '';
    };
    const point = (event) => {
        const area = canvas.getBoundingClientRect();
        return [event.clientX - area.left, event.clientY - area.top];
    };
    canvas.addEventListener('pointerdown', (event) => {
        if (!sized) fit();
        drawing = true;
        canvas.setPointerCapture(event.pointerId);
        pen.beginPath();
        pen.moveTo(...point(event));
    });
    canvas.addEventListener('pointermove', (event) => {
        if (!drawing) return;
        pen.lineTo(...point(event));
        pen.stroke();
    });
    const stop = () => {
        if (!drawing) return;
        drawing = false;
        field.value = canvas.toDataURL('image/png');
    };
    canvas.addEventListener('pointerup', stop);
    canvas.addEventListener('pointercancel', stop);
    box.querySelector('[data-signature-clear]')?.addEventListener('click', fit);
    box.closest('dialog')?.addEventListener('toggle', () => requestAnimationFrame(fit));
    requestAnimationFrame(fit);
});

/* Kasbon: plafon karyawan yang dipilih, biaya admin, dan yang diterima */
document.querySelectorAll('[data-cash-advance]').forEach((form) => {
    const rupiah = (value) => 'Rp ' + Math.round(value).toLocaleString('id-ID');
    const fee = Number(form.dataset.fee) || 0;
    const amount = form.querySelector('[data-amount]');
    const show = (name, text) => form.querySelectorAll(`[data-calc="${name}"], [data-quote="${name}"]`).forEach((node) => (node.textContent = text));
    const calculate = () => {
        const value = Number(amount.value.replace(/\D/g, '')) || 0;
        const cut = Math.round((value * fee) / 100);
        show('amount', rupiah(value));
        show('fee', '− ' + rupiah(cut));
        show('net', rupiah(value - cut));
    };
    amount?.addEventListener('input', calculate);
    calculate();
    const employee = form.querySelector('[data-quote-employee]');
    const box = form.querySelector('[data-quote-box]');
    const quote = async () => {
        box.classList.toggle('hidden', !employee.value);
        if (!employee.value) return;
        show('available', 'Menghitung…');
        show('explain', '');
        try {
            const answer = await fetch(`${form.dataset.quoteUrl}/${employee.value}`, { headers: { Accept: 'application/json' } }).then((response) => response.json());
            const basis = answer.basis === 'prorated' ? `${answer.paid_days} dari ${answer.full_days} hari kerja dibayar bulan ini` : 'gaji pokok sebulan';
            show('available', rupiah(answer.available));
            show('explain', `${answer.basis_label}: ${basis}, dasar ${rupiah(answer.base)} × ${answer.percent}%` + (answer.outstanding > 0 ? `, dikurangi kasbon belum terpotong ${rupiah(answer.outstanding)}.` : '.'));
        } catch {
            show('available', 'Tidak bisa dihitung');
        }
    };
    employee?.addEventListener('change', quote);
    if (employee?.value) quote();
});

/* Formulir transaksi aset: ganti cabang memuat ulang daftar, cari dan pilih unit, harga standar item */
document.querySelectorAll('select[data-reload]').forEach((select) => {
    select.addEventListener('change', () => {
        const url = new URL(location.href);
        url.searchParams.set(select.dataset.reload, select.value);
        url.searchParams.delete('asset');
        location.assign(url);
    });
});
document.querySelectorAll('form[data-asset-form]').forEach((form) => {
    const rows = [...form.querySelectorAll('tr[data-asset-row]')];
    const boxes = (listedRows) => listedRows.map((row) => row.querySelector('input[name="asset_ids[]"]'));
    const visibleBoxes = () => boxes(rows.filter((row) => !row.hidden));
    const counter = form.querySelector('[data-picked]');
    const all = form.querySelector('[data-check-all]');
    const qtyInputs = [...form.querySelectorAll('[data-item-qty]')];
    const qtySummary = form.querySelector('[data-qty-summary]');
    const boxesByItem = () => {
        const map = new Map();
        rows.forEach((row) => {
            const box = row.querySelector('input[name="asset_ids[]"]');
            const itemId = row.dataset.itemId;
            if (!box || !itemId) return;
            if (!map.has(itemId)) map.set(itemId, { name: row.dataset.itemName || '', boxes: [] });
            map.get(itemId).boxes.push(box);
        });
        return map;
    };
    const syncQtyFromBoxes = () => {
        const grouped = boxesByItem();
        const pickedSummary = [];
        grouped.forEach((entry, itemId) => {
            const checkedCount = entry.boxes.filter((b) => b.checked).length;
            const input = form.querySelector(`[data-item-qty="${itemId}"]`);
            if (input) input.value = String(checkedCount);
            if (checkedCount > 0 && entry.name) pickedSummary.push(`${entry.name} × ${checkedCount}`);
        });
        if (qtySummary) {
            qtySummary.innerHTML = pickedSummary.length
                ? pickedSummary.map((text) => `<span class="pill pill-info">${text}</span>`).join('')
                : '<span class="text-xs text-muted">Belum ada aset dipilih — atur jumlah di atas atau centang unit di bawah.</span>';
        }
    };
    const applyQtyToBoxes = (itemId, wanted) => {
        const entry = boxesByItem().get(String(itemId));
        if (!entry) return;
        const clamped = Math.max(0, Math.min(entry.boxes.length, Number(wanted || 0)));
        entry.boxes.forEach((box, idx) => {
            box.checked = idx < clamped;
        });
        count();
    };
    const count = () => {
        if (counter) counter.textContent = `${boxes(rows).filter((box) => box.checked).length} dipilih`;
        if (all) {
            const visible = visibleBoxes();
            const checked = visible.filter((box) => box.checked).length;
            all.disabled = visible.length === 0;
            all.checked = checked > 0 && checked === visible.length;
            all.indeterminate = checked > 0 && checked < visible.length;
        }
        syncQtyFromBoxes();
    };
    qtyInputs.forEach((input) => {
        input.addEventListener('input', () => applyQtyToBoxes(input.dataset.itemQty, input.value));
    });
    form.querySelectorAll('[data-qty-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const itemId = btn.dataset.qtyTarget;
            const input = form.querySelector(`[data-item-qty="${itemId}"]`);
            if (!input) return;
            const step = Number(btn.dataset.qtyStep || 0);
            const max = Number(input.max || 999);
            const next = Math.max(0, Math.min(max, Number(input.value || 0) + step));
            input.value = String(next);
            applyQtyToBoxes(itemId, next);
        });
    });
    form.querySelector('[data-asset-search]')?.addEventListener('input', (event) => {
        const words = event.target.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        rows.forEach((row) => (row.hidden = !words.every((word) => row.dataset.text.includes(word))));
        count();
    });
    all?.addEventListener('change', () => {
        visibleBoxes().forEach((box) => (box.checked = all.checked));
        count();
    });
    count();
    form.addEventListener('change', (event) => {
        if (event.target.name === 'asset_ids[]') count();
    });
    rows.forEach((row) => {
        row.addEventListener('click', (event) => {
            if (event.target.closest('a, input, label, button')) return;
            const box = row.querySelector('input[name="asset_ids[]"]');
            box.checked = !box.checked;
            count();
        });
    });
    const item = form.querySelector('[data-item-cost]');
    item?.addEventListener('change', () => {
        const cost = item.selectedOptions[0]?.dataset.cost;
        const field = form.querySelector('[name="unit_cost"]');
        if (field && cost && Number(cost) > 0 && !field.value) {
            field.value = cost;
            formatMoney(form);
        }
    });
});
document.querySelectorAll('form[data-fiscal-life]').forEach((form) => {
    const lives = { 1: 48, 2: 96, 3: 192, 4: 240 };
    form.querySelector('[data-fiscal]')?.addEventListener('change', (event) => {
        if (lives[event.target.value]) form.querySelector('[name="useful_life_months"]').value = lives[event.target.value];
    });
});

/* Mode terang, gelap, atau ikuti perangkat (setTheme ada di partials/theme) */
const markTheme = () => {
    document.querySelectorAll('[data-theme-set]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.themeSet === (document.documentElement.dataset.themeChoice || 'system'))));
    document.querySelectorAll('[data-theme-flip]').forEach((button) => button.setAttribute('aria-pressed', String(document.documentElement.dataset.theme === 'dark')));
};
markTheme();
window.addEventListener('themechange', markTheme);
let themeTransition;
function revealTheme(choice, trigger, slider) {
    const root = document.documentElement;
    const nextTheme = choice === 'system' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : choice;
    if (themeTransition) return;
    if (nextTheme === root.dataset.theme || !document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) {
        window.setTheme(choice);
        return;
    }

    const track = slider?.getBoundingClientRect();
    const origin = trigger.getBoundingClientRect();
    const knobInset = 9;
    const x = track?.width ? (nextTheme === 'dark' ? track.right - knobInset : track.left + knobInset) : origin.left + origin.width / 2;
    const y = track?.height ? track.top + track.height / 2 : origin.top + origin.height / 2;
    const radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
    root.style.setProperty('--reveal-x', x + 'px');
    root.style.setProperty('--reveal-y', y + 'px');
    root.style.setProperty('--reveal-radius', Math.ceil(radius) + 'px');
    root.setAttribute('data-theme-reveal', '');

    themeTransition = document.startViewTransition(() => window.setTheme(choice));
    themeTransition.ready.catch(() => {});
    const cleanup = () => {
        root.removeAttribute('data-theme-reveal');
        ['--reveal-x', '--reveal-y', '--reveal-radius'].forEach((property) => root.style.removeProperty(property));
        themeTransition = undefined;
    };
    themeTransition.finished.then(cleanup, cleanup);
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-set]');
    const flip = event.target.closest('[data-theme-flip]');
    if ((button || flip) && window.setTheme) {
        const choice = button ? button.dataset.themeSet : document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        revealTheme(choice, button || flip, flip?.querySelector('.nav-switch'));
    }
});

/* Grup menu samping: satu grup terbuka dalam setiap modul. */
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-nav-group]');
    if (!toggle) return;
    const sidebar = toggle.closest('.sidebar');
    if (sidebar.hasAttribute('data-searching')) return;

    const section = toggle.closest('[data-nav-section]');
    const open = section.hasAttribute('data-closed');
    sidebar.querySelectorAll('[data-nav-section]').forEach((group) => {
        const expanded = group === section && open;
        group.toggleAttribute('data-closed', !expanded);
        group.querySelector('[data-nav-group]').setAttribute('aria-expanded', String(expanded));
    });
    const key = 'nav-open-group:' + section.dataset.navSection.split(':', 1)[0];
    localStorage.setItem(key, open ? section.dataset.navSection : '');
});

/* Cari menu samping: hanya menu yang cocok yang tampil */
document.querySelector('[data-nav-search]')?.addEventListener('input', (event) => {
    const query = event.target.value.trim().toLowerCase();
    const sidebar = event.target.closest('.sidebar');
    sidebar.toggleAttribute('data-searching', query !== '');
    let found = 0;
    sidebar.querySelectorAll('.nav-section').forEach((section) => {
        const heading = section.querySelector('.nav-toggle')?.textContent.toLowerCase() ?? '';
        let shown = 0;
        section.querySelectorAll('.nav-item').forEach((item) => {
            const match = query === '' || item.textContent.toLowerCase().includes(query) || heading.includes(query);
            item.hidden = !match;
            shown += match ? 1 : 0;
        });
        section.hidden = shown === 0;
        found += shown;
    });
    sidebar.querySelector('[data-nav-empty]').hidden = found > 0;
    sidebar.querySelector('[data-nav-empty]').classList.toggle('hidden', found > 0);
});

/* Tombol mata untuk menampilkan password */
document.querySelectorAll('[data-reveal]').forEach((box) => {
    const input = box.querySelector('input');
    const button = box.querySelector('button');
    button.addEventListener('click', () => {
        const shown = input.type === 'password';
        input.type = shown ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(shown));
        button.setAttribute('aria-label', shown ? 'Sembunyikan password' : 'Tampilkan password');
        box.querySelectorAll('[data-shown]').forEach((icon) => icon.classList.toggle('hidden', icon.dataset.shown !== String(shown)));
    });
});

/* Bagan struktur organisasi: muat selebar layar saat dibuka, tombol − / + untuk mengubah ukuran,
   lalu geser ke kartu puncak bila masih lebih lebar dari layar. */
const setupOrganizationChart = (root) => root.querySelectorAll('[data-org-scroll]').forEach((box) => {
    const tree = box.querySelector('.org-tree');
    const board = box.closest('.org-board');
    const fitButton = board?.querySelector('[data-zoom=fit]');
    if (!tree) {
        return;
    }
    let scale = 1;
    const apply = (value) => {
        scale = Math.min(Math.max(Math.round(value * 100) / 100, 0.4), 1.5);
        tree.style.zoom = scale;
        const root = tree.querySelector('.org-card');
        if (root && box.scrollWidth > box.clientWidth) {
            const offset = root.getBoundingClientRect().left - box.getBoundingClientRect().left + box.scrollLeft;
            box.scrollLeft = offset - (box.clientWidth - root.getBoundingClientRect().width) / 2;
        }
    };
    const fit = () => {
        tree.style.zoom = 1;
        apply(Math.max(Math.min(1, box.clientWidth / tree.scrollWidth), 0.55));
        fitButton?.setAttribute('aria-pressed', 'true');
    };
    board?.querySelectorAll('[data-zoom]').forEach((button) => button.addEventListener('click', () => {
        if (button.dataset.zoom === 'fit') {
            fit();
            return;
        }
        apply(scale + (button.dataset.zoom === 'in' ? 0.1 : -0.1));
        fitButton?.setAttribute('aria-pressed', 'false');
    }));
    fit();
});
setupOrganizationChart(document);
document.addEventListener('erp:search-rendered', (event) => setupOrganizationChart(event.detail));
/* Jam kerja: memilih "Libur 1 hari" mencentang semua hari lain sebagai hari kerja, dan mengisi nama bila masih kosong */
document.querySelectorAll('[data-day-off]').forEach((select) => {
    select.addEventListener('change', () => {
        const form = select.form;
        if (!select.value) {
            return;
        }
        form.querySelectorAll('input[name="work_days[]"]').forEach((box) => (box.checked = box.value !== select.value));
        const label = select.selectedOptions[0].textContent.trim();
        const name = form.querySelector('[name="name"]');
        const code = form.querySelector('[name="code"]');
        if (name && !name.value) {
            name.value = label;
        }
        if (code && !code.value) {
            code.value = label.toUpperCase().replace(/\s+/g, '-');
        }
    });
    select.form.querySelectorAll('input[name="work_days[]"]').forEach((box) => box.addEventListener('change', () => {
        const off = [...select.form.querySelectorAll('input[name="work_days[]"]:not(:checked)')];
        select.value = off.length === 1 ? off[0].value : '';
    }));
});

// Number fields (NIK, NPWP, rekening, nomor HP): only digits, plus the characters named in data-digits.
document.addEventListener('input', (event) => {
    const field = event.target.closest?.('[data-digits]');
    if (!field) {
        return;
    }
    const extra = (field.dataset.digits || '').replace(/[-\]\^]/g, '\$&');
    const cleaned = field.value.replace(new RegExp(`[^0-9${extra}]`, 'g'), '');
    if (cleaned !== field.value) {
        field.value = cleaned;
    }
});

/* Chat: badge di header, gelembung pesan masuk, dan notifikasi desktop di semua halaman */
const chatPoll = $('[data-chat-poll]');
if (chatPoll) {
    const badge = $('[data-chat-badge]');
    const bubbles = $('[data-chat-bubbles]');
    const pageTitle = document.title;
    const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const open = (id) => {
        if (window.chatOpen) return window.chatOpen(id);
        if (window.chatWidget) return window.chatWidget.open(id);
        location.href = `${chatPoll.dataset.chatUrl}?c=${id}`;
    };
    const bubble = (message) => {
        const note = document.createElement('div');
        note.className = 'chat-toast';
        note.setAttribute('role', 'button');
        note.innerHTML = `<span class="chat-avatar" style="background:${escape(message.color)}">${escape(message.initials)}</span>
            <div class="chat-toast-body"><p class="chat-toast-title">${escape(message.title)}</p>
            <p class="chat-toast-text">${message.type === 'group' ? `<b>${escape(message.sender.split(' ')[0])}:</b> ` : ''}${escape(message.body)}</p></div>
            <button type="button" class="-mt-1 -mr-1 rounded-full p-1 text-[#8696a0] hover:bg-black/5" aria-label="Tutup" data-dismiss>✕</button>`;
        note.addEventListener('click', (event) => {
            note.remove();
            if (!event.target.closest('[data-dismiss]')) open(message.conversation_id);
        });
        bubbles.append(note);
        while (bubbles.children.length > 3) bubbles.firstElementChild.remove();
        setTimeout(() => note.remove(), 8000);
    };
    const tick = async () => {
        const desktop = 'Notification' in window && Notification.permission === 'granted';
        if (document.hidden && !desktop) return;
        const since = Number(localStorage.getItem('chat-seen') || 0);
        try {
            const response = await fetch(`${chatPoll.dataset.url}?since=${since}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) return;
            const { data } = await response.json();
            badge.hidden = data.unread === 0;
            badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
            document.title = (data.unread ? `(${data.unread}) ` : '') + pageTitle;
            window.chatUnread = data.unread;
            window.dispatchEvent(new CustomEvent('chat:unread', { detail: data.unread }));
            if (Number(localStorage.getItem('chat-seen') || 0) !== since) return;
            localStorage.setItem('chat-seen', String(Math.max(since, data.latest_id)));
            const openId = window.chatOpenConversation?.() ?? window.chatWidget?.openId();
            for (const message of data.incoming) {
                if (message.conversation_id === openId) continue;
                if (document.hidden && desktop) {
                    const shown = new Notification(message.title, { body: (message.type === 'group' ? `${message.sender}: ` : '') + message.body, tag: `chat-${message.conversation_id}` });
                    shown.onclick = () => {
                        window.focus();
                        open(message.conversation_id);
                    };
                } else {
                    bubble(message);
                }
            }
        } catch {
            /* dicoba lagi pada putaran berikutnya */
        }
    };
    tick();
    setInterval(tick, 6000);
}

if ($('[data-chat-app]')) {
    import('./chat.js');
}

if ($('[data-chat-widget]')) {
    import('./chat-widget.js');
}

if ($('[data-superuser]')) {
    import('./superuser.js');
}

if ($('[data-wo-entry], [data-wo-batch]')) {
    import('./work-order-bonus.js');
}

/* Gerak tombol: cahaya lembut mengikuti titik kursor atau sentuhan (--mx, --my), dan tetap menyala sebentar
   setelah disentuh di layar sentuh, karena di sana tidak ada efek hover. */
const PRESSABLE = '.btn, .btn-icon, .nav-item';
const placeGlow = (event) => {
    const target = event.target.closest?.(PRESSABLE);
    if (!target) return null;
    const rect = target.getBoundingClientRect();
    target.style.setProperty('--mx', `${event.clientX - rect.left}px`);
    target.style.setProperty('--my', `${event.clientY - rect.top}px`);
    return target;
};
document.addEventListener('pointermove', placeGlow, { passive: true });
document.addEventListener('pointerdown', (event) => {
    const target = placeGlow(event);
    if (!target) return;
    target.classList.add('is-pressed');
    const release = () => setTimeout(() => target.classList.remove('is-pressed'), event.pointerType === 'touch' ? 260 : 0);
    target.addEventListener('pointerup', release, { once: true });
    target.addEventListener('pointercancel', release, { once: true });
}, { passive: true });

/* Buka menu lebih cepat: halaman tujuan diambil lebih dulu saat kursor berhenti di atas menu (65 ms) atau saat jari
   mulai menyentuhnya, sehingga ketika klik selesai halamannya sudah siap. Hanya tautan menu (GET biasa). */
const PREFETCHABLE = '.nav-item[href], [data-prefetch] a[href]';
const prefetched = new Set();
const prefetch = (link) => {
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || url.href === location.href || prefetched.has(url.href) || navigator.connection?.saveData) return;
    prefetched.add(url.href);
    // Chrome dan WebView Android memakai aturan spekulasi (dipakai langsung saat halaman dibuka); peramban lain <link rel=prefetch>.
    if (HTMLScriptElement.supports?.('speculationrules')) {
        document.head.append(Object.assign(document.createElement('script'), { type: 'speculationrules', textContent: JSON.stringify({ prefetch: [{ urls: [url.href] }] }) }));
    } else {
        document.head.append(Object.assign(document.createElement('link'), { rel: 'prefetch', href: url.href, as: 'document' }));
    }
};
let hoverTimer = null;
document.addEventListener('pointerover', (event) => {
    const link = event.target.closest?.(PREFETCHABLE);
    if (!link || event.pointerType === 'touch') return;
    clearTimeout(hoverTimer);
    hoverTimer = setTimeout(() => prefetch(link), 65);
});
document.addEventListener('pointerout', () => clearTimeout(hoverTimer));
document.addEventListener('touchstart', (event) => {
    const link = event.target.closest?.(PREFETCHABLE);
    if (link) prefetch(link);
}, { passive: true });

/* Daftar centang yang panjang: saring dengan kotak cari, dan hitung yang sedang dicentang. */
document.querySelectorAll('[data-filter-list]').forEach((input) => {
    const list = document.getElementById(input.dataset.filterList);
    input.addEventListener('input', () => {
        const term = input.value.trim().toLowerCase();
        list?.querySelectorAll('[data-filter-text]').forEach((row) => {
            row.hidden = term !== '' && !row.dataset.filterText.includes(term);
        });
    });
});
document.querySelectorAll('[data-checked-count]').forEach((counter) => {
    const list = document.getElementById(counter.dataset.checkedCount);
    list?.addEventListener('change', () => {
        counter.textContent = `${list.querySelectorAll('input[type=checkbox]:checked').length} dicentang`;
    });
});

/* Halaman masuk: pan vertikal saat berpindah di antara formulir. */
const loginRail = document.querySelector('[data-login-rail]');
const loginPanes = document.querySelector('[data-login-panes]');
if (loginRail && loginPanes) {
    const indicator = loginRail.querySelector('[data-login-indicator]');
    const visual = document.querySelector('[data-login-visual]');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let transition = 0;
    const place = () => {
        const tab = loginRail.querySelector('.login-tab.is-active');
        if (!tab) return;
        const wide = matchMedia('(width >= 48rem)').matches;
        Object.assign(indicator.style, wide
            ? { top: tab.offsetTop + 8 + 'px', height: tab.offsetHeight - 16 + 'px', left: '0px', width: '3px' }
            : { top: tab.offsetTop + tab.offsetHeight - 3 + 'px', height: '3px', left: tab.offsetLeft + 12 + 'px', width: tab.offsetWidth - 24 + 'px' });
    };
    loginRail.classList.add('has-indicator');
    place();
    addEventListener('resize', place);
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-login-tab]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const panes = [...loginPanes.querySelectorAll('[data-login-pane]')];
        const next = panes.find((item) => item.dataset.loginPane === link.dataset.loginTab);
        if (!next) return;
        event.preventDefault();
        const previous = loginPanes.querySelector('.login-pane.is-active');
        if (next === previous) return;

        const current = ++transition;
        const pane = next.dataset.loginPane;
        const scenes = [...(visual?.querySelectorAll('[data-scene]') ?? [])];
        const clearPan = (layer) => layer.classList.remove('is-panning-in', 'is-panning-out');
        [...panes, ...scenes].forEach(clearPan);

        const incoming = [next, scenes.find((scene) => scene.dataset.scene === pane)].filter(Boolean);
        const outgoing = [previous, scenes.find((scene) => scene.dataset.scene === previous?.dataset.loginPane)].filter(Boolean);
        const layers = [...incoming, ...outgoing];
        if (!reducedMotion.matches) {
            incoming.forEach((layer) => layer.classList.add('is-panning-in'));
            outgoing.forEach((layer) => layer.classList.add('is-panning-out'));
        }

        panes.forEach((element) => {
            element.classList.toggle('is-active', element === next);
            element.inert = element !== next;
        });
        loginRail.querySelectorAll('[data-login-tab]').forEach((tab) => {
            const active = tab.dataset.loginTab === pane;
            tab.classList.toggle('is-active', active);
            active ? tab.setAttribute('aria-current', 'page') : tab.removeAttribute('aria-current');
        });
        place();
        if (visual) visual.dataset.mode = pane;
        scenes.forEach((scene) => { scene.inert = scene.dataset.scene !== pane; });
        history.replaceState(null, '', link.href);

        const pans = layers.flatMap((layer) => layer.getAnimations?.() ?? [])
            .filter((motion) => motion.animationName === 'login-pan-in' || motion.animationName === 'login-pan-out');
        Promise.allSettled(pans.map((motion) => motion.finished)).then(() => {
            if (current !== transition) return;
            layers.forEach(clearPan);
            if (document.activeElement === document.body || document.activeElement === link) {
                next.querySelector('input:not([type=checkbox])')?.focus({ preventScroll: true });
            }
        });
    });
}

/* Auto-sort tabel untuk modul Inventory, HRIS, Aset, dan Laporan saat header kolom diklik */
const ID_MONTHS = {
    jan: 0, januari: 0, feb: 1, februari: 1, mar: 2, maret: 2, apr: 3, april: 3,
    mei: 4, jun: 5, juni: 5, jul: 6, juli: 6, agu: 7, agt: 7, agustus: 7,
    sep: 8, september: 8, okt: 9, oktober: 9, nov: 10, november: 10, des: 11, desember: 11,
};
const sortCollator = new Intl.Collator('id-ID', { numeric: true, sensitivity: 'base' });
const SORTABLE_MODULES = new Set(['inventory', 'hris', 'asset', 'report', 'project']);

const parseSortCell = (td) => {
    const raw = (td?.dataset?.sort ?? td?.textContent ?? '').replace(/\s+/g, ' ').trim();
    if (!raw || raw === '-' || raw === '–' || raw === '—') {
        return { type: 'empty', value: null };
    }
    let m = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})(?:[,\s]+(\d{2}):(\d{2})(?::(\d{2}))?)?/);
    if (m) {
        return { type: 'number', value: Date.UTC(+m[3], +m[2] - 1, +m[1], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)) };
    }
    m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s]+(\d{2}):(\d{2}))?/);
    if (m) {
        return { type: 'number', value: Date.UTC(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)) };
    }
    m = raw.match(/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})(?:[,\s]+(\d{2}):(\d{2}))?/);
    if (m) {
        const month = ID_MONTHS[m[2].toLowerCase()];
        if (month !== undefined) {
            return { type: 'number', value: Date.UTC(+m[3], month, +m[1], +(m[4] || 0), +(m[5] || 0)) };
        }
    }
    const stripped = raw
        .replace(/−/g, '-')
        .replace(/^Rp\s*/i, '')
        .replace(/\s*(%|pcs|unit|mtr|box|roll|pack|set|drum|hari|hr|jam|item|orang|dokumen|kg|gr|ltr)$/i, '')
        .trim();
    if (/^[+-]?\d{1,3}(?:\.\d{3})*(?:,\d+)?$/.test(stripped) || /^[+-]?\d+(?:,\d+)?$/.test(stripped)) {
        const normalized = stripped.replace(/\./g, '').replace(',', '.');
        const num = Number(normalized);
        if (!Number.isNaN(num)) {
            return { type: 'number', value: num };
        }
    }
    return { type: 'text', value: raw.toLowerCase() };
};

const setupTableSort = (root = document) => {
    if (!SORTABLE_MODULES.has(document.body?.dataset?.module)) return;
    root.querySelectorAll('table.table:not([data-no-sort])').forEach((table) => {
        const tbody = table.tBodies[0];
        const headerRow = table.tHead?.rows?.[table.tHead.rows.length - 1];
        if (!tbody || !headerRow || table.dataset.sortBound === '1') return;
        table.dataset.sortBound = '1';

        const headers = [...headerRow.cells];
        headers.forEach((th, colIndex) => {
            if (th.colSpan > 1 || th.querySelector('a, input, button, select')) return;
            const visible = [...th.childNodes]
                .filter((node) => !(node.nodeType === 1 && node.classList?.contains('sr-only')))
                .map((node) => node.textContent)
                .join(' ')
                .trim();
            if (!visible || /^(aksi|tindakan)$/i.test(visible)) return;

            th.classList.add('is-sortable');
            th.tabIndex = 0;
            th.setAttribute('role', 'button');
            th.setAttribute('aria-sort', 'none');

            const sortColumn = () => {
                const nextDir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
                headers.forEach((other) => {
                    if (other.classList.contains('is-sortable')) {
                        other.setAttribute('aria-sort', other === th ? nextDir : 'none');
                    }
                });
                /* Baris judul kelompok (satu sel <th> selebar tabel) memecah tabel jadi kelompok yang diurutkan sendiri-sendiri */
                const groups = [{ head: null, rows: [] }];
                const placeholderRows = [];
                [...tbody.rows].forEach((row) => {
                    const single = row.cells.length === 1 && row.cells[0].colSpan > 1;
                    if (single && row.cells[0].tagName === 'TH') groups.push({ head: row, rows: [] });
                    else if (single) placeholderRows.push(row);
                    else groups[groups.length - 1].rows.push(row);
                });
                if (groups.every((group) => group.rows.length < 2)) return;

                groups.forEach((group) => {
                    if (group.head) tbody.appendChild(group.head);
                    sortRows(group.rows).forEach((row) => tbody.appendChild(row));
                });
                placeholderRows.forEach((row) => tbody.appendChild(row));
            };

            const sortRows = (rows) => {
                const nextDir = th.getAttribute('aria-sort');
                const mapped = rows.map((row, idx) => ({
                    row,
                    idx,
                    parsed: parseSortCell(row.cells[colIndex]),
                }));
                mapped.sort((a, b) => {
                    if (a.parsed.type === 'empty' && b.parsed.type === 'empty') return a.idx - b.idx;
                    if (a.parsed.type === 'empty') return 1;
                    if (b.parsed.type === 'empty') return -1;
                    let cmp = 0;
                    if (a.parsed.type === 'number' && b.parsed.type === 'number') {
                        cmp = a.parsed.value - b.parsed.value;
                    } else {
                        cmp = sortCollator.compare(String(a.parsed.value), String(b.parsed.value));
                    }
                    if (cmp === 0) return a.idx - b.idx;
                    return nextDir === 'ascending' ? cmp : -cmp;
                });
                return mapped.map(({ row }) => row);
            };

            th.addEventListener('click', sortColumn);
            th.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    sortColumn();
                }
            });
        });
    });
};

setupTableSort(document);
document.addEventListener('erp:search-rendered', (event) => setupTableSort(event.detail || document));
document.addEventListener('livewire:navigated', () => setupTableSort(document));

/* Inventory: form multi-baris (maks 50) & auto-tambah baris untuk item dengan scanner barcode/SN */
document.querySelectorAll('form[data-inv-batch]').forEach((form) => {
    const tbody = form.querySelector('[data-batch-rows]');
    const tpl = form.querySelector('template[data-row-template]');
    const counter = form.querySelector('[data-row-counter]');
    const addBtn = form.querySelector('[data-add-row]');
    const alertBox = form.querySelector('[data-scan-alert]');
    const maxRows = Math.max(1, Number(form.dataset.maxRows || 50));
    const checkUrl = form.dataset.serialCheckUrl || '';
    if (!tbody || !tpl) return;

    let scanAudioCtx;
    const playWebScanBeep = (success = true) => {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!scanAudioCtx) scanAudioCtx = new Ctx();
            if (scanAudioCtx.state === 'suspended') scanAudioCtx.resume();
            const beep = (freq, startAt, dur, type = 'sine', peak = 0.22) => {
                const osc = scanAudioCtx.createOscillator();
                const gain = scanAudioCtx.createGain();
                osc.type = type;
                osc.frequency.setValueAtTime(freq, startAt);
                gain.gain.setValueAtTime(0.001, startAt);
                gain.gain.exponentialRampToValueAtTime(peak, startAt + 0.01);
                gain.gain.exponentialRampToValueAtTime(0.001, startAt + dur);
                osc.connect(gain);
                gain.connect(scanAudioCtx.destination);
                osc.start(startAt);
                osc.stop(startAt + dur + 0.01);
            };
            const now = scanAudioCtx.currentTime;
            if (success) {
                beep(2400, now, 0.11, 'sine', 0.24);
            } else {
                beep(420, now, 0.10, 'triangle', 0.26);
                beep(320, now + 0.14, 0.13, 'triangle', 0.26);
            }
        } catch {
            // Audio feedback bersifat opsional tergantung izin autoplay browser
        }
    };

    const showAlert = (msg) => {
        if (!alertBox) return;
        alertBox.textContent = msg || '';
        alertBox.classList.toggle('hidden', !msg);
    };

    const reindex = () => {
        const rows = [...tbody.querySelectorAll('[data-batch-row]')];
        rows.forEach((row, idx) => {
            const num = row.querySelector('[data-row-num]');
            if (num) num.textContent = String(idx + 1);
            row.querySelectorAll('[name]').forEach((el) => {
                el.name = el.name.replace(/(items|lines)\[(?:\d+|__INDEX__)\]/, `$1[${idx}]`);
            });
            const removeBtn = row.querySelector('[data-remove-row]');
            if (removeBtn) removeBtn.disabled = rows.length <= 1;
        });
        if (counter) counter.textContent = `${rows.length} / ${maxRows} baris`;
        if (addBtn) addBtn.disabled = rows.length >= maxRows;
    };

    const appendRow = (inheritFromRow = null) => {
        const currentCount = tbody.querySelectorAll('[data-batch-row]').length;
        if (currentCount >= maxRows) {
            showAlert(`Maksimal ${maxRows} baris per transaksi telah tercapai.`);
            return null;
        }
        const idx = currentCount;
        const html = tpl.innerHTML.replace(/__INDEX__/g, String(idx));
        const holder = document.createElement('tbody');
        holder.innerHTML = html.trim();
        const newRow = holder.firstElementChild;
        if (!newRow) return null;

        if (inheritFromRow) {
            const prevItem = inheritFromRow.querySelector('[data-batch-item]')?.value;
            const prevCost = inheritFromRow.querySelector('[data-batch-cost]')?.value;
            const nextItem = newRow.querySelector('[data-batch-item]');
            const nextCost = newRow.querySelector('[data-batch-cost]');
            if (prevItem && nextItem) nextItem.value = prevItem;
            if (prevCost !== undefined && nextCost) nextCost.value = prevCost;
        }

        tbody.appendChild(newRow);
        reindex();
        newRow.scrollIntoView({ block: 'nearest' });
        return newRow;
    };

    addBtn?.addEventListener('click', () => {
        showAlert('');
        const lastRow = tbody.querySelector('[data-batch-row]:last-child');
        const created = appendRow(null);
        created?.querySelector('[data-scan-input], [data-batch-item]')?.focus();
        if (!created && lastRow) lastRow.scrollIntoView({ block: 'nearest' });
    });

    tbody.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-remove-row]');
        if (!btn) return;
        const rows = tbody.querySelectorAll('[data-batch-row]');
        if (rows.length <= 1) return;
        btn.closest('[data-batch-row]')?.remove();
        showAlert('');
        reindex();
    });

    tbody.addEventListener('change', (event) => {
        const select = event.target.closest('[data-batch-item]');
        if (!select) return;
        const row = select.closest('[data-batch-row]');
        const opt = select.selectedOptions[0];
        const costInput = row?.querySelector('[data-batch-cost]');
        if (opt?.dataset.price && costInput && costInput.value === '') {
            costInput.value = Number(opt.dataset.price) > 0 ? opt.dataset.price : '';
        }
    });

    tbody.addEventListener('keydown', async (event) => {
        const scanInput = event.target.closest('[data-scan-input]');
        if (!scanInput || event.key !== 'Enter') return;
        event.preventDefault();

        const raw = scanInput.value.trim();
        if (!raw) return;
        const upper = raw.toUpperCase();
        const row = scanInput.closest('[data-batch-row]');

        const dup = [...tbody.querySelectorAll('[data-scan-input]')].some(
            (other) => other !== scanInput && other.value.trim().toUpperCase() === upper
        );
        if (dup) {
            playWebScanBeep(false);
            showAlert(`Barcode / SN ${upper} sudah ada di baris lain. Nilai scan harus unik.`);
            scanInput.select();
            return;
        }

        if (checkUrl) {
            try {
                const res = await fetch(`${checkUrl}?serial=${encodeURIComponent(raw)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (res.ok) {
                    const body = await res.json();
                    if (body.available === false) {
                        playWebScanBeep(false);
                        showAlert(body.message || `Barcode / SN ${upper} sudah pernah terdaftar dan tidak bisa digunakan lagi.`);
                        scanInput.select();
                        return;
                    }
                }
            } catch {
                // Tetap izinkan fallback validasi server saat submit jika offline sebentar
            }
        }

        showAlert('');
        playWebScanBeep(true);
        const select = row?.querySelector('[data-batch-item]');
        const matchedOpt = select
            ? [...select.options].find((o) => (o.dataset.barcode || '').toUpperCase() === upper)
            : null;
        if (matchedOpt && select) {
            select.value = matchedOpt.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        const activeOpt = select?.selectedOptions[0];
        if (activeOpt?.dataset.scanner === '1') {
            const qtyInput = row?.querySelector('[data-batch-qty]');
            if (qtyInput && !qtyInput.value) qtyInput.value = '1';

            const nextRow = row?.nextElementSibling?.matches('[data-batch-row]')
                ? row.nextElementSibling
                : appendRow(row);
            nextRow?.querySelector('[data-scan-input]')?.focus();
        }
    });

    reindex();

    const sourceSelect = form.querySelector('[data-grn-source]');
    if (sourceSelect) {
        const manualBody = form.querySelector('[data-grn-manual-body]');
        const poPanel = form.querySelector('[data-grn-po-panel]');
        const borrowWrap = form.querySelector('[data-grn-borrow-wrap]');
        const projectWrap = form.querySelector('[data-grn-project-wrap]');
        const submitBtn = form.querySelector('[data-grn-submit]');

        const syncSource = () => {
            const val = sourceSelect.value;
            const isPo = val === 'purchase_po';
            const isBorrow = val === 'borrow';
            if (manualBody) manualBody.hidden = isPo;
            if (poPanel) poPanel.hidden = !isPo;
            if (borrowWrap) borrowWrap.hidden = !isBorrow;
            if (projectWrap) projectWrap.hidden = isPo;
            if (submitBtn) submitBtn.hidden = isPo;
        };
        sourceSelect.addEventListener('change', syncSource);
        syncSource();
    }

    form.querySelectorAll('[data-switch-dialog]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.dataset.switchDialog;
            const currentDialog = btn.closest('dialog');
            const targetDialog = targetId ? document.getElementById(targetId) : null;
            currentDialog?.close();
            if (targetDialog?.showModal) targetDialog.showModal();
        });
    });
});

/* Laporan progres project: ambil koordinat dari GPS HP lewat browser. */
document.querySelectorAll('[data-geo]').forEach((box) => {
    const button = box.querySelector('[data-geo-button]');
    const status = box.querySelector('[data-geo-status]');
    button?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            status.textContent = 'Browser ini tidak mendukung lokasi.';
            return;
        }
        status.textContent = 'Mengambil lokasi…';
        button.disabled = true;
        navigator.geolocation.getCurrentPosition((position) => {
            const { latitude, longitude, accuracy } = position.coords;
            box.querySelector('[data-geo-lat]').value = latitude.toFixed(7);
            box.querySelector('[data-geo-lng]').value = longitude.toFixed(7);
            status.textContent = `${latitude.toFixed(5)}, ${longitude.toFixed(5)} (±${Math.round(accuracy)} m)`;
            button.disabled = false;
        }, () => {
            status.textContent = 'Lokasi tidak bisa diambil. Izinkan akses lokasi lalu coba lagi.';
            button.disabled = false;
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
});

/* RAB: memilih barang Inventory mengisi uraian dan satuan yang masih kosong. */
document.addEventListener('change', (event) => {
    const select = event.target.closest?.('[data-rab-field="inventory_item_id"]');
    if (!select) return;
    const option = select.selectedOptions[0];
    const row = select.closest('[data-rab-row]');
    if (!option?.value || !row) return;
    const description = row.querySelector('[data-rab-field="description"]');
    const unit = row.querySelector('[data-rab-field="unit"]');
    if (description && !description.value) description.value = option.dataset.name || '';
    if (unit && !unit.value) unit.value = option.dataset.unit || '';
});

/* Barang keluar Inventory: area/segmen hanya menampilkan area dari project yang dipilih. */
document.querySelectorAll('[data-project-areas]').forEach((select) => {
    const project = select.form?.querySelector('[name="project_id"]');
    const sync = () => {
        select.querySelectorAll('option[data-project]').forEach((option) => {
            option.hidden = option.disabled = option.dataset.project !== project?.value;
        });
        if (select.selectedOptions[0]?.disabled) select.value = '';
    };
    project?.addEventListener('change', sync);
    sync();
});

/* Form project: alur yang dipilih menampilkan daftar tahapannya dan hanya Jenis Project dengan alur itu.
   Centang tahapan atau tab yang dimatikan meredupkan isinya. */
document.querySelectorAll('[data-workflow-select]').forEach((select) => {
    const form = select.form;
    const type = form.querySelector('[data-workflow-type]');
    const sync = () => {
        form.querySelectorAll('[data-workflow-panel]').forEach((panel) => {
            const active = panel.dataset.workflowPanel === select.value;
            panel.hidden = !active;
            panel.disabled = !active;
        });
        if (type) {
            type.querySelectorAll('option[data-workflow]').forEach((option) => {
                option.hidden = option.dataset.workflow !== select.value;
                option.disabled = option.hidden;
            });
            if (type.selectedOptions[0]?.disabled) {
                type.value = '';
            }
        }
    };
    select.addEventListener('change', sync);
    sync();
});
document.querySelectorAll('[data-part-parent]').forEach((box) => {
    const children = box.closest('[data-part-group]')?.querySelector('[data-part-children]');
    const sync = () => children?.classList.toggle('opacity-40', !box.checked);
    box.addEventListener('change', sync);
    sync();
});
