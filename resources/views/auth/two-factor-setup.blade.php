<x-auth-shell
    title="Wajib Aktivasi Authenticator (2FA) | MAZSEH"
    heading="Wajib aktivasi Authenticator"
    intro="Akun staf ({{ $user->role_label }}) wajib mengaktifkan 2FA TOTP sebelum membuka panel internal MAZSEH."
    :tabs="false"
>
    <div style="margin-bottom:20px;">
        <p class="small strong" style="color:var(--ink); margin-bottom:10px;">1. Pindai QR Code dengan Google Authenticator atau Authy</p>
        <div style="display:flex; justify-content:center; padding:16px; background:#fff; border:1px solid var(--line); border-radius:12px;">
            {!! $qrCodeSvg !!}
        </div>
    </div>

    <div style="margin-bottom:20px; padding:12px 14px; background:var(--muted, #f8fafc); border:1px solid var(--line); border-radius:10px;">
        <p class="tiny muted" style="margin-bottom:6px;">Atau masukkan Setup Key manual (Base32):</p>
        <div class="inline-actions" style="justify-content:space-between; gap:8px;">
            <code id="totp-setup-secret" style="font-size:13px; font-weight:700; word-break:break-all;">{{ $secret }}</code>
            <button type="button" id="btn-copy-setup-secret" class="btn btn-outline btn-small" style="flex:none;">
                <x-icon name="copy" />
                <span>Salin</span>
            </button>
        </div>
    </div>

    <form action="{{ route('two-factor.setup.confirm') }}" method="POST">
        @csrf
        <div class="field">
            <label for="setup-totp-code">2. Masukkan kode 6 digit pertama dari Authenticator</label>
            <div class="auth-input">
                <input
                    id="setup-totp-code"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    required
                    autofocus
                    placeholder="000000"
                    value="{{ old('code') }}"
                    style="letter-spacing:0.3em; font-weight:700; text-align:center;"
                    @if($errors->has('code')) aria-invalid="true" @endif
                >
            </div>
            @error('code')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="btn btn-primary wfull">Konfirmasi &amp; Aktifkan 2FA</button>
    </form>

    <form action="{{ route('two-factor.cancel') }}" method="POST" style="margin-top:14px; text-align:center;">
        @csrf
        <button type="submit" class="btn btn-ghost">Batal &amp; Kembali ke Login</button>
    </form>

    @push('scripts')
    <script>
        (function () {
            const btn = document.getElementById('btn-copy-setup-secret');
            const secretEl = document.getElementById('totp-setup-secret');
            if (!btn || !secretEl) return;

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
                try {
                    const ok = await copyText(secretEl.textContent.trim());
                    const label = btn.querySelector('span');
                    if (ok && label) {
                        const original = label.textContent;
                        label.textContent = 'Tersalin';
                        window.setTimeout(() => { label.textContent = original; }, 2000);
                    }
                } catch (_) {}
            });
        })();
    </script>
    @endpush
</x-auth-shell>
