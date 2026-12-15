{{--
    Interaksi grafik dashboard staf tanpa library tambahan.
    - [data-chart]: kolom .chart-column dengan data-title & data-detail mendapat tooltip saat hover/fokus,
      dan bisa dipindah dengan tombol panah, Home, End (roving tabindex).
    - [data-chart-ranges="id-grafik"]: tombol data-range memilih N hari terakhir lalu menskala ulang batang
      berdasarkan data-value; teks [data-chart-total|average|peak|start|range-label] di panel ikut diperbarui.
    - [data-status-chart]: elemen ber-data-status yang sama saling disorot saat hover/fokus.
--}}
@push('scripts')
<script>
    (function () {
        const rupiah = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
        const formatRupiah = value => 'Rp' + rupiah.format(Math.round(value));
        const visibleColumns = chart => [...chart.querySelectorAll('.chart-column:not([hidden])')];

        document.querySelectorAll('[data-chart]').forEach(chart => {
            const tooltip = document.createElement('span');
            tooltip.className = 'chart-tooltip';
            tooltip.setAttribute('aria-hidden', 'true');
            chart.appendChild(tooltip);

            function show(column) {
                chart.querySelectorAll('.chart-column.is-active').forEach(item => item.classList.remove('is-active'));
                column.classList.add('is-active');
                chart.classList.add('has-active');

                const title = document.createElement('strong');
                title.textContent = column.dataset.title || '';
                const detail = document.createElement('span');
                detail.textContent = column.dataset.detail || '';
                tooltip.replaceChildren(title, detail);
                tooltip.classList.add('is-visible');

                const bar = column.querySelector('.chart-bar');
                const half = tooltip.offsetWidth / 2;
                const center = column.offsetLeft + column.offsetWidth / 2;
                tooltip.style.left = Math.min(Math.max(center, half), chart.clientWidth - half) + 'px';
                tooltip.style.top = (bar ? bar.offsetTop : column.offsetTop) + 'px';
            }

            function hide() {
                chart.classList.remove('has-active');
                tooltip.classList.remove('is-visible');
                chart.querySelectorAll('.chart-column.is-active').forEach(item => item.classList.remove('is-active'));
            }

            chart.addEventListener('pointerover', event => {
                const column = event.target.closest('.chart-column');
                if (column) show(column);
            });
            chart.addEventListener('pointerleave', () => {
                if (!chart.contains(document.activeElement)) hide();
            });
            chart.addEventListener('focusin', event => {
                const column = event.target.closest('.chart-column');
                if (column) show(column);
            });
            chart.addEventListener('focusout', event => {
                if (!chart.contains(event.relatedTarget)) hide();
            });
            chart.addEventListener('keydown', event => {
                const columns = visibleColumns(chart);
                const current = columns.indexOf(document.activeElement);
                if (current === -1) return;

                const targets = { ArrowLeft: current - 1, ArrowRight: current + 1, Home: 0, End: columns.length - 1 };
                if (!(event.key in targets)) return;
                event.preventDefault();

                const next = columns[Math.min(Math.max(targets[event.key], 0), columns.length - 1)];
                columns.forEach(column => column.tabIndex = column === next ? 0 : -1);
                next.focus();
            });
        });

        document.querySelectorAll('[data-chart-ranges]').forEach(group => {
            const chart = document.getElementById(group.dataset.chartRanges);
            const panel = group.closest('.panel');
            if (!chart || !panel) return;

            const setText = (selector, text) => {
                const element = panel.querySelector(selector);
                if (element) element.textContent = text;
            };

            group.addEventListener('click', event => {
                const button = event.target.closest('button[data-range]');
                if (!button) return;

                const days = Number(button.dataset.range);
                const columns = [...chart.querySelectorAll('.chart-column')];
                const visible = columns.slice(-days);
                const values = visible.map(column => Number(column.dataset.value) || 0);
                const max = Math.max(1, ...values);
                const total = values.reduce((sum, value) => sum + value, 0);

                columns.forEach(column => {
                    column.hidden = !visible.includes(column);
                    column.tabIndex = column === visible[visible.length - 1] ? 0 : -1;
                });
                visible.forEach((column, index) => {
                    column.querySelector('.chart-bar').style.height = Math.max(2, Math.round(values[index] / max * 100)) + '%';
                });

                chart.style.setProperty('--cols', days);
                chart.classList.toggle('is-dense', days > 14);
                group.querySelectorAll('button[data-range]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));

                setText('[data-chart-range-label]', days);
                setText('[data-chart-total]', formatRupiah(total));
                setText('[data-chart-average]', formatRupiah(total / days));
                setText('[data-chart-peak]', formatRupiah(Math.max(...values)));
                setText('[data-chart-start]', (visible[0].dataset.title || '').replace(' (hari ini)', ''));
            });
        });

        document.querySelectorAll('[data-status-chart]').forEach(panel => {
            const items = [...panel.querySelectorAll('[data-status]')];

            function highlight(status) {
                items.forEach(item => {
                    item.classList.toggle('is-highlight', status !== null && item.dataset.status === status);
                    item.classList.toggle('is-dim', status !== null && item.dataset.status !== status);
                });
            }

            items.forEach(item => {
                item.addEventListener('pointerenter', () => highlight(item.dataset.status));
                item.addEventListener('focus', () => highlight(item.dataset.status));
                item.addEventListener('pointerleave', () => highlight(null));
                item.addEventListener('blur', () => highlight(null));
            });
        });
    })();
</script>
@endpush
