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
                            <select id="metode_pembayaran" name="metode_pembayaran">
                                <option value="Transfer bank" {{ old('metode_pembayaran') === 'Transfer bank' ? 'selected' : '' }}>Transfer Bank (BCA / Mandiri / BNI / BRI)</option>
                                <option value="QRIS" {{ old('metode_pembayaran') === 'QRIS' ? 'selected' : '' }}>QRIS (Gopay, OVO, Dana, ShopeePay, Mobile Banking)</option>
                                <option value="Tunai di kasir" {{ old('metode_pembayaran') === 'Tunai di kasir' ? 'selected' : '' }}>Bayar Tunai di Kasir / Pool MAZSEH</option>
                            </select>
                        </div>

                        <!-- Payment instructions box -->
                        <div class="panel" style="background:#f8fafc; border-color:#e2e8f0; margin-bottom:20px;">
                            <h4 style="margin-bottom:8px;">Instruksi Pembayaran</h4>
                            <p class="small" id="pay-instruction">
                                Silakan transfer ke rekening resmi MAZSEH:<br>
                                <strong>BCA: 800-992-1234</strong> a.n. <strong>PT MAZSEH RENTAL NUSANTARA</strong><br>
                                Cantumkan kode booking <strong>{{ $transaksi->kode_booking }}</strong> pada berita transfer.
                            </p>
                        </div>

                        <div class="field">
                            <label for="referensi_pembayaran">Nomor Referensi Transfer / No. Transaksi (Opsional)</label>
                            <input type="text" id="referensi_pembayaran" name="referensi_pembayaran" value="{{ old('referensi_pembayaran') }}" placeholder="Contoh: TRX-12345678">
                        </div>

                        <div class="field">
                            <label for="bukti_bayar">Upload Bukti Transfer / Resi (Opsional)</label>
                            <input type="file" id="bukti_bayar" name="bukti_bayar" accept="image/jpeg,image/png,image/webp" data-compress-image data-max-dimension="1600" data-quality="0.82" data-max-bytes="3145728">
                            <span class="hint">Format JPG, PNG, atau WebP (maks 3MB, otomatis dikompresi).</span>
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
                    <strong>Rp{{ number_format(max(0, $totalAmount - $paidAmount), 0, ',', '.') }}</strong>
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
            document.getElementById('metode_pembayaran')?.addEventListener('change', function() {
                const instr = document.getElementById('pay-instruction');
                if (this.value === 'QRIS') {
                    instr.innerHTML = 'Scan kode QRIS MAZSEH melalui aplikasi e-wallet atau mobile banking favorit Anda. Kirim konfirmasi setelah membayar, kasir MAZSEH akan memverifikasinya.';
                } else if (this.value === 'Tunai di kasir') {
                    instr.innerHTML = 'Silakan lakukan pembayaran tunai secara langsung di loket kasir pool MAZSEH saat pengambilan atau serah-terima unit. Kirim konfirmasi ini agar kasir menyiapkan pesanan Anda.';
                } else {
                    instr.innerHTML = 'Silakan transfer ke rekening resmi MAZSEH:<br><strong>BCA: 800-992-1234</strong> a.n. <strong>PT MAZSEH RENTAL NUSANTARA</strong><br>Cantumkan kode booking <strong>{{ $transaksi->kode_booking }}</strong> pada berita transfer.';
                }
            });

            const countdownEl = document.getElementById('payment-countdown');
            const bannerEl = document.getElementById('payment-deadline-banner');
            const paymentForm = document.getElementById('payment-submit-form');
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
