{{-- Kalender MAZSEH untuk semua input[type=date] pada perangkat dengan mouse. Input aslinya tetap dipakai
     (ketik manual, min/max, validasi, event input/change), panel ini hanya menggantikan picker bawaan browser.
     Di perangkat sentuh picker bawaan HP tetap dipakai. Gayanya di mazseh.css bagian DATE PICKER. --}}
<script>
(function () {
    const finePointer = window.matchMedia('(pointer: fine)');
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    const longDate = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const rangePairs = [['start', 'end'], ['start_date', 'end_date'], ['tanggal_masuk', 'tanggal_selesai']];
    const chevron = d => `<svg class="od-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;

    let panel, field, viewYear, viewMonth, focusIso;

    const syncEnhancement = () => document.documentElement.classList.toggle('has-datepicker', finePointer.matches);
    syncEnhancement();
    finePointer.addEventListener('change', syncEnhancement);

    const isDateField = el => el instanceof HTMLInputElement && el.type === 'date' && !el.disabled && !el.readOnly;
    const pad = n => String(n).padStart(2, '0');
    const toIso = date => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    const parseIso = value => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
        return match ? new Date(+match[1], +match[2] - 1, +match[3]) : null;
    };
    const addDays = (iso, days) => { const date = parseIso(iso); date.setDate(date.getDate() + days); return toIso(date); };
    const addMonths = (iso, count) => {
        const date = parseIso(iso);
        const day = date.getDate();
        date.setDate(1);
        date.setMonth(date.getMonth() + count);
        date.setDate(Math.min(day, new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate()));
        return toIso(date);
    };
    const isAllowed = iso => (!field.min || iso >= field.min) && (!field.max || iso <= field.max);
    const clampIso = iso => (field.min && iso < field.min) ? field.min : (field.max && iso > field.max) ? field.max : iso;

    /** Tanggal pasangan (ambil ↔ kembali) di form yang sama, untuk menandai rentang sewa. */
    function rangeBounds() {
        const pair = rangePairs.find(names => names.includes(field.name));
        if (!pair || !field.form) return null;
        const other = field.form.elements.namedItem(pair[0] === field.name ? pair[1] : pair[0]);
        if (!(other instanceof HTMLInputElement) || !other.value || !field.value) return null;
        const [from, to] = pair[0] === field.name ? [field.value, other.value] : [other.value, field.value];
        return from < to ? { from, to } : null;
    }

    function buildPanel() {
        panel = document.createElement('div');
        panel.className = 'datepicker';
        panel.setAttribute('popover', 'auto');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Pilih tanggal');
        panel.innerHTML = `
            <div class="datepicker-head">
                <button type="button" class="datepicker-nav" data-step="-1" aria-label="Bulan sebelumnya">${chevron('m15 5-7 7 7 7')}</button>
                <strong class="datepicker-title" aria-live="polite"></strong>
                <button type="button" class="datepicker-nav" data-step="1" aria-label="Bulan berikutnya">${chevron('m9 5 7 7-7 7')}</button>
            </div>
            <div class="datepicker-weekdays" aria-hidden="true">${weekdays.map(day => `<span>${day}</span>`).join('')}</div>
            <div class="datepicker-grid"></div>
            <div class="datepicker-foot">
                <button type="button" class="datepicker-link" data-action="today">Hari ini</button>
                <button type="button" class="datepicker-link" data-action="clear">Hapus</button>
            </div>`;

        panel.addEventListener('click', event => {
            const day = event.target.closest('[data-date]');
            if (day && !day.disabled) return choose(day.dataset.date);
            const nav = event.target.closest('[data-step]');
            if (nav) return moveFocus(addMonths(focusIso, +nav.dataset.step), false);
            const action = event.target.closest('[data-action]')?.dataset.action;
            if (action === 'today') {
                const today = toIso(new Date());
                isAllowed(today) ? choose(today) : moveFocus(clampIso(today));
            }
            if (action === 'clear') choose('');
        });

        panel.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                panel.hidePopover();
                return field.focus();
            }
            if (!event.target.closest('[data-date]')) return;
            const moves = {
                ArrowLeft: () => addDays(focusIso, -1),
                ArrowRight: () => addDays(focusIso, 1),
                ArrowUp: () => addDays(focusIso, -7),
                ArrowDown: () => addDays(focusIso, 7),
                Home: () => addDays(focusIso, -((parseIso(focusIso).getDay() + 6) % 7)),
                End: () => addDays(focusIso, 6 - ((parseIso(focusIso).getDay() + 6) % 7)),
                PageUp: () => addMonths(focusIso, event.shiftKey ? -12 : -1),
                PageDown: () => addMonths(focusIso, event.shiftKey ? 12 : 1),
            };
            if (moves[event.key]) {
                event.preventDefault();
                moveFocus(moves[event.key]());
            }
        });

        panel.addEventListener('toggle', event => {
            if (event.newState === 'closed') {
                field?.setAttribute('aria-expanded', 'false');
                window.removeEventListener('resize', place);
                window.removeEventListener('scroll', place, true);
            }
        });
    }

    function render() {
        const first = new Date(viewYear, viewMonth, 1);
        const start = new Date(viewYear, viewMonth, 1 - ((first.getDay() + 6) % 7));
        const today = toIso(new Date());
        const range = rangeBounds();
        const cells = [];

        for (let i = 0; i < 42; i++) {
            const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
            const iso = toIso(date);
            const classes = ['datepicker-day'];
            if (date.getMonth() !== viewMonth) classes.push('is-outside');
            if (range && iso >= range.from && iso <= range.to) classes.push('in-range');
            if (range && iso === range.from) classes.push('range-start');
            if (range && iso === range.to) classes.push('range-end');
            cells.push(`<button type="button" class="${classes.join(' ')}" data-date="${iso}"
                tabindex="${iso === focusIso ? 0 : -1}"
                aria-label="${longDate.format(date)}"
                ${iso === field.value ? 'aria-pressed="true"' : ''}
                ${iso === today ? 'aria-current="date"' : ''}
                ${isAllowed(iso) ? '' : 'disabled'}>${date.getDate()}</button>`);
        }

        panel.querySelector('.datepicker-title').textContent = `${months[viewMonth]} ${viewYear}`;
        panel.querySelector('.datepicker-grid').innerHTML = cells.join('');
        panel.querySelector('[data-step="-1"]').disabled = !!field.min && toIso(new Date(viewYear, viewMonth, 0)) < field.min;
        panel.querySelector('[data-step="1"]').disabled = !!field.max && toIso(new Date(viewYear, viewMonth + 1, 1)) > field.max;
        panel.querySelector('[data-action="clear"]').hidden = field.required || !field.value;
        panel.querySelector('[data-action="today"]').disabled = !isAllowed(today);
    }

    function moveFocus(iso, focusDay = true) {
        focusIso = clampIso(iso);
        const date = parseIso(focusIso);
        viewYear = date.getFullYear();
        viewMonth = date.getMonth();
        render();
        if (focusDay) panel.querySelector(`[data-date="${focusIso}"]`)?.focus();
    }

    function place() {
        if (!field?.isConnected) return panel.hidePopover();
        const rect = field.getBoundingClientRect();
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        const below = window.innerHeight - rect.bottom;
        const top = below >= height + 12 || below >= rect.top ? rect.bottom + 6 : rect.top - height - 6;
        const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
        panel.style.top = `${Math.max(8, top)}px`;
        panel.style.left = `${left}px`;
        panel.dataset.side = top > rect.top ? 'below' : 'above';
    }

    function open(input) {
        if (!panel) buildPanel();
        if (panel.matches(':popover-open')) panel.hidePopover();
        field = input;
        const host = input.closest('dialog[open]') || document.body;
        if (panel.parentElement !== host) host.appendChild(panel);
        field.setAttribute('aria-haspopup', 'dialog');
        field.setAttribute('aria-expanded', 'true');
        moveFocus(field.value || toIso(new Date()), false);
        panel.showPopover();
        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);
        panel.querySelector('.datepicker-day[tabindex="0"]')?.focus();
    }

    function choose(iso) {
        field.value = iso;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
        panel.hidePopover();
        field.focus();
    }

    document.addEventListener('click', event => {
        if (!finePointer.matches || !isDateField(event.target)) return;
        event.preventDefault();
        if (panel?.matches(':popover-open') && field === event.target) return panel.hidePopover();
        open(event.target);
    });

    document.addEventListener('keydown', event => {
        if (!finePointer.matches || !isDateField(event.target)) return;
        if ((event.altKey && event.key === 'ArrowDown') || event.key === 'F4') {
            event.preventDefault();
            open(event.target);
        }
    });
})();
</script>
