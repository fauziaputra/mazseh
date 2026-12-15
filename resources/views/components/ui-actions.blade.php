{{-- Perilaku bersama semua layout. Letakkan sebelum <x-instant-navigation /> agar konfirmasi diperiksa lebih dulu. --}}
<script>
(function () {
    document.addEventListener('click', event => {
        const toggle = event.target.closest('[data-reveal]');
        if (!toggle) return;
        const field = document.getElementById(toggle.dataset.reveal);
        const isShown = field.type === 'password';
        field.type = isShown ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(isShown));
        toggle.title = isShown ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
    });

    // Klik di mana saja pada field tanggal/jam membuka kalender, bukan hanya di ikonnya
    document.addEventListener('click', event => {
        const field = event.target.closest('input:is([type=date],[type=time],[type=datetime-local],[type=month])');
        if (!field || field.disabled || field.readOnly || typeof field.showPicker !== 'function') return;
        if (field.type === 'date' && document.documentElement.classList.contains('has-datepicker')) return; // x-date-picker yang menangani
        try { field.showPicker(); } catch (error) { /* picker sudah terbuka atau tidak diizinkan */ }
    });

    document.addEventListener('submit', event => {
        const question = event.target.dataset.confirm;
        if (question && !window.confirm(question)) event.preventDefault();
    });

    // Progressive fallback ringan untuk browser lama yang belum mendukung Popover API
    if (!Object.hasOwn(HTMLElement.prototype, 'popover')) {
        document.addEventListener('click', event => {
            const trigger = event.target.closest('[popovertarget]');
            if (trigger) {
                const panel = document.getElementById(trigger.getAttribute('popovertarget'));
                if (panel) panel.classList.toggle(':popover-open');
                return;
            }
            if (!event.target.closest('[popover]')) {
                document.querySelectorAll('[popover].\\:popover-open').forEach(el => el.classList.remove(':popover-open'));
            }
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                document.querySelectorAll('[popover].\\:popover-open').forEach(el => el.classList.remove(':popover-open'));
            }
        });
    }
})();
</script>
