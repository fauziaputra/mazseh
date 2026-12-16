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
                <form id="checkout-form" action="{{ route('checkout.store', $car->slug) }}" method="POST" enctype="multipart/form-data">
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
                                <input id="start" name="start" type="date" value="{{ old('start', $start) }}" min="{{ now()->format('Y-m-d') }}" required>
                            </div>
                            <div class="field">
                                <label for="end">Tanggal kembali *</label>
                                <input id="end" name="end" type="date" value="{{ old('end', $end) }}" min="{{ now()->addDay()->format('Y-m-d') }}" required>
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
                :start="$start" 
                :end="$end" 
                :time="'09:00'" 
                :service="'Lepas kunci'" 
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
                            : 'Mohon lengkapi "' + label + '" dengan benar sebelum melanjutkan.';
                        showStepError(hint);
                        field.focus();
                        field.reportValidity();
                        return false;
                    }
                    field.removeAttribute('aria-invalid');
                }
                return true;
            }

            form.addEventListener('input', function (event) {
                const target = event.target;
                if (target instanceof HTMLElement && target.hasAttribute('aria-invalid') && typeof target.checkValidity === 'function' && target.checkValidity()) {
                    target.removeAttribute('aria-invalid');
                    hideStepError();
                }
            });
            form.addEventListener('change', function (event) {
                const target = event.target;
                if (target instanceof HTMLElement && target.hasAttribute('aria-invalid') && typeof target.checkValidity === 'function' && target.checkValidity()) {
                    target.removeAttribute('aria-invalid');
                    hideStepError();
                }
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

            window.addEventListener('pageshow', function () {
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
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
            const poolAddress = pickupInput ? (pickupInput.dataset.poolAddress || 'Pool MAZSEH') : 'Pool MAZSEH';
            const reverseGeocodeUrl = btnGps ? (btnGps.dataset.reverseGeocodeUrl || '') : '';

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
                });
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
                showStep(3, true);
            });

            document.getElementById('btn-back-to-step-2').addEventListener('click', function() {
                hideStepError();
                showStep(2, true);
            });
        })();
    </script>
    @endpush
</x-layouts.app>
