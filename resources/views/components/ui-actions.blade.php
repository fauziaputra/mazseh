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

    document.addEventListener('submit', event => {
        const question = event.target.dataset.confirm;
        if (question && !window.confirm(question)) event.preventDefault();
    });
})();
</script>
