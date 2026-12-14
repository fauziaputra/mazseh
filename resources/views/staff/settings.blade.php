<x-layouts.staff title="Pengaturan" heading="Pengaturan">
    <div class="page-title">
        <div>
            <h1>Pengaturan akun</h1>
            <p>Kelola profil, kata sandi, dan sesi login akun {{ strtolower($user->role_label) }} Anda.</p>
        </div>
    </div>

    <div class="two-col">
        <div>
            <section class="panel">
                <div class="panel-title"><h2>Profil</h2></div>
                <form action="{{ route('staff.settings.profile') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="form-grid">
                        <div class="field">
                            <label for="name">Nama lengkap *</label>
                            <input id="name" name="name" type="text" maxlength="80" required autocomplete="name" value="{{ old('name', $user->name) }}">
                            @error('name')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label for="phone">Nomor telepon</label>
                            <input id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" value="{{ old('phone', $user->phone) }}">
                        </div>
                        <div class="field full">
                            <label for="email">Email *</label>
                            <input id="email" name="email" type="email" maxlength="255" required autocomplete="email" value="{{ old('email', $user->email) }}">
                            @error('email')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="button-row"><button type="submit" class="btn btn-primary">Simpan profil</button></div>
                </form>
            </section>

            <section class="panel">
                <div class="panel-title">
                    <div>
                        <h2>Kata sandi</h2>
                        <p>Minimal 8 karakter dengan huruf besar, huruf kecil, dan angka. Sesi di perangkat lain akan dikeluarkan.</p>
                    </div>
                </div>
                <form action="{{ route('staff.settings.password') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="field">
                        <label for="current_password">Kata sandi saat ini *</label>
                        <div class="password-field">
                            <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
                            <x-password-toggle for="current_password" />
                        </div>
                        @error('current_password', 'password')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="form-grid">
                        <div class="field">
                            <label for="password">Kata sandi baru *</label>
                            <div class="password-field">
                                <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
                                <x-password-toggle for="password" />
                            </div>
                            @error('password', 'password')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Ulangi kata sandi baru *</label>
                            <div class="password-field">
                                <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" required autocomplete="new-password">
                                <x-password-toggle for="password_confirmation" />
                            </div>
                        </div>
                    </div>
                    <div class="button-row"><button type="submit" class="btn btn-dark"><x-icon name="key" /><span>Ganti kata sandi</span></button></div>
                </form>
            </section>

            <section class="panel" id="two-factor-settings">
                <div class="panel-title">
                    <div>
                        <h2>Autentikasi Dua Faktor (2FA TOTP)</h2>
                        <p>Wajib aktif untuk akun {{ strtolower($user->role_label) }} menggunakan Google Authenticator atau Authy.</p>
                    </div>
                    @if($user->hasConfirmedTotp())
                        <span class="badge green"><x-icon name="shield" />Aktif</span>
                    @else
                        <span class="badge amber"><x-icon name="shield" />Belum aktif</span>
                    @endif
                </div>

                @if($user->hasConfirmedTotp())
                    <p class="small muted">
                        Diaktifkan pada <strong>{{ $user->two_factor_confirmed_at?->translatedFormat('d M Y, H:i') }}</strong>
                        &bull; Sisa kode pemulihan: <strong>{{ $remainingRecoveryCodes }} dari 8 tersisa</strong>.
                    </p>

                    @if(is_array($freshRecoveryCodes) && $freshRecoveryCodes !== [])
                        <div class="notice warning spaced" role="alert" style="align-items:flex-start;">
                            <x-icon name="shield" />
                            <div class="grow">
                                <strong>Simpan 8 kode pemulihan baru ini sekarang (hanya tampil satu kali)</strong>
                                <div id="staff-fresh-recovery-grid" style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:8px; margin-top:10px;">
                                    @foreach($freshRecoveryCodes as $recoveryCode)
                                        <div style="padding:8px 10px; background:#fff; border:1px solid var(--line); border-radius:6px; text-align:center;">
                                            <code style="font-size:14px; font-weight:700; letter-spacing:0.08em;">{{ $recoveryCode }}</code>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" id="btn-copy-staff-recovery" class="btn btn-outline btn-small" style="margin-top:10px;">
                                    <x-icon name="copy" />
                                    <span>Salin Semua Kode</span>
                                </button>
                            </div>
                        </div>
                    @endif

                    <hr class="rule">

                    <h3>Buat Ulang 8 Kode Pemulihan</h3>
                    <p class="small muted" style="margin-top:4px;">Seluruh kode pemulihan lama akan hangus dan diganti dengan 8 kode baru.</p>
                    <form action="{{ route('staff.settings.two-factor.recovery-codes') }}" method="POST" class="spaced">
                        @csrf
                        <div class="field">
                            <label for="current_password_recovery">Konfirmasi kata sandi saat ini *</label>
                            <div class="password-field">
                                <input id="current_password_recovery" name="current_password_recovery" type="password" required autocomplete="current-password">
                                <x-password-toggle for="current_password_recovery" />
                            </div>
                            @error('current_password_recovery', 'twoFactorRecovery')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="button-row">
                            <button type="submit" class="btn btn-outline"><x-icon name="key" /><span>Buat Ulang 8 Kode Pemulihan</span></button>
                        </div>
                    </form>

                    <hr class="rule">

                    <h3>Ganti Perangkat Authenticator</h3>
                    @if($rotationQrSvg && $rotationSecret)
                        <p class="small muted" style="margin-top:4px;">Pindai QR Code baru ini di perangkat baru Anda, lalu masukkan 6 digit kodenya untuk menyelesaikan pergantian.</p>
                        <div style="display:flex; flex-direction:column; align-items:flex-start; gap:12px; margin-top:14px;">
                            <div style="padding:12px; background:#fff; border:1px solid var(--line); border-radius:10px;">
                                {!! $rotationQrSvg !!}
                            </div>
                            <p class="small muted">Setup Key manual: <code>{{ $rotationSecret }}</code></p>
                        </div>
                        <form action="{{ route('staff.settings.two-factor.rotate.confirm') }}" method="POST" class="spaced">
                            @csrf
                            <div class="field">
                                <label for="new_totp_code">Kode 6 digit dari perangkat Authenticator baru *</label>
                                <input id="new_totp_code" name="new_totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required placeholder="000000">
                                @error('new_totp_code', 'twoFactorRotate')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <div class="button-row">
                                <button type="submit" class="btn btn-primary"><x-icon name="shield" /><span>Konfirmasi Perangkat Baru</span></button>
                            </div>
                        </form>
                    @else
                        <p class="small muted" style="margin-top:4px;">Verifikasi kata sandi saat ini dan 1 kode TOTP aktif untuk memindahkan Authenticator ke perangkat baru. Sesi perangkat lain akan dikeluarkan.</p>
                        <form action="{{ route('staff.settings.two-factor.rotate.start') }}" method="POST" class="spaced">
                            @csrf
                            <div class="form-grid">
                                <div class="field">
                                    <label for="current_password_rotate">Kata sandi saat ini *</label>
                                    <div class="password-field">
                                        <input id="current_password_rotate" name="current_password_rotate" type="password" required autocomplete="current-password">
                                        <x-password-toggle for="current_password_rotate" />
                                    </div>
                                    @error('current_password_rotate', 'twoFactorRotate')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="field">
                                    <label for="current_totp_code">Kode 6 digit Authenticator aktif *</label>
                                    <input id="current_totp_code" name="current_totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required placeholder="000000">
                                    @error('current_totp_code', 'twoFactorRotate')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="button-row">
                                <button type="submit" class="btn btn-dark"><x-icon name="shield" /><span>Mulai Ganti Authenticator</span></button>
                            </div>
                        </form>
                    @endif
                @else
                    <p class="small spaced">
                        2FA TOTP belum dikonfirmasi pada akun ini. Keluar dan masuk kembali untuk menyelesaikan aktivasi wajib Authenticator.
                    </p>
                @endif
            </section>
        </div>

        @if(is_array($freshRecoveryCodes) && $freshRecoveryCodes !== [])
            @push('scripts')
            <script>
                (function () {
                    const btn = document.getElementById('btn-copy-staff-recovery');
                    const grid = document.getElementById('staff-fresh-recovery-grid');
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
        @endif

        <aside>
            <section class="panel">
                <h3>Sesi login</h3>
                @if($otherSessionCount === null)
                    <p class="small spaced">Daftar sesi hanya tersedia bila sesi disimpan di database.</p>
                @else
                    <p class="small spaced">
                        Akun ini aktif di <strong>{{ $otherSessionCount }}</strong> perangkat lain selain perangkat ini. Mengeluarkan perangkat lain juga mencabut perangkat tepercaya 2FA pada perangkat tersebut.
                    </p>
                    <form action="{{ route('staff.settings.sessions') }}" method="POST" class="spaced">
                        @csrf
                        @method('DELETE')
                        <div class="field">
                            <label for="current_password_sessions">Konfirmasi kata sandi *</label>
                            <div class="password-field">
                                <input id="current_password_sessions" name="current_password_sessions" type="password" required autocomplete="current-password">
                                <x-password-toggle for="current_password_sessions" />
                            </div>
                            @error('current_password_sessions', 'sessions')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn btn-outline wfull" @disabled($otherSessionCount === 0)>
                            <x-icon name="logout" />
                            <span>Keluarkan perangkat lain</span>
                        </button>
                    </form>
                @endif
            </section>

            <section class="panel">
                <h3>Aktivitas terakhir Anda</h3>
                @forelse($activities as $activity)
                    <div class="notification-item">
                        <strong>{{ $activity->keterangan }}</strong>
                        <span>{{ $activity->waktu_kejadian?->translatedFormat('d M Y, H:i') }} &bull; IP {{ $activity->ip_address ?? '-' }}</span>
                    </div>
                @empty
                    <p class="small spaced">Belum ada aktivitas tercatat.</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-layouts.staff>
