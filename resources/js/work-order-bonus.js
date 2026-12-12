const form = document.querySelector('[data-wo-entry]');

if (form) {
    const mode = form.elements.bonus_mode;
    const base = form.elements.use_tier_base;
    const tiers = form.querySelector('[data-wo-tiers]');
    const list = form.querySelector('[data-wo-tier-list]');
    const template = form.querySelector('[data-wo-tier-template]');
    const flat = form.querySelector('[data-wo-flat]');
    const add = form.querySelector('[data-wo-add]');
    const max = Number(form.dataset.maxTiers);

    function sync() {
        const tierBase = base.value === '1';
        const tierBonus = mode.value === 'tier';
        flat.hidden = mode.value !== 'flat';
        form.elements.flat_fee.disabled = flat.hidden;
        tiers.hidden = !tierBase && !tierBonus;
        add.disabled = list.children.length >= max;

        [...list.children].forEach((row, index) => {
            const first = index === 0;
            const label = 'Tier ' + (index + 1);
            row.querySelector('[data-wo-tier-title]').textContent = label;
            const remove = row.querySelector('[data-wo-remove]');
            remove.disabled = first;
            remove.setAttribute('aria-label', 'Hapus ' + label);
            row.querySelector('[data-wo-tier-base]').hidden = !tierBase;
            row.querySelector('[data-wo-tier-fee]').hidden = !tierBonus;

            for (const field of row.querySelectorAll('[data-wo-field]')) {
                const kind = field.dataset.woField;
                const caption = row.querySelector('label[for="' + field.id + '"]');
                field.id = 'wo-tier-' + kind + '-' + index;
                field.name = 'tiers[' + index + '][' + kind + ']';
                field.disabled = tiers.hidden || (kind === 'base' && !tierBase) || (kind === 'fee' && !tierBonus);
                if (kind === 'min') {
                    field.readOnly = first;
                    field.min = first ? '0' : '1';
                    field.max = first ? '0' : '100000';
                    if (first) field.value = '0';
                }
                if (caption) caption.htmlFor = field.id;
            }
        });
    }

    add.addEventListener('click', () => {
        if (list.children.length >= max) return;
        const row = template.content.firstElementChild.cloneNode(true);
        for (const field of row.querySelectorAll('input')) field.value = '';
        list.append(row);
        sync();
        row.querySelector('[data-wo-field=min]').focus();
    });
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-wo-remove]');
        if (!button || button.disabled) return;
        button.closest('[data-wo-tier]').remove();
        sync();
        add.focus();
    });
    mode.addEventListener('change', sync);
    base.addEventListener('change', sync);
    sync();
}

const batch = document.querySelector('[data-wo-batch]');

if (batch) {
    const rules = JSON.parse(batch.dataset.woRules);
    const tierList = Array.isArray(rules.tiers) ? rules.tiers : [];
    const inputs = [...batch.querySelectorAll('[data-wo-count]')];
    const refresh = batch.elements.refresh_scheme;
    const rupiah = new Intl.NumberFormat('id-ID');
    const money = (amount) => amount == null ? '—' : 'Rp ' + rupiah.format(amount);
    const hasOriginal = (input) => input.dataset.woOriginal !== '';
    const unchanged = (input) => hasOriginal(input) && input.value !== '' && Number(input.value) === Number(input.dataset.woOriginal);
    const filledOut = batch.querySelector('[data-wo-page-filled]');
    const woOut = batch.querySelector('[data-wo-page-wo]');
    const baseOut = batch.querySelector('[data-wo-page-base]');
    const bonusOut = batch.querySelector('[data-wo-page-bonus]');
    const dirtyNote = batch.querySelector('[data-wo-dirty-note]');

    function computeForQuantity(quantity) {
        const index = tierList.findLastIndex((tier) => quantity >= tier.min);
        const rule = index >= 0 ? tierList[index] : null;
        const fee = rules.bonus_mode === 'tier'
            ? (rule?.fee ?? null)
            : (rules.bonus_mode === 'flat' ? (rules.flat_fee ?? null) : null);

        return {
            tier: index < 0 ? null : index + 1,
            base_salary: rules.use_tier_base ? (rule?.base ?? null) : null,
            amount: quantity * (fee ?? 0),
        };
    }

    function updateTotals() {
        let filled = 0;
        let totalWo = 0;
        let totalBase = 0;
        let hasBase = false;
        let totalBonus = 0;
        let dirty = 0;

        for (const input of inputs) {
            const row = input.closest('[data-wo-row]');
            const saved = JSON.parse(input.dataset.woSaved || 'null');
            const raw = input.value.trim();
            const quantity = input.valueAsNumber;
            const stateBadge = row.querySelector('[data-wo-state]');
            let numbers = null;

            if (raw === '') {
                numbers = saved;
                if (saved) {
                    totalWo += Number(input.dataset.woOriginal || 0);
                    filled += 1;
                }
                if (stateBadge) {
                    if (saved) {
                        stateBadge.textContent = 'Tersimpan (' + input.dataset.woOriginal + ' WO)';
                        stateBadge.className = 'ml-1.5 inline-block rounded-full bg-pill px-2 py-0.5 text-[11px] text-muted';
                    } else {
                        stateBadge.textContent = '';
                        stateBadge.className = 'hidden';
                    }
                }
            } else if (Number.isInteger(quantity) && input.validity.valid) {
                const isModified = !unchanged(input) || Boolean(refresh?.checked);
                numbers = isModified || !saved ? computeForQuantity(quantity) : saved;
                filled += 1;
                totalWo += quantity;
                if (isModified) dirty += 1;
                if (stateBadge) {
                    if (!hasOriginal(input)) {
                        stateBadge.textContent = 'Baru';
                        stateBadge.className = 'ml-1.5 inline-block rounded-full bg-fiber-soft px-2 py-0.5 text-[11px] font-medium text-fiber-ink';
                    } else if (isModified) {
                        stateBadge.textContent = 'Diubah';
                        stateBadge.className = 'ml-1.5 inline-block rounded-full bg-amber-soft px-2 py-0.5 text-[11px] font-medium text-amber-ink';
                    } else {
                        stateBadge.textContent = 'Tersimpan';
                        stateBadge.className = 'ml-1.5 inline-block rounded-full bg-ok-soft px-2 py-0.5 text-[11px] text-ok';
                    }
                }
            }

            if (numbers) {
                if (numbers.base_salary != null) {
                    totalBase += Number(numbers.base_salary);
                    hasBase = true;
                }
                totalBonus += Number(numbers.amount || 0);
            }

            row.querySelector('[data-wo-result=tier]').textContent = numbers?.tier != null ? 'Tier ' + numbers.tier : '—';
            row.querySelector('[data-wo-result=base_salary]').textContent = money(numbers?.base_salary);
            row.querySelector('[data-wo-result=amount]').textContent = money(numbers?.amount);
        }

        if (filledOut) filledOut.textContent = rupiah.format(filled);
        if (woOut) woOut.textContent = rupiah.format(totalWo) + ' WO';
        if (baseOut) baseOut.textContent = hasBase ? money(totalBase) : '—';
        if (bonusOut) bonusOut.textContent = money(totalBonus);
        if (dirtyNote) {
            dirtyNote.textContent = dirty > 0
                ? rupiah.format(dirty) + ' perubahan siap disimpan.'
                : 'Tekan Enter untuk pindah ke baris berikutnya.';
            dirtyNote.classList.toggle('font-medium', dirty > 0);
            dirtyNote.classList.toggle('text-fiber-ink', dirty > 0);
            dirtyNote.classList.toggle('text-muted', dirty === 0);
        }
    }

    batch.addEventListener('input', (event) => {
        if (event.target.matches('[data-wo-count]')) updateTotals();
    });
    refresh?.addEventListener('change', updateTotals);
    batch.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.target.matches('[data-wo-count]')) return;
        event.preventDefault();
        inputs.slice(inputs.indexOf(event.target) + 1).find((input) => !input.closest('[data-wo-row]').hidden)?.focus();
    });
    batch.querySelector('[data-wo-fill-project]')?.addEventListener('click', () => {
        for (const input of inputs) {
            if (input.dataset.woProject !== undefined && input.dataset.woProject !== '') input.value = input.dataset.woProject;
        }
        updateTotals();
    });
    batch.addEventListener('formdata', (event) => {
        for (const input of inputs) {
            if (input.value === '' || (!refresh?.checked && unchanged(input))) event.formData.delete(input.name);
        }
    });
    updateTotals();
}
