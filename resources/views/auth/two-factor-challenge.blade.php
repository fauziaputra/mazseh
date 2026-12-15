@php
    $isEmailOtp = $mode === 'email_otp';
    $initialUseRecovery = old('use_recovery') === '1' || $errors->has('recovery_code');
@endphp

<x-auth-shell
    :title="$isEmailOtp ? 'Verifikasi OTP Email | MAZSEH' : 'Verifikasi Authenticator (2FA) | MAZSEH'"
    :heading="$isEmailOtp ? 'Verifikasi OTP Email' : 'Verifikasi Authenticator (TOTP)'"
    :intro="$isEmailOtp
        ? 'Masukkan kode 6 digit yang kami kirim ke ' . $maskedEmail . ' (berlaku 5 menit).'
        : 'Masukkan kode 6 digit dari aplikasi Google Authenticator / Authy atau gunakan kode pemulihan.'"
    :tabs="false"
>
    @if(session('status'))
        <div class="notice success error-summary" role="status">
            <x-icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if(! empty($demoCodePreview))
        <div class="notice warning error-summary" style="margin-bottom:16px; align-items:flex-start;" role="note">
            <x-icon name="spark" />
            <div class="grow">
                <strong>Mode Evaluasi Akun Demo</strong>
                <p class="small" style="color:inherit; margin-top:4px;">
                    Kode {{ $isEmailOtp ? 'OTP Email' : 'Authenticator (TOTP)' }} aktif:
                    <code style="font-size:15px; font-weight:700; letter-spacing:0.12em;">{{ $demoCodePreview }}</code>
                </p>
                <div class="inline-actions" style="margin-top:8px;">
                    <button
                        type="button"
                        id="btn-fill-demo-2fa"
                        class="btn btn-dark btn-small"
                        data-demo-code="{{ $demoCodePreview }}"
                    >Isi Kode Otomatis</button>
                </div>
                <p class="tiny" style="color:inherit; opacity:0.85; margin-top:6px;">
                    Khusus akun demo evaluasi. Akun baru yang didaftarkan tetap menjalankan 2FA penuh.
                </p>
            </div>
        </div>
    @endif

    @if($isEmailOtp)
        @if($devOtpPreview)
            <div class="notice error-summary" style="margin-bottom:16px;">
                <x-icon name="info" />
                <span><strong>Mode Dev Lokal (MAIL_MAILER=log):</strong> Kode OTP uji Anda adalah <code>{{ $devOtpPreview }}</code></span>
            </div>
        @endif

        <form action="{{ route('two-factor.challenge.verify') }}" method="POST">
            @csrf
            <div class="field">
                <label for="otp-code">Kode OTP 6 digit</label>
                <div class="auth-input">
                    <input
                        id="otp-code"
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
                <p class="hint">Maksimal 5 kali percobaan. Setelah terverifikasi, browser ini diingat otomatis selama {{ $trustedDeviceHours }} jam.</p>
            </div>

            <button type="submit" class="btn btn-primary wfull">Verifikasi &amp; Masuk</button>
        </form>

        <form action="{{ route('two-factor.resend') }}" method="POST" style="margin-top:12px;">
            @csrf
            <button type="submit" class="btn btn-outline wfull">Kirim Ulang Kode OTP</button>
        </form>

        @if($cooldownSeconds > 0)
            <p class="small muted text-center" style="margin-top:12px;" id="otp-cooldown-wrap">
                Belum menerima email? Anda dapat mengirim ulang dalam <strong id="otp-cooldown">{{ $cooldownSeconds }}</strong> detik.
            </p>
        @else
            <p class="small muted text-center" style="margin-top:12px;">
                Belum menerima email? Klik tombol di atas untuk meminta kode OTP baru.
            </p>
        @endif
    @else
        <div class="inline-actions" style="margin-bottom:16px; gap:8px;" role="tablist" aria-label="Pilih metode verifikasi 2FA">
            <button
                type="button"
                id="tab-totp-btn"
                class="btn {{ ! $initialUseRecovery ? 'btn-dark' : 'btn-outline' }} btn-small grow"
                role="tab"
                aria-selected="{{ ! $initialUseRecovery ? 'true' : 'false' }}"
            >Kode 6 Digit</button>
            <button
                type="button"
                id="tab-recovery-btn"
                class="btn {{ $initialUseRecovery ? 'btn-dark' : 'btn-outline' }} btn-small grow"
                role="tab"
                aria-selected="{{ $initialUseRecovery ? 'true' : 'false' }}"
            >Kode Pemulihan</button>
        </div>

        <form action="{{ route('two-factor.challenge.verify') }}" method="POST" id="totp-verify-form">
            @csrf
            <input type="hidden" name="use_recovery" id="use-recovery-input" value="{{ $initialUseRecovery ? '1' : '0' }}">

            <div class="field" id="totp-code-group" @if($initialUseRecovery) hidden @endif>
                <label for="totp-code">Kode 6 digit Authenticator</label>
                <div class="auth-input">
                    <input
                        id="totp-code"
                        name="code"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        placeholder="000000"
                        value="{{ old('code') }}"
                        style="letter-spacing:0.3em; font-weight:700; text-align:center;"
                        @if(! $initialUseRecovery) required autofocus @endif
                        @if($errors->has('code')) aria-invalid="true" @endif
                    >
                </div>
                @error('code')<p class="field-error">{{ $message }}</p>@enderror
                <p class="hint">Buka Google Authenticator atau Authy lalu masukkan 6 digit terbaru. Browser ini diingat otomatis selama {{ $trustedDeviceHours }} jam (1 shift).</p>
            </div>

            <div class="field" id="recovery-code-group" @if(! $initialUseRecovery) hidden @endif>
                <label for="recovery-code">Kode pemulihan (Recovery Code)</label>
                <div class="auth-input">
                    <input
                        id="recovery-code"
                        name="recovery_code"
                        type="text"
                        autocomplete="off"
                        autocapitalize="characters"
                        maxlength="16"
                        placeholder="ABCD-EFGH"
                        value="{{ old('recovery_code') }}"
                        style="letter-spacing:0.15em; font-weight:700; text-align:center; text-transform:uppercase;"
                        @if($initialUseRecovery) required autofocus @endif
                        @if($errors->has('recovery_code')) aria-invalid="true" @endif
                    >
                </div>
                @error('recovery_code')<p class="field-error">{{ $message }}</p>@enderror
                <p class="hint">Setiap kode pemulihan hanya dapat digunakan satu kali.</p>
            </div>

            <button type="submit" class="btn btn-primary wfull">Verifikasi &amp; Masuk</button>
        </form>
    @endif

    <form action="{{ route('two-factor.cancel') }}" method="POST" style="margin-top:16px; text-align:center;">
        @csrf
        <button type="submit" class="btn btn-ghost">Batal &amp; Kembali ke Login</button>
    </form>

    @push('scripts')
    <script>
        (function () {
            const counter = document.getElementById('otp-cooldown');
            const wrap = document.getElementById('otp-cooldown-wrap');
            if (counter && wrap) {
                let remaining = Number.parseInt(counter.textContent || '0', 10);
                if (Number.isFinite(remaining) && remaining > 0) {
                    const timer = window.setInterval(() => {
                        remaining -= 1;
                        if (remaining <= 0) {
                            window.clearInterval(timer);
                            wrap.textContent = 'Belum menerima email? Klik tombol di atas untuk meminta kode OTP baru.';
                            return;
                        }
                        counter.textContent = String(remaining);
                    }, 1000);
                    window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
                }
            }

            const tabTotp = document.getElementById('tab-totp-btn');
            const tabRecovery = document.getElementById('tab-recovery-btn');
            const useRecoveryInput = document.getElementById('use-recovery-input');
            const totpGroup = document.getElementById('totp-code-group');
            const recoveryGroup = document.getElementById('recovery-code-group');
            const totpInput = document.getElementById('totp-code');
            const recoveryInput = document.getElementById('recovery-code');

            if (tabTotp && tabRecovery && useRecoveryInput && totpGroup && recoveryGroup && totpInput && recoveryInput) {
                function setRecoveryMode(isRecovery) {
                    useRecoveryInput.value = isRecovery ? '1' : '0';
                    totpGroup.hidden = isRecovery;
                    recoveryGroup.hidden = !isRecovery;
                    totpInput.required = !isRecovery;
                    recoveryInput.required = isRecovery;

                    tabTotp.classList.toggle('btn-dark', !isRecovery);
                    tabTotp.classList.toggle('btn-outline', isRecovery);
                    tabTotp.setAttribute('aria-selected', String(!isRecovery));

                    tabRecovery.classList.toggle('btn-dark', isRecovery);
                    tabRecovery.classList.toggle('btn-outline', !isRecovery);
                    tabRecovery.setAttribute('aria-selected', String(isRecovery));

                    (isRecovery ? recoveryInput : totpInput).focus();
                }

                tabTotp.addEventListener('click', () => setRecoveryMode(false));
                tabRecovery.addEventListener('click', () => setRecoveryMode(true));

                const fillDemoBtn = document.getElementById('btn-fill-demo-2fa');
                if (fillDemoBtn) {
                    fillDemoBtn.addEventListener('click', () => {
                        setRecoveryMode(false);
                        totpInput.value = fillDemoBtn.dataset.demoCode || '';
                        totpInput.focus();
                    });
                }
            } else {
                const fillDemoBtn = document.getElementById('btn-fill-demo-2fa');
                const otpInput = document.getElementById('otp-code');
                if (fillDemoBtn && otpInput) {
                    fillDemoBtn.addEventListener('click', () => {
                        otpInput.value = fillDemoBtn.dataset.demoCode || '';
                        otpInput.focus();
                    });
                }
            }
        })();
    </script>
    @endpush
</x-auth-shell>
