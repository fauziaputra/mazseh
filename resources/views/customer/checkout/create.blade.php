<x-layouts.app :title="'Checkout Sewa ' . $car->merk_model . ' | MAZSEH'">
    <div class="container">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <a href="{{ route('catalog.show', $car->slug) }}">{{ $car->merk_model }}</a>
                <x-icon name="chevron" />
                <span>Lengkapi rencana perjalanan</span>
            </div>
            <div class="page-title">
                <h1>Lengkapi rencana perjalanan</h1>
                <p>Periksa detail jadwal, titik penjemputan, dan dokumen identitas Anda.</p>
            </div>
        </div>

        <ol class="stepper" id="checkout-stepper">
            <li class="active" id="step-tab-1" aria-current="step"><b>1</b><span>Jadwal &amp; Lokasi</span></li>
            <li id="step-tab-2"><b>2</b><span>Data &amp; Dokumen</span></li>
            <li id="step-tab-3"><b>3</b><span>Konfirmasi</span></li>
        </ol>

        @if($errors->any())
            <div class="notice error error-summary" style="margin-bottom:24px;">
                <x-icon name="info" />
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <div class="two-col section-small">
            <div class="panel">
                <form id="checkout-form" action="{{ route('checkout.store', $car->slug) }}" method="POST" enctype="multipart/form-data" data-rental-range="1">
                    @csrf

                    <div id="checkout-step-error" class="notice error" role="alert" hidden style="margin-bottom:20px;">
                        <x-icon name="info" />
                        <span id="checkout-step-error-text"></span>
                    </div>

                    <!-- STEP 1: JADWAL & LOKASI -->
                    <div id="step-1" class="checkout-step-panel">
                        <h2 tabindex="-1" style="font-size:22px; margin-bottom:8px;">1. Jadwal &amp; Lokasi Jemput</h2>
                        <p class="panel-subtitle" style="margin-bottom:20px;">Tentukan waktu sewa, opsi sopir, dan alamat serah-terima unit.</p>

                        <div class="form-grid spaced">
                            <div class="field">
                                <label for="start">Tanggal ambil *</label>
                                <input
                                    id="start"
                                    name="start"
                                    type="date"
                                    value="{{ old('start', $start) }}"
                                    min="{{ now()->format('Y-m-d') }}"
                                    data-error="checkout-start-error"
                                    @error('start') aria-invalid="true" aria-describedby="checkout-start-error" data-server-error="{{ $message }}" @enderror
                                    required
                                >
                                <p id="checkout-start-error" class="form-error" @unless($errors->has('start')) hidden @endunless>@error('start'){{ $message }}@enderror</p>
                            </div>
                            <div class="field">
                                <label for="end">Tanggal kembali *</label>
                                <input
                                    id="end"
                                    name="end"
                                    type="date"
                                    value="{{ old('end', $end) }}"
                                    min="{{ \App\Services\RentalDateRangeService::minEndDate(old('start', $start)) }}"
                                    data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                                    data-error="checkout-end-error"
                                    @error('end') aria-invalid="true" aria-describedby="checkout-end-error" data-server-error="{{ $message }}" @enderror
                                    required
                                >
                                <p id="checkout-end-error" class="form-error" @unless($errors->has('end')) hidden @endunless>@error('end'){{ $message }}@enderror</p>
                            </div>
                            <div class="field">
                                <label for="waktu_ambil">Jam serah-terima *</label>
                                <input id="waktu_ambil" name="waktu_ambil" type="time" value="{{ old('waktu_ambil', '09:00') }}" required>
                            </div>
                            <div class="field">
                                <label for="opsi_pengemudi">Pilihan pengemudi *</label>
                                <select id="opsi_pengemudi" name="opsi_pengemudi">
                                    <option value="Lepas kunci" {{ old('opsi_pengemudi') === 'Lepas kunci' ? 'selected' : '' }}>Lepas kunci</option>
                                    <option value="Dengan sopir" {{ old('opsi_pengemudi') === 'Dengan sopir' ? 'selected' : '' }}>Dengan sopir (+Rp200.000/hari)</option>
                                </select>
                            </div>
                            <div class="field full">
                                <label for="metode_pengambilan">Metode pengambilan unit *</label>
                                <select id="metode_pengambilan" name="metode_pengambilan">
                                    <option value="Ambil di pool MAZSEH" {{ old('metode_pengambilan') === 'Ambil di pool MAZSEH' ? 'selected' : '' }}>Ambil di pool MAZSEH ({{ $car->kota }})</option>
                                    <option value="Antar ke lokasi saya" {{ old('metode_pengambilan') === 'Antar ke lokasi saya' ? 'selected' : '' }}>Antar langsung ke lokasi saya</option>
                                </select>
                                <span
                                    id="delivery-selfdrive-hint"
                                    class="hint"
                                    @if(! (old('metode_pengambilan') === 'Antar ke lokasi saya' && old('opsi_pengemudi', 'Lepas kunci') === 'Lepas kunci')) hidden @endif
                                >Unit akan diantarkan tim MAZSEH ke titik lokasi Anda. Biaya antar di luar area pool (jika ada) dikonfirmasi sebelum keberangkatan.</span>
                            </div>
                            <div class="field full">
                                <label for="titik_jemput">Alamat / Titik jemput *</label>
                                <textarea
                                    id="titik_jemput"
                                    name="titik_jemput"
                                    rows="2"
                                    maxlength="500"
                                    autocomplete="street-address"
                                    aria-describedby="gps-status"
                                    data-pool-address="{{ 'Pool MAZSEH ' . $car->kota }}"
                                    placeholder="Nama jalan, nomor gedung, atau penanda lokasi penjemputan..."
                                    required
                                >{{ old('titik_jemput', Auth::user()->address ?? 'Pool MAZSEH ' . $car->kota) }}</textarea>
                            </div>
                        </div>

                        <!-- Titik Koordinat GPS Picker -->
                        <div class="coord-box">
                            <div class="coord-box-info">
                                <strong>Titik Koordinat GPS (Opsional)</strong>
                                <span class="muted" style="display:block;">Klik tombol GPS untuk mengisi alamat &amp; titik koordinat pengantaran secara otomatis.</span>
                                <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:6px;">
                                    <span>Lat: <strong id="lat-display">{{ old('latitude') ?: '-' }}</strong></span>
                                    <span>Long: <strong id="long-display">{{ old('longitude') ?: '-' }}</strong></span>
                                </div>
                                <p id="gps-status" class="gps-status{{ old('latitude') && old('longitude') ? ' is-success' : '' }}" role="status" aria-live="polite">
                                    @if(old('latitude') && old('longitude'))
                                        Koordinat GPS sudah tersimpan. Anda dapat memperbarui GPS atau mengubah alamat secara manual.
                                    @else
                                        Belum menggunakan GPS. Anda dapat mengisi alamat manual atau menekan tombol GPS.
                                    @endif
                                </p>
                            </div>
                            <button
                                type="button"
                                class="btn btn-outline btn-small"
                                id="btn-get-gps"
                                data-reverse-geocode-url="{{ route('checkout.reverse-geocode') }}"
                                style="gap:6px; flex-shrink:0;"
                            >
                                <x-icon name="pin" style="--od-icon-size:16px;" />
                                <span>Gunakan GPS Saya</span>
                            </button>
                        </div>
                        <input type="hidden" id="latitude" name="latitude" value="{{ old('latitude') }}">
                        <input type="hidden" id="longitude" name="longitude" value="{{ old('longitude') }}">

                        <div class="button-row" style="margin-top:24px;">
                            <button type="button" class="btn btn-primary" id="btn-to-step-2">
                                <span>Lanjutkan ke Data & Dokumen</span>
                                <x-icon name="arrow" />
                            </button>
                        </div>
                    </div>

                    <!-- STEP 2: DATA PENYEWA & UPLOAD DOKUMEN -->
                    <div id="step-2" class="checkout-step-panel" style="display:none;">
                        <h2 tabindex="-1" style="font-size:22px; margin-bottom:8px;">2. Data Penyewa &amp; Dokumen KTP / SIM</h2>
                        <p class="panel-subtitle" style="margin-bottom:20px;">Sesuai regulasi rental mobil, penyewa wajib melampirkan identitas KTP dan SIM A yang berlaku.</p>

                        <div class="form-grid spaced">
                            <div class="field">
                                <label for="name">Nama lengkap *</label>
                                <input id="name" name="name" type="text" value="{{ old('name', Auth::user()->name) }}" required>
                            </div>
                            <div class="field">
                                <label for="email">Alamat email *</label>
                                <input id="email" name="email" type="email" value="{{ old('email', Auth::user()->email) }}" required>
                            </div>
                            <div class="field">
                                <label for="phone">Nomor telepon / WhatsApp *</label>
                                <input id="phone" name="phone" type="tel" value="{{ old('phone', Auth::user()->phone) }}" required>
                            </div>
                            <div class="field">
                                <label for="sim_number">Nomor SIM A *</label>
                                <input id="sim_number" name="sim_number" type="text" value="{{ old('sim_number', Auth::user()->sim_number) }}" placeholder="Contoh: 1234-5678-901234" required>
                            </div>
                        </div>

                        <!-- Document Upload Grid -->
                        @php
                            $isVerifiedDoc = $document && $document->status_verifikasi === 'disetujui';
                            $requireKtpUpload = ! $isVerifiedDoc && blank($document?->file_ktp);
                            $requireSimUpload = ! $isVerifiedDoc && blank($document?->file_sim);
                        @endphp
                        <div style="margin-top:24px;">
                            <label style="font-weight:600; font-size:14px; margin-bottom:12px; display:block;">Unggah Dokumen Identitas (KTP &amp; SIM)</label>

                            @if($document?->isVerifiedWithPurgedFiles())
                                <div class="notice success" style="margin-bottom:16px;">
                                    <x-icon name="check" />
                                    <span>Dokumen identitas Anda sudah <strong>Terverifikasi &amp; Disetujui</strong> dan foto telah dihapus otomatis demi privasi. Anda tidak perlu mengunggah ulang.</span>
                                </div>
                            @elseif($isVerifiedDoc)
                                <div class="notice success" style="margin-bottom:16px;">
                                    <x-icon name="check" />
                                    <span>Dokumen identitas Anda sudah <strong>Terverifikasi &amp; Disetujui</strong> sebelumnya. Anda tidak perlu mengunggah ulang kecuali ingin memperbarui.</span>
                                </div>
                            @elseif($document?->status_verifikasi === 'belum_upload' && filled($document->catatan_verifikasi))
                                <div class="notice warning" style="margin-bottom:16px;">
                                    <x-icon name="info" />
                                    <span><strong>Permintaan Upload Ulang dari Staf:</strong> {{ $document->catatan_verifikasi }}</span>
                                </div>
                            @endif

                            <div class="form-grid">
                                <div class="field">
                                    <label for="file_ktp">Foto KTP Asli @if($requireKtpUpload) * @endif</label>
                                    <div class="doc-upload-box">
                                        <input type="file" name="file_ktp" id="file_ktp" accept="image/jpeg,image/png,image/webp" @if($requireKtpUpload) required @endif data-compress-image data-max-dimension="1600" data-quality="0.85" data-max-bytes="3145728" style="border:0; padding:0; background:transparent;">
                                        <span class="hint" style="margin-top:6px; display:block;">Format JPG, PNG, atau WebP (Maks 3MB, otomatis dikompresi)</span>
                                        @if($document && $document->file_ktp)
                                            <div style="margin-top:10px;">
                                                <span class="badge {{ $document->status_badge_class }}">KTP: {{ $document->status_label }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div class="field">
                                    <label for="file_sim">Foto SIM A Asli @if($requireSimUpload) * @endif</label>
                                    <div class="doc-upload-box">
                                        <input type="file" name="file_sim" id="file_sim" accept="image/jpeg,image/png,image/webp" @if($requireSimUpload) required @endif data-compress-image data-max-dimension="1600" data-quality="0.85" data-max-bytes="3145728" style="border:0; padding:0; background:transparent;">
                                        <span class="hint" style="margin-top:6px; display:block;">Format JPG, PNG, atau WebP (Maks 3MB, otomatis dikompresi)</span>
                                        @if($document && $document->file_sim)
                                            <div style="margin-top:10px;">
                                                <span class="badge {{ $document->status_badge_class }}">SIM: {{ $document->status_label }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="field full" style="margin-top:16px;">
                            <label for="catatan">Catatan / Permintaan Khusus</label>
                            <textarea id="catatan" name="catatan" rows="2" placeholder="Contoh: Tolong siapkan mobil bersih di lobby jam 09.00 tepat.">{{ old('catatan') }}</textarea>
                        </div>

                        <div class="button-row" style="margin-top:24px;">
                            <button type="button" class="btn btn-outline" id="btn-back-to-step-1">
                                <x-icon name="back" />
                                <span>Kembali</span>
                            </button>
                            <button type="button" class="btn btn-primary" id="btn-to-step-3">
                                <span>Lanjutkan ke Konfirmasi</span>
                                <x-icon name="arrow" />
                            </button>
                        </div>
                    </div>

                    <!-- STEP 3: KONFIRMASI PESANAN -->
                    <div id="step-3" class="checkout-step-panel" style="display:none;">
                        <h2 tabindex="-1" style="font-size:22px; margin-bottom:8px;">3. Periksa Kembali Pesanan</h2>
                        <p class="panel-subtitle" style="margin-bottom:20px;">Pastikan data jadwal, penjemputan, dan rincian sewa Anda telah sesuai sebelum mengirim pesanan.</p>

                        <div class="spaced">
                            <div class="summary-line">
                                <span>Penyewa</span>
                                <strong id="conf-name">{{ Auth::user()->name }}</strong>
                            </div>
                            <div class="summary-line">
                                <span>Kontak</span>
                                <strong id="conf-phone">{{ Auth::user()->phone ?? '-' }}</strong>
                            </div>
                            <div class="summary-line">
                                <span>Layanan Sopir</span>
                                <strong id="conf-service">Lepas kunci</strong>
                            </div>
                            <div class="summary-line">
                                <span>Metode & Lokasi Jemput</span>
                                <strong id="conf-pickup">Pool MAZSEH</strong>
                            </div>
                            <div class="summary-line" id="conf-gps-row" hidden>
                                <span>Koordinat GPS</span>
                                <strong id="conf-gps">-</strong>
                            </div>
                            <div class="summary-line">
                                <span>Jadwal &amp; Durasi</span>
                                <strong id="conf-schedule">-</strong>
                            </div>
                            <div class="summary-line">
                                <span>Estimasi Total Biaya</span>
                                <strong id="conf-total">-</strong>
                            </div>
                        </div>

                        <hr class="rule">

                        <div class="notice">
                            <x-icon name="info" />
                            <span>Setelah pesanan dibuat, Anda akan diarahkan ke tahap pembayaran instan via Transfer Bank, QRIS, atau Bayar di Kasir.</span>
                        </div>

                        <label class="check-label spaced">
                            <input type="checkbox" name="consent" required checked>
                            <span>Saya telah memeriksa rincian data sewa dan menyetujui ketentuan pemesanan armada MAZSEH.</span>
                        </label>

                        <div class="button-row" style="margin-top:24px;">
                            <button type="button" class="btn btn-outline" id="btn-back-to-step-2">
                                <x-icon name="back" />
                                <span>Kembali</span>
                            </button>
                            <button type="submit" id="btn-submit-checkout" class="btn btn-primary" style="padding-inline:28px;">
                                <span>Kirim Pesanan &amp; Lanjut Bayar</span>
                                <x-icon name="arrow" />
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Sticky Booking Summary -->
            <x-booking-summary
                :car="$car"
                :start="old('start', $start)"
                :end="old('end', $end)"
                :time="old('waktu_ambil', '09:00')"
                :service="old('opsi_pengemudi', 'Lepas kunci')"
            />
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const form = document.getElementById('checkout-form');
            const submitBtn = document.getElementById('btn-submit-checkout');
            const errorBox = document.getElementById('checkout-step-error');
            const errorText = document.getElementById('checkout-step-error-text');

            const steps = [
                { num: 1, panel: document.getElementById('step-1'), tab: document.getElementById('step-tab-1') },
                { num: 2, panel: document.getElementById('step-2'), tab: document.getElementById('step-tab-2') },
                { num: 3, panel: document.getElementById('step-3'), tab: document.getElementById('step-tab-3') },
            ];

            function hideStepError() {
                if (errorBox) {
                    errorBox.hidden = true;
                }
            }

            function showStepError(message) {
                if (errorBox && errorText) {
                    errorText.textContent = message;
                    errorBox.hidden = false;
                }
            }

            function showStep(stepNumber, moveFocus) {
                steps.forEach(function (step) {
                    const isActive = step.num === stepNumber;
                    step.panel.style.display = isActive ? 'block' : 'none';
                    step.tab.classList.toggle('active', isActive);
                    if (isActive) {
                        step.tab.setAttribute('aria-current', 'step');
                        if (moveFocus) {
                            const heading = step.panel.querySelector('h2');
                            if (heading) heading.focus({ preventScroll: true });
                        }
                    } else {
                        step.tab.removeAttribute('aria-current');
                    }
                });
                window.scrollTo({ top: 120, behavior: 'smooth' });
            }

            function getFieldLabel(field) {
                const label = field.id ? form.querySelector('label[for="' + CSS.escape(field.id) + '"]') : null;
                return label ? label.textContent.replace('*', '').trim() : (field.name || 'isian wajib');
            }

            function validatePanel(panel) {
                hideStepError();
                const fields = panel.querySelectorAll('input, select, textarea');
                for (const field of fields) {
                    if (!field.checkValidity()) {
                        field.setAttribute('aria-invalid', 'true');
                        const label = getFieldLabel(field);
                        const hint = field.type === 'file'
                            ? 'Mohon unggah berkas "' + label + '" terlebih dahulu sebelum melanjutkan.'
                            : (field.validity.customError && field.validationMessage
                                ? field.validationMessage
                                : 'Mohon lengkapi "' + label + '" dengan benar sebelum melanjutkan.');
                        showStepError(hint);
                        field.focus();
                        field.reportValidity();
                        return false;
                    }
                    if (field.id === 'start' || field.id === 'end') {
                        field.setAttribute('aria-invalid', 'false');
                    } else {
                        field.removeAttribute('aria-invalid');
                    }
                }
                return true;
            }

            function syncStepErrorAfterEdit(target) {
                if (!(target instanceof HTMLElement)) return;
                if (target.id === 'start' || target.id === 'end') {
                    if (!steps[0].panel.querySelector('[aria-invalid="true"]')) {
                        hideStepError();
                    }
                    return;
                }
                if (target.hasAttribute('aria-invalid') && 'validity' in target && target.validity.valid) {
                    target.removeAttribute('aria-invalid');
                    hideStepError();
                }
            }

            form.addEventListener('input', function (event) {
                syncStepErrorAfterEdit(event.target);
            });
            form.addEventListener('change', function (event) {
                syncStepErrorAfterEdit(event.target);
            });
            form.addEventListener('date-range:change', function (event) {
                if (event.detail?.valid && !steps[0].panel.querySelector('[aria-invalid="true"]')) {
                    hideStepError();
                }
                updateBookingSummary();
            });

            // Jika submit terhambat field tidak valid di langkah yang sedang tersembunyi, buka langkah tsb dan fokuskan field-nya
            let handlingHiddenInvalid = false;
            form.addEventListener('invalid', function (event) {
                if (handlingHiddenInvalid) {
                    event.preventDefault();
                    return;
                }
                const field = event.target;
                if (!(field instanceof HTMLElement)) return;
                const ownerStep = steps.find(function (step) {
                    return step.panel.contains(field);
                });
                if (ownerStep && ownerStep.panel.style.display === 'none') {
                    handlingHiddenInvalid = true;
                    event.preventDefault();
                    showStep(ownerStep.num, false);
                    requestAnimationFrame(function () {
                        validatePanel(ownerStep.panel);
                        handlingHiddenInvalid = false;
                    });
                }
            }, true);

            form.addEventListener('submit', function (event) {
                for (const step of steps) {
                    const invalidField = step.panel.querySelector(':invalid');
                    if (invalidField) {
                        event.preventDefault();
                        showStep(step.num, false);
                        validatePanel(step.panel);
                        return;
                    }
                }
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
            });

            // Live sync ringkasan sewa (sidebar + Step 3)
            const startInput = document.getElementById('start');
            const endInput = document.getElementById('end');
            const timeInput = document.getElementById('waktu_ambil');
            const driverSelect = document.getElementById('opsi_pengemudi');
            const summaryAside = document.getElementById('booking-summary');
            const summaryPickupDate = document.getElementById('summary-pickup-date');
            const summaryPickupTime = document.getElementById('summary-pickup-time');
            const summaryReturnDate = document.getElementById('summary-return-date');
            const summaryReturnTime = document.getElementById('summary-return-time');
            const summaryRentalLabel = document.getElementById('summary-rental-label');
            const summaryRentalTotal = document.getElementById('summary-rental-total');
            const summaryDriverLabel = document.getElementById('summary-driver-label');
            const summaryDriverTotal = document.getElementById('summary-driver-total');
            const summaryGrandTotal = document.getElementById('summary-grand-total');
            const confSchedule = document.getElementById('conf-schedule');
            const confTotal = document.getElementById('conf-total');

            const rupiahFormatter = new Intl.NumberFormat('id-ID');
            const shortDateUtcFormatter = new Intl.DateTimeFormat('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                timeZone: 'UTC',
            });

            function formatRupiah(amount) {
                return 'Rp' + rupiahFormatter.format(Math.round(amount));
            }

            function parseIsoParts(iso) {
                const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec((iso || '').trim());
                if (!match) {
                    return null;
                }
                return [Number(match[1]), Number(match[2]), Number(match[3])];
            }

            function diffPlainDays(startStr, endStr) {
                if (!startStr || !endStr) {
                    return null;
                }
                if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
                    try {
                        const startDate = Temporal.PlainDate.from(startStr);
                        const endDate = Temporal.PlainDate.from(endStr);
                        return startDate.until(endDate, { largestUnit: 'days' }).days;
                    } catch (_) {
                        return null;
                    }
                }
                const startParts = parseIsoParts(startStr);
                const endParts = parseIsoParts(endStr);
                if (!startParts || !endParts) {
                    return null;
                }
                const startUtc = Date.UTC(startParts[0], startParts[1] - 1, startParts[2]);
                const endUtc = Date.UTC(endParts[0], endParts[1] - 1, endParts[2]);
                return Math.round((endUtc - startUtc) / 86400000);
            }

            function formatShortDate(iso) {
                if (!iso) {
                    return '-';
                }
                if (typeof Temporal !== 'undefined' && Temporal.PlainDate) {
                    try {
                        return Temporal.PlainDate.from(iso).toLocaleString('id-ID', {
                            day: '2-digit',
                            month: 'short',
                            year: 'numeric',
                        });
                    } catch (_) {}
                }
                const parts = parseIsoParts(iso);
                if (!parts) {
                    return iso;
                }
                return shortDateUtcFormatter.format(new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])));
            }

            function formatPickupTime(rawTime) {
                const trimmed = (rawTime || '').trim();
                if (!trimmed) {
                    return '09:00';
                }
                if (typeof Temporal !== 'undefined' && Temporal.PlainTime) {
                    try {
                        return Temporal.PlainTime.from(trimmed).toString({ smallestUnit: 'minute' });
                    } catch (_) {}
                }
                const match = /^(\d{2}:\d{2})/.exec(trimmed);
                return match ? match[1] : trimmed;
            }

            function computeRentalPricing() {
                const dailyRate = Number(summaryAside?.dataset.dailyRate || 0);
                const driverFee = Number(summaryAside?.dataset.driverFee || 200000);
                const startIso = startInput ? startInput.value : '';
                const endIso = endInput ? endInput.value : '';
                const rawDays = diffPlainDays(startIso, endIso);
                const isValidRange = rawDays !== null && rawDays >= 1
                    && (!startInput || startInput.validity.valid)
                    && (!endInput || endInput.validity.valid);
                const days = isValidRange ? rawDays : null;
                const timeText = formatPickupTime(timeInput ? timeInput.value : '09:00');
                const isWithDriver = Boolean(driverSelect && driverSelect.value === 'Dengan sopir');
                const rentalTotal = days !== null ? dailyRate * days : null;
                const driverTotal = days !== null ? (isWithDriver ? driverFee * days : 0) : null;
                const grandTotal = (rentalTotal !== null && driverTotal !== null) ? rentalTotal + driverTotal : null;

                return {
                    startIso,
                    endIso,
                    timeText,
                    isValidRange,
                    days,
                    dailyRate,
                    rentalTotal,
                    isWithDriver,
                    driverTotal,
                    grandTotal,
                };
            }

            function updateBookingSummary() {
                const pricing = computeRentalPricing();
                const dayLabel = pricing.days !== null ? String(pricing.days) : '-';
                if (summaryPickupDate) summaryPickupDate.textContent = formatShortDate(pricing.startIso);
                if (summaryPickupTime) summaryPickupTime.textContent = pricing.timeText + ' WIB';
                if (summaryReturnDate) summaryReturnDate.textContent = formatShortDate(pricing.endIso);
                if (summaryReturnTime) summaryReturnTime.textContent = pricing.timeText + ' WIB';
                if (summaryRentalLabel) summaryRentalLabel.textContent = formatRupiah(pricing.dailyRate) + ' × ' + dayLabel + ' hari';
                if (summaryRentalTotal) summaryRentalTotal.textContent = pricing.rentalTotal !== null ? formatRupiah(pricing.rentalTotal) : '-';
                if (summaryDriverLabel) summaryDriverLabel.textContent = pricing.isWithDriver ? 'Sopir × ' + dayLabel + ' hari' : 'Sopir';
                if (summaryDriverTotal) summaryDriverTotal.textContent = pricing.isWithDriver ? (pricing.driverTotal !== null ? formatRupiah(pricing.driverTotal) : '-') : 'Tidak dipilih';
                if (summaryGrandTotal) summaryGrandTotal.textContent = pricing.grandTotal !== null ? formatRupiah(pricing.grandTotal) : '-';
                return pricing;
            }

            [startInput, endInput, timeInput, driverSelect].forEach(function (control) {
                if (!control) return;
                control.addEventListener('input', updateBookingSummary);
                control.addEventListener('change', updateBookingSummary);
            });

            window.addEventListener('pageshow', function () {
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
                updateBookingSummary();
                syncDeliverySelfDriveHint();
            });

            // GPS picker + Reverse Geocoding auto-fill
            const btnGps = document.getElementById('btn-get-gps');
            const pickupMethod = document.getElementById('metode_pengambilan');
            const pickupInput = document.getElementById('titik_jemput');
            const latInput = document.getElementById('latitude');
            const lngInput = document.getElementById('longitude');
            const latDisplay = document.getElementById('lat-display');
            const lngDisplay = document.getElementById('long-display');
            const gpsStatus = document.getElementById('gps-status');
            const deliverySelfDriveHint = document.getElementById('delivery-selfdrive-hint');
            const poolAddress = pickupInput ? (pickupInput.dataset.poolAddress || 'Pool MAZSEH') : 'Pool MAZSEH';
            const reverseGeocodeUrl = btnGps ? (btnGps.dataset.reverseGeocodeUrl || '') : '';

            function syncDeliverySelfDriveHint() {
                if (!deliverySelfDriveHint || !pickupMethod || !driverSelect) {
                    return;
                }
                deliverySelfDriveHint.hidden = !(
                    pickupMethod.value === 'Antar ke lokasi saya' &&
                    driverSelect.value === 'Lepas kunci'
                );
            }

            let addressFilledByGps = false;
            let gpsAbortController = null;

            function setGpsStatus(message, tone) {
                if (!gpsStatus) {
                    return;
                }
                gpsStatus.textContent = message;
                gpsStatus.classList.remove('is-success', 'is-warning', 'is-error');
                if (tone === 'success' || tone === 'warning' || tone === 'error') {
                    gpsStatus.classList.add('is-' + tone);
                }
            }

            function setGpsButton(label, iconName, disabled) {
                if (!btnGps) {
                    return;
                }
                btnGps.disabled = Boolean(disabled);
                const iconPaths = {
                    pin: '<path d="M12 21s-6-5.3-6-10.2a6 6 0 1 1 12 0C18 15.7 12 21 12 21Z"/><circle cx="12" cy="10.8" r="2.2"/>',
                    check: '<path d="m5 12 4 4L19 6"/>',
                };
                const svgPath = iconPaths[iconName] || iconPaths.pin;
                btnGps.innerHTML = '';
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('class', 'od-icon');
                svg.setAttribute('style', '--od-icon-size:16px');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-linecap', 'round');
                svg.setAttribute('stroke-linejoin', 'round');
                svg.setAttribute('aria-hidden', 'true');
                svg.innerHTML = svgPath;
                const span = document.createElement('span');
                span.textContent = label;
                btnGps.appendChild(svg);
                btnGps.appendChild(span);
            }

            function applyPickupAddressFromGps(addressText) {
                if (!pickupInput) {
                    return;
                }
                pickupInput.value = addressText;
                addressFilledByGps = true;
                pickupInput.removeAttribute('aria-invalid');
                hideStepError();
                pickupInput.dispatchEvent(new Event('input', { bubbles: true }));
            }

            if (pickupInput) {
                pickupInput.addEventListener('input', function (event) {
                    if (event.isTrusted) {
                        addressFilledByGps = false;
                    }
                });
            }

            if (pickupMethod) {
                pickupMethod.addEventListener('change', function () {
                    if (pickupMethod.value === 'Ambil di pool MAZSEH' && addressFilledByGps) {
                        if (pickupInput) {
                            pickupInput.value = poolAddress;
                            pickupInput.removeAttribute('aria-invalid');
                        }
                        if (latInput) latInput.value = '';
                        if (lngInput) lngInput.value = '';
                        if (latDisplay) latDisplay.textContent = '-';
                        if (lngDisplay) lngDisplay.textContent = '-';
                        addressFilledByGps = false;
                        setGpsButton('Gunakan GPS Saya', 'pin', false);
                        setGpsStatus('Metode diubah ke Ambil di pool. Alamat kembali ke lokasi pool.', 'neutral');
                    }
                    syncDeliverySelfDriveHint();
                });
            }

            if (driverSelect) {
                driverSelect.addEventListener('change', syncDeliverySelfDriveHint);
            }

            if (btnGps) {
                btnGps.addEventListener('click', function () {
                    const isLocalHost = location.hostname === 'localhost' || location.hostname === '127.0.0.1';
                    if (!window.isSecureContext && !isLocalHost) {
                        setGpsButton('Butuh HTTPS/Localhost', 'pin', false);
                        setGpsStatus('GPS hanya aktif melalui HTTPS atau localhost. Silakan isi alamat penjemputan secara manual.', 'error');
                        return;
                    }

                    if (!navigator.geolocation) {
                        setGpsButton('GPS Tidak Didukung', 'pin', false);
                        setGpsStatus('Browser Anda tidak mendukung fitur GPS. Silakan isi alamat penjemputan secara manual.', 'error');
                        return;
                    }

                    setGpsButton('Mendeteksi GPS...', 'pin', true);
                    setGpsStatus('Mendeteksi posisi GPS perangkat Anda...', 'neutral');

                    navigator.geolocation.getCurrentPosition(
                        async function (pos) {
                            const lat = pos.coords.latitude.toFixed(6);
                            const lng = pos.coords.longitude.toFixed(6);

                            if (latInput) latInput.value = lat;
                            if (lngInput) lngInput.value = lng;
                            if (latDisplay) latDisplay.textContent = lat;
                            if (lngDisplay) lngDisplay.textContent = lng;

                            if (pickupMethod && pickupMethod.value !== 'Antar ke lokasi saya') {
                                pickupMethod.value = 'Antar ke lokasi saya';
                            }
                            syncDeliverySelfDriveHint();

                            if (!reverseGeocodeUrl) {
                                applyPickupAddressFromGps('Lokasi GPS (' + lat + ', ' + lng + ')');
                                setGpsButton('Perbarui GPS', 'check', false);
                                setGpsStatus('Koordinat GPS tersimpan. Silakan tambahkan detail patokan alamat.', 'success');
                                return;
                            }

                            setGpsButton('Mencari alamat...', 'pin', true);
                            setGpsStatus('Koordinat ditemukan. Mengambil nama alamat otomatis...', 'neutral');

                            if (gpsAbortController) {
                                gpsAbortController.abort();
                            }
                            gpsAbortController = new AbortController();

                            try {
                                const query = '?latitude=' + encodeURIComponent(lat) + '&longitude=' + encodeURIComponent(lng);
                                const response = await fetch(reverseGeocodeUrl + query, {
                                    method: 'GET',
                                    headers: {
                                        'Accept': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                    },
                                    credentials: 'same-origin',
                                    signal: gpsAbortController.signal,
                                });

                                if (response.ok) {
                                    const data = await response.json();
                                    if (data && data.ok && data.address) {
                                        applyPickupAddressFromGps(data.address);
                                        setGpsButton('Perbarui GPS', 'check', false);
                                        setGpsStatus('Alamat & koordinat GPS terisi otomatis. Anda tetap dapat menambahkan patokan lokasi.', 'success');
                                        return;
                                    }

                                    const currentVal = pickupInput ? pickupInput.value.trim() : '';
                                    if (!currentVal || currentVal === poolAddress) {
                                        applyPickupAddressFromGps('Lokasi GPS (' + lat + ', ' + lng + ')');
                                    }
                                    setGpsButton('Perbarui GPS', 'check', false);
                                    setGpsStatus((data && data.message) || 'Koordinat GPS tersimpan, namun nama jalan belum ditemukan. Silakan lengkapi alamat secara manual.', 'warning');
                                    return;
                                }

                                throw new Error('HTTP ' + response.status);
                            } catch (fetchErr) {
                                if (fetchErr && fetchErr.name === 'AbortError') {
                                    return;
                                }
                                const currentVal = pickupInput ? pickupInput.value.trim() : '';
                                if (!currentVal || currentVal === poolAddress) {
                                    applyPickupAddressFromGps('Lokasi GPS (' + lat + ', ' + lng + ')');
                                }
                                setGpsButton('Perbarui GPS', 'check', false);
                                setGpsStatus('Koordinat GPS tersimpan, namun layanan alamat otomatis sedang tidak tersedia. Silakan lengkapi alamat secara manual.', 'warning');
                            }
                        },
                        function (err) {
                            setGpsButton('Coba Lagi GPS', 'pin', false);
                            let message = 'GPS gagal dideteksi. Silakan isi alamat penjemputan secara manual.';
                            if (err && err.code === 1) {
                                message = 'Izin lokasi ditolak browser. Aktifkan izin lokasi di browser atau isi alamat secara manual.';
                            } else if (err && err.code === 2) {
                                message = 'Lokasi tidak dapat dideteksi. Pastikan layanan lokasi perangkat aktif atau isi alamat manual.';
                            } else if (err && err.code === 3) {
                                message = 'Waktu deteksi GPS habis. Silakan coba lagi atau isi alamat penjemputan secara manual.';
                            }
                            setGpsStatus(message, 'error');
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 10000,
                            maximumAge: 60000,
                        }
                    );
                });
            }

            // Stepper transitions
            document.getElementById('btn-to-step-2').addEventListener('click', function() {
                if (!validatePanel(steps[0].panel)) return;
                showStep(2, true);
            });

            document.getElementById('btn-back-to-step-1').addEventListener('click', function() {
                hideStepError();
                showStep(1, true);
            });

            document.getElementById('btn-to-step-3').addEventListener('click', function() {
                if (!validatePanel(steps[1].panel)) return;
                document.getElementById('conf-name').textContent = document.getElementById('name').value;
                document.getElementById('conf-phone').textContent = document.getElementById('phone').value;
                document.getElementById('conf-service').textContent = document.getElementById('opsi_pengemudi').value;
                document.getElementById('conf-pickup').textContent = document.getElementById('metode_pengambilan').value + ' (' + document.getElementById('titik_jemput').value + ')';
                const confGpsRow = document.getElementById('conf-gps-row');
                const confGps = document.getElementById('conf-gps');
                const latVal = latInput ? latInput.value.trim() : '';
                const lngVal = lngInput ? lngInput.value.trim() : '';
                if (confGpsRow && confGps) {
                    if (latVal && lngVal) {
                        confGps.textContent = latVal + ', ' + lngVal;
                        confGpsRow.hidden = false;
                    } else {
                        confGpsRow.hidden = true;
                    }
                }
                const pricing = updateBookingSummary();
                if (confSchedule) {
                    confSchedule.textContent = formatShortDate(pricing.startIso) + ' – ' + formatShortDate(pricing.endIso) + ' (' + (pricing.days ?? '-') + ' hari, ' + pricing.timeText + ' WIB)';
                }
                if (confTotal) {
                    confTotal.textContent = pricing.grandTotal !== null ? formatRupiah(pricing.grandTotal) : '-';
                }
                showStep(3, true);
            });

            document.getElementById('btn-back-to-step-2').addEventListener('click', function() {
                hideStepError();
                showStep(2, true);
            });

            updateBookingSummary();
            syncDeliverySelfDriveHint();
        })();
    </script>
    @endpush
</x-layouts.app>
