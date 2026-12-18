@push('scripts')
<script>
    (function () {
        const form = document.querySelector('[data-schedule-check]');
        if (!form) return;

        const button = form.querySelector('button[type="submit"]');
        const notice = form.querySelector('[data-schedule-notice]');
        const page = form.closest('main');
        const buttonLabel = button.textContent.trim();
        const fields = () => new URLSearchParams(new FormData(form)).toString();
        let currentFields = fields();
        let pending = null;
        let checkTimer;

        function showNotice(className, message) {
            notice.className = className;
            notice.textContent = message;
            notice.hidden = false;
        }

        function invalidateResult() {
            page.querySelectorAll('[data-schedule-hide]').forEach(element => { element.hidden = true; });
            page.querySelectorAll('[data-schedule-clear]').forEach(element => { element.textContent = '–'; });
            page.querySelectorAll('[data-schedule-blocked]').forEach(element => {
                element.hidden = false;
                element.textContent = 'Periksa Jadwal Dulu';
            });
        }

        function setLoading(loading) {
            button.disabled = loading;
            button.textContent = loading ? 'Memeriksa jadwal…' : buttonLabel;
        }

        function handleEdit(event) {
            const updatedFields = fields();
            if (updatedFields === currentFields) return;

            currentFields = updatedFields;
            clearTimeout(checkTimer);
            pending?.abort();
            pending = null;
            setLoading(false);
            invalidateResult();

            const dateEdited = ['start', 'end'].includes(event?.target.name);
            if (dateEdited && form.matches(':valid')) {
                showNotice('notice', 'Jadwal berubah. Ketersediaan akan diperiksa otomatis.');
                checkTimer = setTimeout(() => {
                    if (form.isConnected && !page.inert && form.matches(':valid')) form.requestSubmit(button);
                }, 350);
            } else if (dateEdited) {
                showNotice('notice', 'Lengkapi rentang tanggal yang valid untuk memeriksa jadwal.');
            } else {
                showNotice('notice', 'Pilihan berubah. Periksa jadwal untuk melihat hasil terbaru.');
            }
        }

        form.addEventListener('input', handleEdit);
        form.addEventListener('change', handleEdit);

        form.addEventListener('submit', async event => {
            if (event.defaultPrevented) return;
            event.preventDefault();
            if (pending) return;

            clearTimeout(checkTimer);
            currentFields = fields();
            const url = new URL(form.action);
            url.search = currentFields;
            const pageUrl = location.href;
            const request = new AbortController();
            pending = request;
            invalidateResult();
            setLoading(true);
            showNotice('notice', 'Sedang memeriksa ketersediaan mobil…');

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'text/html' },
                    cache: 'no-store',
                    signal: request.signal,
                });
                if (!response.ok) throw new Error('Pengecekan jadwal gagal');

                const nextPage = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (!form.isConnected || pending !== request || location.href !== pageUrl) return;
                if (fields() !== currentFields) {
                    handleEdit();
                    return;
                }

                const nextNotice = nextPage.getElementById(notice.id);
                const updates = [...page.querySelectorAll('[data-schedule-update]')];
                const replacements = updates.map(element => nextPage.getElementById(element.id));
                if (!nextNotice || replacements.some(element => !element)) {
                    throw new Error('Hasil pengecekan tidak lengkap');
                }

                updates.forEach((element, index) => element.replaceWith(replacements[index]));

                if (nextNotice.hidden) {
                    const results = page.querySelector('#catalog-results');
                    const error = results.querySelector('[data-schedule-error]');
                    const available = results.querySelectorAll('[data-schedule-available]').length;
                    if (error) {
                        showNotice('notice error', error.textContent.trim());
                    } else {
                        showNotice(available ? 'notice success' : 'notice warning', available
                            ? `${available} mobil tersedia pada jadwal yang dipilih.`
                            : 'Tidak ada mobil yang tersedia untuk jadwal dan filter ini.');
                    }
                } else {
                    notice.className = nextNotice.className;
                    notice.replaceChildren(...nextNotice.childNodes);
                    notice.hidden = false;
                }

                document.dispatchEvent(new CustomEvent('page:query-updated', { detail: url.href }));
            } catch {
                if (form.isConnected && pending === request && location.href === pageUrl) {
                    showNotice('notice error', 'Jadwal belum bisa diperiksa. Coba lagi.');
                }
            } finally {
                if (pending === request) {
                    pending = null;
                    setLoading(false);
                }
            }
        });
    })();
</script>
@endpush
