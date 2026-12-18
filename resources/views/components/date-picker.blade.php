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
    const parseIsoParts = value => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec((value || '').trim());
        if (!match) return null;
        const year = +match[1], month = +match[2], day = +match[3];
        const probe = new Date(Date.UTC(year, month - 1, day));
        if (probe.getUTCFullYear() !== year || probe.getUTCMonth() !== month - 1 || probe.getUTCDate() !== day) {
            return null;
        }
        return [year, month, day];
    };
    const parseIso = value => {
        const parts = parseIsoParts(value);
        return parts ? new Date(parts[0], parts[1] - 1, parts[2]) : null;
    };
    const addDays = (iso, days) => { const date = parseIso(iso); date.setDate(date.getDate() + days); return toIso(date); };
    const addPlainDays = (iso, days) => {
        if (!iso) return '';
        if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
            try {
                return Temporal.PlainDate.from(iso).add({ days }).toString();
            } catch (_) {
                return '';
            }
        }
        const parts = parseIsoParts(iso);
        if (!parts) return '';
        const next = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
        return `${next.getUTCFullYear()}-${pad(next.getUTCMonth() + 1)}-${pad(next.getUTCDate())}`;
    };
    const diffPlainDays = (firstIso, secondIso) => {
        if (!firstIso || !secondIso) return null;
        if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
            try {
                return Temporal.PlainDate.from(firstIso).until(Temporal.PlainDate.from(secondIso), { largestUnit: 'days' }).days;
            } catch (_) {
                return null;
            }
        }
        const first = parseIsoParts(firstIso);
        const second = parseIsoParts(secondIso);
        if (!first || !second) return null;
        return Math.round((Date.UTC(second[0], second[1] - 1, second[2]) - Date.UTC(first[0], first[1] - 1, first[2])) / 86400000);
    };
    const comparePlainDates = (firstIso, secondIso) => {
        if (!firstIso || !secondIso) return null;
        if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
            try {
                return Temporal.PlainDate.compare(Temporal.PlainDate.from(firstIso), Temporal.PlainDate.from(secondIso));
            } catch (_) {
                return null;
            }
        }
        const diff = diffPlainDays(firstIso, secondIso);
        return diff === null ? null : (diff === 0 ? 0 : (diff > 0 ? -1 : 1));
    };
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
        const cmp = comparePlainDates(from, to);
        return cmp !== null && cmp < 0 ? { from, to } : null;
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

    // Validasi rentang tanggal sewa bersama (Opsi B: perbarui min tanpa mengubah nilai tanggal kembali).
    // Berjalan di semua perangkat (mouse, sentuh, maupun ketik manual) via event delegation.
    const DEFAULT_MIN_ERROR = 'Tanggal ambil minimal hari ini.';
    const DEFAULT_RANGE_ERROR = 'Tanggal kembali harus setelah tanggal ambil (minimal 1 hari sewa).';
    const DEFAULT_START_REQUIRED = 'Tanggal ambil wajib diisi.';
    const DEFAULT_END_REQUIRED = 'Tanggal kembali wajib diisi.';

    const initializedForms = new WeakSet();
    const revealedForms = new WeakSet();
    const dirtyFields = new WeakSet();
    const serverErrors = new WeakMap();
    const lastAnnouncedByForm = new WeakMap();

    let announcer = null;
    let announceTimer = 0;
    let announcedForm = null;

    function getAnnouncer() {
        if (!announcer || !announcer.isConnected) {
            announcer = document.createElement('div');
            announcer.setAttribute('aria-live', 'polite');
            announcer.setAttribute('aria-atomic', 'true');
            announcer.className = 'sr-only';
            document.body.append(announcer);
        }
        return announcer;
    }

    function spokenLabel(input) {
        const label = input.labels?.[0];
        if (!label) return '';
        const copy = label.cloneNode(true);
        copy.querySelectorAll('[aria-hidden="true"]').forEach(node => node.remove());
        return copy.textContent.replace('*', '').replace(/\s+/g, ' ').trim();
    }

    function linkError(input, shown) {
        const errorId = input.dataset.error;
        if (!errorId) return;
        const ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== errorId);
        if (shown) ids.push(errorId);
        if (ids.length) input.setAttribute('aria-describedby', ids.join(' '));
        else input.removeAttribute('aria-describedby');
    }

    function getRangePair(form) {
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-rental-range')) return null;
        const startInput = form.elements.namedItem('start');
        const endInput = form.elements.namedItem('end');
        if (!(startInput instanceof HTMLInputElement) || !(endInput instanceof HTMLInputElement)) return null;
        if (startInput.type !== 'date' || endInput.type !== 'date') return null;
        return { startInput, endInput };
    }

    function captureServerErrors(form, startInput, endInput) {
        if (initializedForms.has(form)) return;
        initializedForms.add(form);

        let hasServerError = false;
        [startInput, endInput].forEach(input => {
            if (input.getAttribute('aria-invalid') !== 'true') {
                input.setAttribute('aria-invalid', 'false');
                return;
            }
            const errorEl = input.dataset.error ? document.getElementById(input.dataset.error) : null;
            const message = (input.dataset.serverError || errorEl?.textContent || '').trim();
            if (message) {
                serverErrors.set(input, message);
                hasServerError = true;
            }
        });

        if (hasServerError) {
            revealedForms.add(form);
        }
    }

    function syncRentalRange(form, { reveal = false, announce = false, fromSubmit = false, editedField = null } = {}) {
        const pair = getRangePair(form);
        if (!pair) return null;

        const { startInput, endInput } = pair;
        captureServerErrors(form, startInput, endInput);

        if (editedField === startInput || editedField === endInput) {
            serverErrors.delete(startInput);
            serverErrors.delete(endInput);
        }

        if (reveal) {
            revealedForms.add(form);
        }

        const minDays = Math.max(1, Number(form.dataset.rentalRange || 1));
        const startMin = parseIsoParts(startInput.min) ? startInput.min.trim() : '';
        const baseEndMin = parseIsoParts(endInput.dataset.baseMin)
            ? endInput.dataset.baseMin.trim()
            : (startMin ? addPlainDays(startMin, minDays) : '');
        const startIso = parseIsoParts(startInput.value) ? startInput.value.trim() : '';
        const endIso = parseIsoParts(endInput.value) ? endInput.value.trim() : '';

        if (startIso) {
            const nextMin = addPlainDays(startIso, minDays);
            const cmpBase = baseEndMin ? comparePlainDates(nextMin, baseEndMin) : null;
            endInput.min = (cmpBase !== null && cmpBase < 0) ? baseEndMin : nextMin;
        } else if (baseEndMin) {
            endInput.min = baseEndMin;
        }

        let startMsg = '';
        if (startIso && startMin) {
            const cmpStartMin = comparePlainDates(startIso, startMin);
            if (cmpStartMin !== null && cmpStartMin < 0) {
                startMsg = startInput.dataset.minError || DEFAULT_MIN_ERROR;
            }
        }
        startInput.setCustomValidity(startMsg);

        const days = (startIso && endIso) ? diffPlainDays(startIso, endIso) : null;
        let endMsg = '';
        if (days !== null && days < minDays) {
            endMsg = endInput.dataset.rangeError || DEFAULT_RANGE_ERROR;
        } else if (!startIso && endIso && baseEndMin) {
            const cmpEndMin = comparePlainDates(endIso, baseEndMin);
            if (cmpEndMin !== null && cmpEndMin < 0) {
                endMsg = endInput.dataset.rangeError || DEFAULT_RANGE_ERROR;
            }
        }
        endInput.setCustomValidity(endMsg);

        const isRevealed = revealedForms.has(form);
        const startServerMsg = serverErrors.get(startInput) || '';
        const endServerMsg = serverErrors.get(endInput) || '';
        const startMissingMsg = (startInput.validity.valueMissing && (fromSubmit || dirtyFields.has(startInput)))
            ? (startInput.dataset.requiredError || DEFAULT_START_REQUIRED)
            : '';
        const endMissingMsg = (endInput.validity.valueMissing && (fromSubmit || dirtyFields.has(endInput)))
            ? (endInput.dataset.requiredError || DEFAULT_END_REQUIRED)
            : '';

        const effectiveStartMsg = isRevealed ? (startServerMsg || startMsg || startMissingMsg) : '';
        const effectiveEndMsg = isRevealed ? (endServerMsg || endMsg || endMissingMsg) : '';
        const isValid = startInput.validity.valid && endInput.validity.valid && !startServerMsg && !endServerMsg;

        startInput.setAttribute('aria-invalid', effectiveStartMsg ? 'true' : 'false');
        endInput.setAttribute('aria-invalid', effectiveEndMsg ? 'true' : 'false');
        linkError(startInput, Boolean(effectiveStartMsg));
        linkError(endInput, Boolean(effectiveEndMsg));

        const startErrorEl = startInput.dataset.error ? document.getElementById(startInput.dataset.error) : null;
        const endErrorEl = endInput.dataset.error ? document.getElementById(endInput.dataset.error) : null;

        if (startErrorEl && startErrorEl === endErrorEl) {
            const sharedMsg = effectiveStartMsg || effectiveEndMsg;
            startErrorEl.textContent = sharedMsg;
            startErrorEl.hidden = !sharedMsg;
        } else {
            if (startErrorEl) {
                startErrorEl.textContent = effectiveStartMsg;
                startErrorEl.hidden = !effectiveStartMsg;
            }
            if (endErrorEl) {
                endErrorEl.textContent = effectiveEndMsg;
                endErrorEl.hidden = !effectiveEndMsg;
            }
        }

        const announcement = effectiveStartMsg
            ? `${spokenLabel(startInput) ? `${spokenLabel(startInput)}: ` : ''}${effectiveStartMsg}`
            : (effectiveEndMsg ? `${spokenLabel(endInput) ? `${spokenLabel(endInput)}: ` : ''}${effectiveEndMsg}` : '');

        if (fromSubmit) {
            lastAnnouncedByForm.set(form, announcement);
        } else if (announce && isRevealed) {
            if (announcement && lastAnnouncedByForm.get(form) !== announcement) {
                const region = getAnnouncer();
                clearTimeout(announceTimer);
                region.textContent = '';
                announcedForm = form;
                lastAnnouncedByForm.set(form, announcement);
                announceTimer = window.setTimeout(() => { region.textContent = announcement; }, 500);
            }
        }

        if (!announcement) {
            lastAnnouncedByForm.delete(form);
            if (announcedForm === form && announcer) {
                clearTimeout(announceTimer);
                announcer.textContent = '';
                announcedForm = null;
            }
        }

        const state = {
            startInput,
            endInput,
            valid: isValid,
            revealed: isRevealed,
            start: startIso,
            end: endIso,
            days: (isValid && days !== null && days >= minDays) ? days : null,
            startError: effectiveStartMsg || null,
            endError: effectiveEndMsg || null,
            error: (effectiveStartMsg || effectiveEndMsg || startMsg || endMsg) || null,
        };

        form.dispatchEvent(new CustomEvent('date-range:change', { detail: state }));
        return state;
    }

    function syncAllRentalRanges() {
        document.querySelectorAll('form[data-rental-range]').forEach(form => syncRentalRange(form));
    }

    function isRangeInput(target) {
        return target instanceof HTMLInputElement
            && target.type === 'date'
            && (target.name === 'start' || target.name === 'end')
            && Boolean(target.form?.hasAttribute('data-rental-range'));
    }

    document.addEventListener('input', event => {
        if (!isRangeInput(event.target)) return;
        dirtyFields.add(event.target);
        syncRentalRange(event.target.form, { reveal: false, announce: false, editedField: event.target });
    }, true);

    document.addEventListener('change', event => {
        if (!isRangeInput(event.target)) return;
        dirtyFields.add(event.target);
        syncRentalRange(event.target.form, { reveal: true, announce: true, editedField: event.target });
    }, true);

    document.addEventListener('blur', event => {
        if (!isRangeInput(event.target) || !dirtyFields.has(event.target)) return;
        syncRentalRange(event.target.form, { reveal: true, announce: true });
    }, true);

    document.addEventListener('invalid', event => {
        if (!isRangeInput(event.target)) return;
        syncRentalRange(event.target.form, { reveal: true, fromSubmit: true });
    }, true);

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-rental-range')) return;
        const state = syncRentalRange(form, { reveal: true, fromSubmit: true });
        if (state && (!state.startInput.validity.valid || !state.endInput.validity.valid)) {
            event.preventDefault();
            const firstInvalid = !state.startInput.validity.valid ? state.startInput : state.endInput;
            firstInvalid.focus();
            firstInvalid.reportValidity();
        }
    }, true);

    document.addEventListener('reset', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-rental-range')) return;
        const pair = getRangePair(form);
        revealedForms.delete(form);
        lastAnnouncedByForm.delete(form);
        if (pair) {
            dirtyFields.delete(pair.startInput);
            dirtyFields.delete(pair.endInput);
            serverErrors.delete(pair.startInput);
            serverErrors.delete(pair.endInput);
        }
        window.setTimeout(() => syncRentalRange(form));
    }, true);

    document.addEventListener('page:visit', syncAllRentalRanges);
    window.addEventListener('pageshow', syncAllRentalRanges);
    syncAllRentalRanges();
})();
</script>
