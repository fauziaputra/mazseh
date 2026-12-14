<x-auth-shell
    title="Simpan Kode Pemulihan 2FA | MAZSEH"
    heading="Simpan 8 kode pemulihan"
    intro="Gunakan salah satu kode ini apabila ponsel atau aplikasi Authenticator Anda hilang."
    :tabs="false"
>
    <div class="notice warning error-summary" role="alert" style="align-items:flex-start;">
        <x-icon name="shield" />
        <div>
            <strong>Hanya ditampilkan satu kali</strong>
            <p class="small" style="color:inherit; margin-top:4px;">
                Simpan ke-8 kode pemulihan ini di pengelola kata sandi atau tempat aman. Setiap kode hanya dapat dipakai satu kali.
            </p>
        </div>
    </div>

    <div id="recovery-codes-grid" style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:10px; margin-bottom:20px;">
        @foreach($recoveryCodes as $code)
            <div style="padding:10px 12px; background:var(--muted, #f8fafc); border:1px solid var(--line); border-radius:8px; text-align:center;">
                <code style="font-size:15px; font-weight:700; letter-spacing:0.08em;">{{ $code }}</code>
            </div>
        @endforeach
    </div>

    <button type="button" id="btn-copy-recovery-codes" class="btn btn-outline wfull" style="margin-bottom:12px;">
        <x-icon name="copy" />
        <span>Salin Semua Kode</span>
    </button>

    <a href="{{ $dashboardUrl }}" class="btn btn-primary wfull" data-full-load>Saya Sudah Menyimpan, Lanjut ke Dashboard</a>

    @push('scripts')
    <script>
        (function () {
            const btn = document.getElementById('btn-copy-recovery-codes');
            const grid = document.getElementById('recovery-codes-grid');
            if (!btn || !grid) return;

            async function copyText(text) {
                if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(text);
                    return true;
                }

                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.top = '-9999px';
                textarea.style.left = '-9999px';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.focus();
                textarea.select();
                textarea.setSelectionRange(0, textarea.value.length);

                let copied = false;
                try {
                    copied = document.execCommand('copy');
                } finally {
                    document.body.removeChild(textarea);
                }

                return copied;
            }

            btn.addEventListener('click', async () => {
                const codes = [...grid.querySelectorAll('code')].map(el => el.textContent.trim()).join('\n');
                try {
                    const ok = await copyText(codes);
                    const label = btn.querySelector('span');
                    if (ok && label) {
                        const original = label.textContent;
                        label.textContent = 'Semua Kode Tersalin';
                        window.setTimeout(() => { label.textContent = original; }, 2000);
                    }
                } catch (_) {}
            });
        })();
    </script>
    @endpush
</x-auth-shell>
