<x-layouts.app :title="'Pembayaran Pesanan ' . $transaksi->kode_booking . ' | MAZSEH'">
    @php
        $car = $transaksi->mobil;
        $totalAmount = (float) $transaksi->total_harga;
        $payment = $transaksi->pembayaran;
        $paidAmount = $payment?->amount_received ?? 0;
        $isPaid = (bool) $payment?->isPaid();
        $isAwaitingVerification = (bool) $payment?->isAwaitingVerification();
        $isRejected = (bool) $payment?->isRejected();
        $isCancelled = $transaksi->status_pesanan === 'dibatalkan';
        $remainingAmount = max(0, $totalAmount - $paidAmount);
        $formattedRemaining = 'Rp'.number_format($remainingAmount, 0, ',', '.');
        $selectedMethod = old('metode_pembayaran', 'Transfer bank');
        $exactAmountRaw = (string) (int) round($remainingAmount);
        $paymentExpiryHours = (int) config('mazseh.payment_expiry_hours', 12);
    @endphp

    <div class="container">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <a href="{{ route('orders.index') }}">Pesanan Saya</a>
                <x-icon name="chevron" />
                <a href="{{ route('orders.show', $transaksi->id_transaksi) }}">{{ $transaksi->kode_booking }}</a>
                <x-icon name="chevron" />
                <span>Pembayaran</span>
            </div>
            <div class="page-title">
                <h1>Pembayaran pesanan {{ $transaksi->kode_booking }}</h1>
                <p>Selesaikan pembayaran untuk mengonfirmasi jadwal sewa armada Anda.</p>
            </div>
        </div>

        <div class="two-col section-small">
            <div class="panel">
                <h2 style="font-size:24px; margin-bottom:6px;">{{ ($isPaid || $isAwaitingVerification || $isCancelled) ? 'Status pembayaran' : 'Pilih metode pembayaran' }}</h2>
                <p class="panel-subtitle">{{ $car->merk_model }} &bull; {{ $transaksi->tanggal_mulai->translatedFormat('d M Y') }} s/d {{ $transaksi->tanggal_selesai->translatedFormat('d M Y') }} ({{ $transaksi->duration_days }} hari)</p>

                @if($isPaid)
                    <div class="notice success" style="margin-top:20px;">
                        <x-icon name="check" />
                        <span>Pembayaran untuk pesanan ini telah <strong>LUNAS</strong>. Silakan periksa detail pesanan atau cetak kuitansi resmi Anda.</span>
                    </div>
                    <div class="inline-actions" style="margin-top:24px;">
                        <a href="{{ route('orders.show', $transaksi->id_transaksi) }}" class="btn btn-primary">Lihat Detail Pesanan</a>
                        <a href="{{ route('orders.receipt', $transaksi->id_transaksi) }}" class="btn btn-outline">
                            <x-icon name="print" />
                            <span>Cetak Kuitansi</span>
                        </a>
                    </div>
                @elseif($isCancelled)
                    <div class="notice error" style="margin-top:20px;">
                        <x-icon name="info" />
                        <span>Pesanan ini telah dibatalkan sehingga tidak dapat dibayar.</span>
                    </div>
                @elseif($isAwaitingVerification)
                    <div class="notice" style="margin-top:20px;">
                        <x-icon name="clock" />
                        <span>Konfirmasi pembayaran via <strong>{{ $payment->metode_pembayaran }}</strong> terkirim pada {{ $payment->waktu_bayar->translatedFormat('d M Y, H:i') }} WIB dan sedang diverifikasi kasir MAZSEH. Status pesanan berubah otomatis setelah diverifikasi.</span>
                    </div>
                    <div class="inline-actions" style="margin-top:24px;">
                        <a href="{{ route('orders.show', $transaksi->id_transaksi) }}" class="btn btn-outline">
                            <x-icon name="back" />
                            <span>Kembali ke Pesanan</span>
                        </a>
                    </div>
                @else
                    @if($isRejected)
                        <div class="notice error" style="margin-top:20px;">
                            <x-icon name="info" />
                            <span><strong>Pembayaran sebelumnya ditolak kasir.</strong> {{ $payment->catatan_kasir ?? 'Bukti pembayaran tidak sesuai.' }} Silakan kirim ulang konfirmasi di bawah.</span>
                        </div>
                    @endif
                    @if($transaksi->hasActivePaymentDeadline())
                        <div class="notice warning" id="payment-deadline-banner" style="margin-top:20px;">
                            <x-icon name="clock" />
                            <div class="grow">
                                <strong>Selesaikan pembayaran sebelum <time datetime="{{ $transaksi->batas_bayar_at->toIso8601String() }}">{{ $transaksi->batas_bayar_at->translatedFormat('d M Y, H:i') }} WIB</time></strong>
                                <p class="small" style="color:inherit; margin-top:2px;">
                                    Sisa waktu: <time id="payment-countdown" aria-live="off" style="font-weight:700;" data-expires-at="{{ $transaksi->batas_bayar_at->toIso8601String() }}" data-timezone="{{ config('app.timezone', 'Asia/Jakarta') }}">--:--:--</time>. Pesanan otomatis dibatalkan jika melewati batas waktu.
                                </p>
                            </div>
                        </div>
                    @endif
                    <form id="payment-submit-form" action="{{ route('orders.payment.submit', $transaksi->id_transaksi) }}" method="POST" enctype="multipart/form-data" style="margin-top:24px;">
                        @csrf
                        <div class="field">
                            <label for="metode_pembayaran">Metode pembayaran</label>
                            <select
                                id="metode_pembayaran"
                                name="metode_pembayaran"
                                @error('metode_pembayaran') class="has-error" aria-invalid="true" aria-describedby="metode-pembayaran-error" @enderror
                            >
                                <option value="Transfer bank" @selected($selectedMethod === 'Transfer bank')>Transfer Bank (BCA / Mandiri / BNI / BRI)</option>
                                <option value="QRIS" @selected($selectedMethod === 'QRIS')>QRIS (Gopay, OVO, Dana, ShopeePay, Mobile Banking)</option>
                                <option value="Tunai di kasir" @selected($selectedMethod === 'Tunai di kasir')>Bayar Tunai di Kasir / Pool MAZSEH</option>
                            </select>
                            @error('metode_pembayaran')
                                <p id="metode-pembayaran-error" class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <span id="copy-status" class="sr-only" role="status"></span>

                        <!-- Panel 1: Transfer bank -->
                        <div class="panel" data-pay-panel="Transfer bank" style="background:#f8fafc; border-color:#e2e8f0; margin-bottom:20px;" @if($selectedMethod !== 'Transfer bank') hidden @endif>
                            <h3 style="font-size:16px; margin-bottom:8px;">Instruksi Transfer Bank</h3>
                            <p class="small muted" style="margin-bottom:12px;">Transfer sesuai nominal pas ke rekening resmi MAZSEH berikut agar verifikasi lebih cepat.</p>
                            <div class="od-stack" style="--od-gap:10px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px 16px; padding-bottom:8px; border-bottom:1px solid #e2e8f0;">
                                    <div>
                                        <span class="tiny muted" style="display:block;">Bank tujuan</span>
                                        <strong>{{ $bankInfo['name'] }}</strong>
                                    </div>
                                    <div style="text-align:right;">
                                        <span class="tiny muted" style="display:block;">Atas nama</span>
                                        <strong>{{ $bankInfo['account_holder'] }}</strong>
                                    </div>
                                </div>
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px 16px; padding-bottom:8px; border-bottom:1px solid #e2e8f0;">
                                    <div>
                                        <span class="tiny muted" style="display:block;">Nomor rekening</span>
                                        <strong style="font-size:16px; font-variant-numeric:tabular-nums;">{{ $bankInfo['account_number'] }}</strong>
                                    </div>
                                    <button type="button" class="btn btn-outline btn-small" data-copy-text="{{ $bankInfo['account_number_raw'] }}">
                                        <x-icon name="copy" />
                                        <span>Salin No. Rek</span>
                                    </button>
                                </div>
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px 16px; padding-bottom:8px; border-bottom:1px solid #e2e8f0;">
                                    <div>
                                        <span class="tiny muted" style="display:block;">Nominal pas</span>
                                        <strong style="font-size:16px; font-variant-numeric:tabular-nums;">{{ $formattedRemaining }}</strong>
                                    </div>
                                    <button type="button" class="btn btn-outline btn-small" data-copy-text="{{ $exactAmountRaw }}">
                                        <x-icon name="copy" />
                                        <span>Salin Nominal</span>
                                    </button>
                                </div>
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px 16px;">
                                    <div>
                                        <span class="tiny muted" style="display:block;">Berita transfer</span>
                                        <strong>{{ $transaksi->kode_booking }}</strong>
                                    </div>
                                    <button type="button" class="btn btn-outline btn-small" data-copy-text="{{ $transaksi->kode_booking }}">
                                        <x-icon name="copy" />
                                        <span>Salin Kode</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Panel 2: QRIS via WhatsApp Kasir -->
                        <div class="panel" data-pay-panel="QRIS" style="background:#f8fafc; border-color:#e2e8f0; margin-bottom:20px;" @if($selectedMethod !== 'QRIS') hidden @endif>
                            <h3 style="font-size:16px; margin-bottom:8px;">Pembayaran QRIS via Kasir MAZSEH</h3>
                            <ol class="small" style="margin:0; padding-inline-start:20px; list-style:decimal; display:grid; gap:6px;">
                                <li>Klik tombol di bawah untuk menghubungi kasir resmi MAZSEH melalui WhatsApp dan meminta kode QRIS transaksi Anda.</li>
                                <li>Bayar sesuai nominal pas <strong>{{ $formattedRemaining }}</strong> dan pastikan nama penerima sesuai arahan kasir.</li>
                                <li>Kembali ke halaman ini, unggah bukti transaksi QRIS, lalu tekan <strong>Kirim Konfirmasi Pembayaran</strong>.</li>
                            </ol>
                            <div class="inline-actions" style="margin-top:14px; gap:10px;">
                                <a href="{{ $kasirQrisWaUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-dark">
                                    <x-icon name="phone" />
                                    <span>Minta QRIS ke Kasir via WhatsApp</span>
                                </a>
                                <button type="button" class="btn btn-outline btn-small" data-copy-text="{{ $exactAmountRaw }}">
                                    <x-icon name="copy" />
                                    <span>Salin Nominal</span>
                                </button>
                            </div>
                            <p class="tiny muted" style="margin-top:10px;">
                                Layanan kasir aktif pukul {{ $bankInfo['kasir_hours'] }} dengan batas pembayaran {{ $paymentExpiryHours }} jam. Demi keamanan transaksi, kode QRIS resmi hanya diterbitkan langsung oleh kasir MAZSEH.
                            </p>
                        </div>

                        <!-- Panel 3: Tunai di kasir -->
                        <div class="panel" data-pay-panel="Tunai di kasir" style="background:#f8fafc; border-color:#e2e8f0; margin-bottom:20px;" @if($selectedMethod !== 'Tunai di kasir') hidden @endif>
                            <h3 style="font-size:16px; margin-bottom:8px;">Pembayaran Tunai di Kasir MAZSEH</h3>
                            <p class="small" style="margin:0;">
                                Lakukan pembayaran tunai langsung di loket kasir <strong>Pool MAZSEH</strong> (<strong>Jl. Pemuda No. 88, Klaten</strong>, buka pukul <strong>{{ $bankInfo['kasir_hours'] }}</strong>) dengan menunjukkan kode booking <strong>{{ $transaksi->kode_booking }}</strong>. Tetap tekan <strong>Kirim Konfirmasi Pembayaran</strong> agar kasir menyiapkan unit pesanan Anda.
                            </p>
                        </div>

                        <div class="field">
                            <label for="referensi_pembayaran">Nomor Referensi Transfer / No. Transaksi (Opsional)</label>
                            <input
                                type="text"
                                id="referensi_pembayaran"
                                name="referensi_pembayaran"
                                value="{{ old('referensi_pembayaran') }}"
                                autocorrect="off"
                                autocapitalize="none"
                                spellcheck="false"
                                maxlength="100"
                                placeholder="Contoh: TRX-12345678"
                                @error('referensi_pembayaran') class="has-error" aria-invalid="true" aria-describedby="referensi-pembayaran-error" @enderror
                            >
                            @error('referensi_pembayaran')
                                <p id="referensi-pembayaran-error" class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="field">
                            <label for="bukti_bayar">Upload Bukti Transfer / Resi (Opsional)</label>
                            <input
                                type="file"
                                id="bukti_bayar"
                                name="bukti_bayar"
                                accept="image/jpeg,image/png,image/webp"
                                data-compress-image
                                data-max-dimension="1600"
                                data-quality="0.82"
                                data-max-bytes="3145728"
                                aria-describedby="{{ $errors->has('bukti_bayar') ? 'bukti-bayar-error ' : '' }}bukti-bayar-hint"
                                @error('bukti_bayar') class="has-error" aria-invalid="true" @enderror
                            >
                            <span id="bukti-bayar-hint" class="hint">Format JPG, PNG, atau WebP (maks 3MB, otomatis dikompresi). Sangat disarankan untuk Transfer Bank &amp; QRIS agar verifikasi lebih cepat.</span>
                            @error('bukti_bayar')
                                <p id="bukti-bayar-error" class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="check-label spaced">
                            <input type="checkbox" name="consent" required checked>
                            <span>Saya mengonfirmasi data transaksi pembayaran ini sudah sesuai.</span>
                        </label>

                        <div class="button-row" style="margin-top:24px;">
                            <a href="{{ route('orders.show', $transaksi->id_transaksi) }}" class="btn btn-outline">
                                <x-icon name="back" />
                                <span>Kembali ke Pesanan</span>
                            </a>
                            <button type="submit" class="btn btn-primary" style="padding-inline:24px;">Kirim Konfirmasi Pembayaran</button>
                        </div>
                    </form>
                @endif
            </div>

            <!-- Right bill summary -->
            <aside class="panel">
                <h3>Tagihan Anda</h3>
                <div class="summary-line spaced">
                    <span>Total sewa</span>
                    <strong>{{ $transaksi->formatted_total }}</strong>
                </div>
                <div class="summary-line">
                    <span>Sudah dibayar</span>
                    <strong>Rp{{ number_format($paidAmount, 0, ',', '.') }}</strong>
                </div>
                <div class="summary-line summary-total">
                    <span>Sisa pembayaran</span>
                    <strong>{{ $formattedRemaining }}</strong>
                </div>

                <div class="summary-line">
                    <span>Status pembayaran</span>
                    <span class="badge {{ $payment->status_badge_class ?? 'amber' }}">{{ $payment->status_label ?? 'Belum Dibayar' }}</span>
                </div>
                <div class="summary-line">
                    <span>Status pesanan</span>
                    <span class="badge {{ $transaksi->status_badge_class }}">{{ $transaksi->status_label }}</span>
                </div>
            </aside>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const paymentForm = document.getElementById('payment-submit-form');
            const methodSelect = document.getElementById('metode_pembayaran');
            const panels = document.querySelectorAll('[data-pay-panel]');
            const copyStatus = document.getElementById('copy-status');
            const copyTimers = new WeakMap();
            let statusTimer = 0;
            let lastStatusMessage = '';

            function syncPaymentPanel() {
                if (!methodSelect) return;
                const current = methodSelect.value;
                panels.forEach(function (panel) {
                    panel.hidden = panel.dataset.payPanel !== current;
                });
            }

            if (methodSelect) {
                methodSelect.addEventListener('change', syncPaymentPanel);
                syncPaymentPanel();
            }

            function legacyCopy(text) {
                const previousFocus = document.activeElement;
                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.setAttribute('readonly', '');
                textarea.style.cssText = 'position:fixed;inset-block-start:0;opacity:0';
                document.body.append(textarea);
                textarea.select();
                textarea.setSelectionRange(0, textarea.value.length);
                try {
                    return document.execCommand('copy');
                } finally {
                    textarea.remove();
                    if (previousFocus && typeof previousFocus.focus === 'function') {
                        previousFocus.focus({ preventScroll: true });
                    }
                }
            }

            async function copyText(text) {
                if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
                    try {
                        await navigator.clipboard.writeText(text);
                        return true;
                    } catch (_) {
                        // Lanjut ke fallback bila izin clipboard ditolak pada konteks ini.
                    }
                }
                try {
                    return legacyCopy(text);
                } catch (_) {
                    return false;
                }
            }

            function reportCopy(btn, ok) {
                const label = btn.querySelector('span');
                const original = label ? (label.dataset.originalLabel || label.textContent.trim()) : '';

                window.clearTimeout(copyTimers.get(btn));
                btn.removeAttribute('data-copied');
                btn.removeAttribute('data-failed');
                btn.setAttribute(ok ? 'data-copied' : 'data-failed', '');

                if (label) {
                    label.dataset.originalLabel = original;
                    label.textContent = ok ? 'Tersalin' : 'Gagal menyalin';
                }

                if (copyStatus) {
                    window.clearTimeout(statusTimer);
                    let message = ok
                        ? (original ? original + ' berhasil disalin' : 'Tersalin')
                        : 'Gagal menyalin ke papan klip';
                    if (message === lastStatusMessage) {
                        message += '\u00A0';
                    }
                    lastStatusMessage = message;
                    copyStatus.textContent = '';
                    window.requestAnimationFrame(function () {
                        if (document.contains(copyStatus)) {
                            copyStatus.textContent = message;
                        }
                    });
                    statusTimer = window.setTimeout(function () {
                        if (document.contains(copyStatus)) {
                            copyStatus.textContent = '';
                        }
                    }, 2000);
                }

                copyTimers.set(btn, window.setTimeout(function () {
                    btn.removeAttribute('data-copied');
                    btn.removeAttribute('data-failed');
                    if (label && document.contains(label)) {
                        label.textContent = original;
                    }
                }, 2000));
            }

            if (paymentForm) {
                paymentForm.addEventListener('click', async function (event) {
                    const btn = event.target instanceof Element ? event.target.closest('button[data-copy-text]') : null;
                    if (!btn) return;
                    const value = btn.dataset.copyText || '';
                    if (!value) return;
                    const ok = await copyText(value);
                    reportCopy(btn, ok);
                });
            }

            const countdownEl = document.getElementById('payment-countdown');
            const bannerEl = document.getElementById('payment-deadline-banner');
            if (!countdownEl) {
                return;
            }

            const expiresAtIso = countdownEl.dataset.expiresAt || '';
            const timeZone = countdownEl.dataset.timezone || 'Asia/Jakarta';
            if (!expiresAtIso) {
                return;
            }

            const hasTemporal = typeof Temporal !== 'undefined' && Temporal.Now && Temporal.Instant;
            const durationFormatter = typeof Intl !== 'undefined' && typeof Intl.DurationFormat === 'function'
                ? new Intl.DurationFormat('id-ID', { style: 'long' })
                : null;

            let deadlineZoned = null;
            let expiresAtMs = NaN;

            if (hasTemporal) {
                try {
                    deadlineZoned = Temporal.Instant.from(expiresAtIso).toZonedDateTimeISO(timeZone);
                } catch (_) {
                    deadlineZoned = null;
                }
            }
            if (!deadlineZoned) {
                expiresAtMs = Date.parse(expiresAtIso);
                if (Number.isNaN(expiresAtMs)) {
                    return;
                }
            }

            function formatFallbackDuration(hours, minutes, seconds) {
                const parts = [];
                if (hours > 0) parts.push(hours + ' jam');
                if (hours > 0 || minutes > 0) parts.push(String(minutes).padStart(2, '0') + ' menit');
                parts.push(String(seconds).padStart(2, '0') + ' detik');
                return parts.join(' ');
            }

            function markExpired() {
                countdownEl.textContent = 'Waktu pembayaran habis';
                countdownEl.removeAttribute('datetime');
                if (bannerEl) {
                    bannerEl.classList.remove('warning');
                    bannerEl.classList.add('error');
                    bannerEl.setAttribute('role', 'alert');
                }
                const submitBtn = paymentForm?.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
            }

            let timerId = 0;

            function tick() {
                if (!document.contains(countdownEl)) {
                    window.clearInterval(timerId);
                    return false;
                }

                if (deadlineZoned) {
                    const nowZoned = Temporal.Now.zonedDateTimeISO(timeZone);
                    const remaining = nowZoned.until(deadlineZoned, {
                        largestUnit: 'hour',
                        smallestUnit: 'second',
                        roundingMode: 'trunc',
                    });

                    if (remaining.sign <= 0) {
                        window.clearInterval(timerId);
                        markExpired();
                        return false;
                    }

                    countdownEl.setAttribute('datetime', remaining.toString());
                    countdownEl.textContent = durationFormatter
                        ? durationFormatter.format(remaining)
                        : formatFallbackDuration(remaining.hours, remaining.minutes, remaining.seconds);
                    return true;
                }

                const remainingSec = Math.floor((expiresAtMs - Date.now()) / 1000);
                if (remainingSec <= 0) {
                    window.clearInterval(timerId);
                    markExpired();
                    return false;
                }

                const hours = Math.floor(remainingSec / 3600);
                const minutes = Math.floor((remainingSec % 3600) / 60);
                const seconds = remainingSec % 60;
                countdownEl.setAttribute('datetime', 'PT' + hours + 'H' + minutes + 'M' + seconds + 'S');
                countdownEl.textContent = durationFormatter
                    ? durationFormatter.format({ hours, minutes, seconds })
                    : formatFallbackDuration(hours, minutes, seconds);
                return true;
            }

            if (tick()) {
                timerId = window.setInterval(tick, 1000);
            }
        })();
    </script>
    @endpush
</x-layouts.app>
