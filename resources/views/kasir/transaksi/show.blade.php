<x-layouts.staff :title="'Transaksi ' . $order->kode_booking" heading="Detail Transaksi">
    @php
        $car = $order->mobil;
        $customer = $order->user;
        $payment = $order->pembayaran;
        $document = $customer?->dokumenPelanggan;
        $canHandover = $order->status_pesanan === 'dikonfirmasi' && $payment?->isPaid();
        $canReturn = $order->status_pesanan === 'sedang_disewa';
        $canCancel = ! in_array($order->status_pesanan, ['selesai', 'dibatalkan'], true);
        $canReschedule = $order->canBeRescheduled();
        $isWithin24h = $order->isWithinTwentyFourHoursOfPickup();
        $lockedDailyRate = round((float) $order->total_harga / max(1, $order->duration_days), 2);
        $netPaid = $payment ? max(0.0, (float) $payment->jumlah_bayar - (float) $payment->jumlah_refund) : 0.0;
    @endphp

    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('kasir.transaksi.index') }}">Transaksi</a>
        <x-icon name="chevron" />
        <span>{{ $order->kode_booking }}</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Transaksi {{ $order->kode_booking }}</h1>
            <p>{{ $customer->name ?? '-' }} &bull; {{ $car->merk_model ?? '-' }} &bull; {{ $order->tanggal_mulai->translatedFormat('d M Y') }} &ndash; {{ $order->tanggal_selesai->translatedFormat('d M Y') }}</p>
        </div>
        <div class="inline-actions">
            <span class="badge {{ $order->status_badge_class }}">{{ $order->status_label }}</span>
            @if($payment)
                <span class="badge {{ $payment->status_badge_class }}">Bayar: {{ $payment->status_label }}</span>
            @endif
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @if($credentials = session('walkin_credentials'))
        <div class="notice warning" style="margin-bottom:24px; align-items:flex-start;" role="status">
            <x-icon name="key" />
            <div class="grow">
                <strong style="display:block; margin-bottom:4px;">Akun Pelanggan Baru Dibuat (Hanya Ditampilkan Sekali)</strong>
                <p class="small" style="color:inherit; margin-bottom:8px;">
                    Catat dan sampaikan kredensial login berikut kepada <strong>{{ $credentials['name'] }}</strong>, lalu sarankan untuk segera mengganti kata sandi setelah masuk.
                </p>
                <div class="inline-actions" style="gap:12px;">
                    <span>Email: <strong>{{ $credentials['email'] }}</strong></span>
                    <span>Password sementara: <code id="walkin-temp-password" style="padding:2px 8px; border-radius:4px; background:rgba(15,23,42,.08); font-weight:700; letter-spacing:.03em;">{{ $credentials['password'] }}</code></span>
                    <button type="button"
                            class="btn btn-outline btn-small btn-icon"
                            id="btn-copy-walkin-credentials" aria-label="Salin kredensial" title="Salin kredensial"
                            data-email="{{ $credentials['email'] }}"
                            data-password="{{ $credentials['password'] }}">
                        <x-icon name="copy" />
                        <x-icon name="check" />
                    </button>
                </div>
            </div>
        </div>
    @endif

    <div class="two-col">
        <div>
            <section class="panel">
                <div class="panel-title">
                    <h2>Armada &amp; Jadwal Sewa</h2>
                    <span class="badge">{{ $order->duration_days }} hari</span>
                </div>

                @if($car)
                    <div class="mini-car">
                        <img src="{{ asset($car->foto_mobil ?? 'assets/avanza.webp') }}" width="600" height="400" alt="{{ $car->merk_model }}">
                        <div>
                            <h3>{{ $car->merk_model }}</h3>
                            <p>{{ $car->plat_nomor }} &bull; {{ $car->kategori->nama_kategori ?? 'Armada' }} &bull; {{ $order->opsi_pengemudi }}</p>
                        </div>
                    </div>
                @endif

                <div class="summary-line">
                    <span>Tanggal Mulai</span>
                    <strong>{{ $order->tanggal_mulai->translatedFormat('d M Y') }}, {{ $order->waktu_ambil }} WIB</strong>
                </div>
                <div class="summary-line">
                    <span>Tanggal Selesai</span>
                    <strong>{{ $order->tanggal_selesai->translatedFormat('d M Y') }}</strong>
                </div>
                <div class="summary-line">
                    <span>Metode Pengambilan</span>
                    <strong>{{ $order->metode_pengambilan }}</strong>
                </div>
                <div class="summary-line">
                    <span>Titik Jemput</span>
                    <strong>{{ $order->titik_jemput ?? '-' }}</strong>
                </div>
                @if($order->latitude && $order->longitude)
                    <div class="summary-line">
                        <span>Koordinat GPS</span>
                        <strong>
                            {{ $order->latitude }}, {{ $order->longitude }}
                            <a href="https://www.openstreetmap.org/?mlat={{ urlencode($order->latitude) }}&amp;mlon={{ urlencode($order->longitude) }}#map=17/{{ urlencode($order->latitude) }}/{{ urlencode($order->longitude) }}" target="_blank" rel="noopener noreferrer" style="margin-inline-start:8px; text-decoration:underline;">Buka Peta</a>
                        </strong>
                    </div>
                @endif
                @if($order->catatan)
                    <div class="summary-line">
                        <span>Catatan</span>
                        <strong style="white-space:pre-line;">{{ $order->catatan }}</strong>
                    </div>
                @endif
                @if($order->alasan_batal)
                    <div class="notice error spaced">
                        <x-icon name="info" />
                        <span><strong>Alasan Pembatalan:</strong> {{ $order->alasan_batal }}</span>
                    </div>
                @endif
            </section>

            @if($order->status_pesanan === 'dikonfirmasi' || (int) $order->reschedule_count > 0)
                <section class="panel" id="panel-reschedule">
                    <div class="panel-title">
                        <div>
                            <h2 id="reschedule-heading">Ubah Jadwal (Reschedule)</h2>
                            <p>Sesuaikan tanggal atau jam pengambilan pada kode booking yang sama tanpa membatalkan pesanan.</p>
                        </div>
                        <span class="badge {{ (int) $order->reschedule_count >= \App\Models\Transaksi::MAX_RESCHEDULE_COUNT ? 'amber' : 'blue' }}">
                            Ubah jadwal digunakan: {{ (int) $order->reschedule_count }}/{{ \App\Models\Transaksi::MAX_RESCHEDULE_COUNT }} kali
                        </span>
                    </div>

                    @if($canReschedule)
                        @if($isWithin24h)
                            <div class="notice warning" style="margin-bottom:18px;" role="note">
                                <x-icon name="clock" />
                                <span>Perhatian: jadwal pengambilan kurang dari 24 jam lagi. Pastikan konfirmasi kebijakan reschedule dengan pelanggan.</span>
                            </div>
                        @endif

                        <form id="reschedule-form"
                              action="{{ route('kasir.transaksi.reschedule', $order->id_transaksi) }}"
                              method="POST"
                              aria-labelledby="reschedule-heading"
                              data-rental-range="1"
                              data-daily-rate="{{ $lockedDailyRate }}"
                              data-net-paid="{{ $netPaid }}"
                              data-old-start="{{ $order->tanggal_mulai->format('Y-m-d') }}"
                              data-old-end="{{ $order->tanggal_selesai->format('Y-m-d') }}"
                              data-old-time="{{ $order->waktu_ambil }}">
                            @csrf
                            <input type="hidden" name="versi" value="{{ $car?->versi }}">

                            <div class="form-grid">
                                <div class="field">
                                    <label for="reschedule_start">Tanggal Mulai Baru <span aria-hidden="true">*</span></label>
                                    <input id="reschedule_start"
                                           name="start"
                                           type="date"
                                           min="{{ now()->format('Y-m-d') }}"
                                           data-error="reschedule-start-error"
                                           data-min-error="Tanggal mulai baru minimal hari ini."
                                           data-required-error="Tanggal mulai baru wajib diisi."
                                           required
                                           value="{{ old('start', $order->tanggal_mulai->format('Y-m-d')) }}"
                                           @error('start') aria-invalid="true" aria-describedby="reschedule-start-error" data-server-error="{{ $message }}" @enderror>
                                    <p id="reschedule-start-error" class="form-error" @unless($errors->has('start')) hidden @endunless>@error('start'){{ $message }}@enderror</p>
                                </div>

                                <div class="field">
                                    <label for="reschedule_end">Tanggal Selesai Baru <span aria-hidden="true">*</span></label>
                                    <input id="reschedule_end"
                                           name="end"
                                           type="date"
                                           min="{{ \App\Services\RentalDateRangeService::minEndDate(old('start', $order->tanggal_mulai->format('Y-m-d'))) }}"
                                           data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                                           data-error="reschedule-end-error"
                                           data-range-error="Tanggal selesai baru harus setelah tanggal mulai."
                                           data-required-error="Tanggal selesai baru wajib diisi."
                                           required
                                           value="{{ old('end', $order->tanggal_selesai->format('Y-m-d')) }}"
                                           @error('end') aria-invalid="true" aria-describedby="reschedule-end-error" data-server-error="{{ $message }}" @enderror>
                                    <p id="reschedule-end-error" class="form-error" @unless($errors->has('end')) hidden @endunless>@error('end'){{ $message }}@enderror</p>
                                </div>

                                <div class="field">
                                    <label for="reschedule_waktu_ambil">Jam Pengambilan Baru <span aria-hidden="true">*</span></label>
                                    <input id="reschedule_waktu_ambil"
                                           name="waktu_ambil"
                                           type="time"
                                           required
                                           value="{{ old('waktu_ambil', $order->waktu_ambil) }}"
                                           @error('waktu_ambil') aria-invalid="true" aria-describedby="reschedule-waktu-error" @enderror>
                                    @error('waktu_ambil')<p id="reschedule-waktu-error" class="form-error">{{ $message }}</p>@enderror
                                </div>

                                <div class="field">
                                    <span class="small strong" style="display:block; margin-bottom:2px;">Tarif Harian Transaksi</span>
                                    <span class="small muted">Rp{{ number_format($lockedDailyRate, 0, ',', '.') }}/hari ({{ $order->opsi_pengemudi }})</span>
                                    <span class="hint">Dana bersih tersimpan: Rp{{ number_format($netPaid, 0, ',', '.') }}</span>
                                </div>
                            </div>

                            <div id="reschedule-calc-box" class="notice" style="margin-bottom:18px;" role="status">
                                <x-icon name="info" />
                                <div class="grow">
                                    <strong id="reschedule-calc-title" style="display:block; margin-bottom:2px;">Durasi {{ $order->duration_days }} hari &bull; Total {{ $order->formatted_total }}</strong>
                                    <span id="reschedule-calc-detail">Durasi tetap &mdash; tidak ada selisih biaya.</span>
                                </div>
                            </div>

                            <div id="reschedule-extra-payment-wrap"
                                 class="check-label"
                                 @if(! $errors->has('konfirmasi_bayar_selisih') && ! old('konfirmasi_bayar_selisih')) hidden @endif>
                                <input id="konfirmasi_bayar_selisih"
                                       type="checkbox"
                                       name="konfirmasi_bayar_selisih"
                                       value="1"
                                       @checked(old('konfirmasi_bayar_selisih'))
                                       @error('konfirmasi_bayar_selisih') aria-invalid="true" aria-describedby="reschedule-confirm-error" @enderror>
                                <div>
                                    <label for="konfirmasi_bayar_selisih" style="font-weight:600; color:var(--ink); cursor:pointer;">
                                        <span id="reschedule-confirm-label">Saya telah menerima tambahan pembayaran selisih jadwal.</span>
                                    </label>
                                    @error('konfirmasi_bayar_selisih')<p id="reschedule-confirm-error" class="form-error">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div class="field">
                                <label for="alasan_reschedule">Alasan Perubahan Jadwal <span aria-hidden="true">*</span></label>
                                <textarea id="alasan_reschedule"
                                          name="alasan_reschedule"
                                          rows="3"
                                          maxlength="500"
                                          required
                                          placeholder="Contoh: Pelanggan memajukan jadwal keberangkatan 1 hari melalui WhatsApp."
                                          @error('alasan_reschedule') aria-invalid="true" aria-describedby="reschedule-alasan-error" @enderror>{{ old('alasan_reschedule') }}</textarea>
                                @error('alasan_reschedule')<p id="reschedule-alasan-error" class="form-error">{{ $message }}</p>@enderror
                            </div>

                            @error('transaksi')<p class="form-error" style="margin-bottom:12px;">{{ $message }}</p>@enderror
                            @error('mobil')<p class="form-error" style="margin-bottom:12px;">{{ $message }}</p>@enderror

                            <button type="submit" class="btn btn-primary wfull">
                                <x-icon name="calendar" />
                                <span>Simpan Perubahan Jadwal</span>
                            </button>
                        </form>
                    @elseif($order->status_pesanan === 'dikonfirmasi')
                        <div class="notice warning" role="note">
                            <x-icon name="info" />
                            <div class="grow">
                                @if(! $payment?->isPaid())
                                    <span>Ubah jadwal hanya tersedia untuk pesanan dengan pembayaran berstatus <strong>Lunas</strong>.</span>
                                @elseif($payment->status_refund === 'menunggu_proses')
                                    <span>Selesaikan refund yang sedang menunggu di <a href="{{ route('kasir.refund.index', ['status_refund' => 'menunggu_proses']) }}" class="text-link" style="display:inline; min-height:auto;">menu Refund</a> terlebih dahulu sebelum melakukan ubah jadwal baru.</span>
                                @elseif((int) $order->reschedule_count >= \App\Models\Transaksi::MAX_RESCHEDULE_COUNT)
                                    <span>Batas maksimal {{ \App\Models\Transaksi::MAX_RESCHEDULE_COUNT }}x ubah jadwal untuk pesanan ini telah tercapai.</span>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="notice" role="note">
                            <x-icon name="info" />
                            <span>Pesanan berstatus <strong>{{ $order->status_label }}</strong>. Perubahan jadwal hanya berlaku saat pesanan berstatus Dikonfirmasi dan Lunas.</span>
                        </div>
                    @endif
                </section>
            @endif

            <section class="panel">
                <div class="panel-title">
                    <h2>Data Penyewa &amp; Dokumen</h2>
                    @if($document)
                        <span class="badge {{ $document->status_badge_class }}">KTP/SIM: {{ $document->status_label }}</span>
                    @else
                        <span class="badge">KTP/SIM: Belum upload</span>
                    @endif
                </div>

                <div class="summary-line">
                    <span>Nama</span>
                    <strong>{{ $customer->name ?? '-' }}</strong>
                </div>
                <div class="summary-line">
                    <span>Email</span>
                    <strong>{{ $customer->email ?? '-' }}</strong>
                </div>
                <div class="summary-line">
                    <span>Telepon</span>
                    <strong>{{ $customer->phone ?? '-' }}</strong>
                </div>
                <div class="summary-line">
                    <span>Nomor SIM</span>
                    <strong>{{ $customer->sim_number ?? '-' }}</strong>
                </div>
                @if($document && ($document->file_ktp || $document->file_sim))
                    <div class="inline-actions spaced">
                        @if($document->file_ktp)
                            <a href="{{ route('files.document', [$customer->id, 'ktp']) }}" target="_blank" rel="noopener" class="btn btn-outline btn-small" aria-label="Lihat KTP" title="Lihat KTP"><x-icon name="eye" /><span>KTP</span></a>
                        @endif
                        @if($document->file_sim)
                            <a href="{{ route('files.document', [$customer->id, 'sim']) }}" target="_blank" rel="noopener" class="btn btn-outline btn-small" aria-label="Lihat SIM" title="Lihat SIM"><x-icon name="eye" /><span>SIM</span></a>
                        @endif
                    </div>
                @elseif($document?->isVerifiedWithPurgedFiles())
                    <p class="small muted spaced">Foto KTP &amp; SIM telah dihapus otomatis demi privasi &mdash; status terverifikasi tetap aktif.</p>
                @endif
            </section>
        </div>

        <aside class="panel sticky-panel">
            <h3>Ringkasan &amp; Aksi Operasional</h3>
            <div class="summary-line spaced">
                <span>Total Sewa</span>
                <strong>{{ $order->formatted_total }}</strong>
            </div>
            @if($payment)
                <div class="summary-line">
                    <span>Metode Bayar</span>
                    <strong>{{ $payment->metode_pembayaran }}</strong>
                </div>
                <div class="summary-line">
                    <span>Referensi</span>
                    <strong>{{ $payment->referensi_pembayaran ?? '-' }}</strong>
                </div>
                <div class="summary-line">
                    <span>Status Pembayaran</span>
                    <strong>{{ $payment->status_label }}</strong>
                </div>
                @if($payment->status_refund !== 'tidak_ada')
                    <div class="summary-line">
                        <span>Status Refund</span>
                        <strong>{{ ucfirst(str_replace('_', ' ', $payment->status_refund)) }}</strong>
                    </div>
                    @if((float) $payment->jumlah_refund > 0)
                        <div class="summary-line">
                            <span>Total Direfund</span>
                            <strong>Rp{{ number_format((float) $payment->jumlah_refund, 0, ',', '.') }}</strong>
                        </div>
                    @endif
                    @if($payment->metode_refund)
                        <div class="summary-line">
                            <span>Metode Refund</span>
                            <strong>{{ $payment->metode_refund }}</strong>
                        </div>
                    @endif
                @endif
            @endif

            <hr class="rule">

            <div class="od-stack" style="--od-gap:10px;">
                @if($canHandover)
                    @if(! $document || $document->status_verifikasi !== 'disetujui')
                        <div class="notice warning" role="note">
                            <x-icon name="shield" />
                            <span>Dokumen KTP/SIM penyewa berstatus <strong>{{ $document?->status_label ?? 'Belum Upload' }}</strong>. Pastikan identitas fisik sudah diperiksa sebelum serah-terima unit.</span>
                        </div>
                    @endif
                    <form action="{{ route('kasir.transaksi.handover', $order->id_transaksi) }}" method="POST" aria-label="Serah-terima unit pesanan {{ $order->kode_booking }}">
                        @csrf
                        <button type="submit" class="btn btn-primary wfull">
                            <x-icon name="key" />
                            <span>Serah-Terima Unit (Mulai Sewa)</span>
                        </button>
                    </form>
                @endif

                @if($canReturn)
                    <form action="{{ route('kasir.transaksi.return', $order->id_transaksi) }}" method="POST" aria-label="Pengembalian unit pesanan {{ $order->kode_booking }}">
                        @csrf
                        <button type="submit" class="btn btn-blue wfull">
                            <x-icon name="check" />
                            <span>Catat Pengembalian Unit</span>
                        </button>
                    </form>
                @endif

                <a href="{{ route('kasir.transaksi.receipt', $order->id_transaksi) }}" data-full-load class="btn btn-outline wfull">
                    <x-icon name="print" />
                    <span>Lihat / Cetak Kuitansi</span>
                </a>

                @if($payment && $payment->status_pembayaran === 'pending' && $order->status_pesanan === 'menunggu_pembayaran')
                    <form action="{{ route('kasir.pembayaran.verify', $payment->id_pembayaran) }}" method="POST" class="od-stack" style="--od-gap:8px; margin-top:8px;" aria-label="Verifikasi pembayaran pesanan {{ $order->kode_booking }}">
                        @csrf
                        <label for="catatan-verifikasi-order" class="sr-only">Catatan verifikasi pembayaran</label>
                        <input id="catatan-verifikasi-order" type="text" name="catatan" maxlength="500" placeholder="Catatan verifikasi (opsional)">
                        <div class="inline-actions">
                            <button type="submit" name="keputusan" value="terima" class="btn btn-primary wfull">Verifikasi &amp; Terima Bayar</button>
                        </div>
                    </form>
                @endif

                @if($canCancel)
                    <hr class="rule">
                    <form action="{{ route('kasir.transaksi.cancel', $order->id_transaksi) }}" method="POST" aria-label="Batalkan pesanan {{ $order->kode_booking }}">
                        @csrf
                        <div class="field">
                            <label for="alasan_batal">Batalkan Pesanan <span aria-hidden="true">*</span></label>
                            <textarea id="alasan_batal" name="alasan_batal" rows="2" maxlength="500" required placeholder="Tuliskan alasan pembatalan..." @error('alasan_batal') aria-invalid="true" @enderror>{{ old('alasan_batal') }}</textarea>
                            @error('alasan_batal')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn btn-danger wfull">
                            <x-icon name="close" />
                            <span>Batalkan Pesanan</span>
                        </button>
                    </form>
                @endif

                <a href="{{ route('kasir.transaksi.index') }}" class="btn btn-ghost wfull">
                    <x-icon name="back" />
                    <span>Kembali ke Daftar Transaksi</span>
                </a>
            </div>
        </aside>
    </div>

    @if(session('walkin_credentials') || $canReschedule)
        @push('scripts')
        <script>
            (function () {
                const copyBtn = document.getElementById('btn-copy-walkin-credentials');
                if (copyBtn && navigator.clipboard) {
                    copyBtn.addEventListener('click', function () {
                        const text = 'Email: ' + copyBtn.dataset.email + '\nPassword sementara: ' + copyBtn.dataset.password;
                        navigator.clipboard.writeText(text).then(function () {
                            copyBtn.classList.add('is-copied');
                            copyBtn.title = 'Tersalin';
                            copyBtn.setAttribute('aria-label', 'Kredensial tersalin');
                        });
                    });
                }

                const form = document.getElementById('reschedule-form');
                if (!form) return;

                const startInput = document.getElementById('reschedule_start');
                const endInput = document.getElementById('reschedule_end');
                const calcBox = document.getElementById('reschedule-calc-box');
                const calcTitle = document.getElementById('reschedule-calc-title');
                const calcDetail = document.getElementById('reschedule-calc-detail');
                const extraWrap = document.getElementById('reschedule-extra-payment-wrap');
                const confirmCheckbox = document.getElementById('konfirmasi_bayar_selisih');
                const confirmLabel = document.getElementById('reschedule-confirm-label');

                const dailyRate = Number(form.dataset.dailyRate || 0);
                const netPaid = Number(form.dataset.netPaid || 0);
                const rupiahFormatter = new Intl.NumberFormat('id-ID');

                function formatRupiah(amount) {
                    return 'Rp' + rupiahFormatter.format(Math.round(amount));
                }

                function diffPlainDays(startStr, endStr) {
                    if (!startStr || !endStr) return null;

                    if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
                        try {
                            const startDate = Temporal.PlainDate.from(startStr);
                            const endDate = Temporal.PlainDate.from(endStr);
                            return startDate.until(endDate, { largestUnit: 'days' }).days;
                        } catch (_) {
                            return null;
                        }
                    }

                    const startParts = startStr.split('-').map(Number);
                    const endParts = endStr.split('-').map(Number);
                    if (startParts.length !== 3 || endParts.length !== 3) return null;

                    const startUtc = Date.UTC(startParts[0], startParts[1] - 1, startParts[2]);
                    const endUtc = Date.UTC(endParts[0], endParts[1] - 1, endParts[2]);
                    return Math.round((endUtc - startUtc) / 86400000);
                }

                function updateSummary() {
                    if (!startInput || !endInput || !calcBox || !calcTitle || !calcDetail) return;

                    const days = diffPlainDays(startInput.value, endInput.value);

                    if (!startInput.validity.valid && startInput.validationMessage) {
                        calcBox.className = 'notice error';
                        calcTitle.textContent = 'Rentang tanggal belum valid';
                        calcDetail.textContent = startInput.validationMessage;
                        if (extraWrap) extraWrap.hidden = true;
                        if (confirmCheckbox) confirmCheckbox.checked = false;
                        return;
                    }

                    if (days === null || days < 1) {
                        calcBox.className = 'notice error';
                        calcTitle.textContent = 'Rentang tanggal belum valid';
                        calcDetail.textContent = 'Tanggal selesai baru harus setelah tanggal mulai (minimal 1 hari sewa).';
                        if (extraWrap) extraWrap.hidden = true;
                        if (confirmCheckbox) confirmCheckbox.checked = false;
                        return;
                    }

                    const newTotal = dailyRate * days;
                    const selisih = Math.round(newTotal - netPaid);

                    calcTitle.textContent = 'Durasi baru: ' + days + ' hari • Total baru: ' + formatRupiah(newTotal);

                    if (selisih > 0) {
                        const formattedDiff = formatRupiah(selisih);
                        calcBox.className = 'notice warning';
                        calcDetail.textContent = 'Durasi bertambah — terdapat kekurangan bayar sebesar ' + formattedDiff + '. Konfirmasikan penerimaan pembayaran di bawah sebelum menyimpan.';
                        if (confirmLabel) {
                            confirmLabel.textContent = 'Saya telah menerima tambahan pembayaran sebesar ' + formattedDiff + '.';
                        }
                        if (extraWrap) extraWrap.hidden = false;
                    } else if (selisih < 0) {
                        const kelebihan = formatRupiah(Math.abs(selisih));
                        calcBox.className = 'notice';
                        calcDetail.textContent = 'Kelebihan bayar ' + kelebihan + ' akan otomatis masuk antrean menu Refund.';
                        if (extraWrap) extraWrap.hidden = true;
                        if (confirmCheckbox) confirmCheckbox.checked = false;
                    } else {
                        calcBox.className = 'notice success';
                        calcDetail.textContent = 'Durasi tetap — tidak ada selisih biaya.';
                        if (extraWrap) extraWrap.hidden = true;
                        if (confirmCheckbox) confirmCheckbox.checked = false;
                    }
                }

                startInput?.addEventListener('change', updateSummary);
                endInput?.addEventListener('change', updateSummary);
                form.addEventListener('date-range:change', updateSummary);
                updateSummary();
            })();
        </script>
        @endpush
    @endif
</x-layouts.staff>
