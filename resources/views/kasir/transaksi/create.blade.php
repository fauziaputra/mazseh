<x-layouts.staff title="Transaksi Walk-in" heading="Buat Transaksi Walk-in">
    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('kasir.transaksi.index') }}">Transaksi</a>
        <x-icon name="chevron" />
        <span>Buat Transaksi Walk-in</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Buat Transaksi Walk-in</h1>
            <p>Catat penyewaan langsung di loket untuk pelanggan terdaftar maupun pelanggan baru.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form id="walkin-form" action="{{ route('kasir.transaksi.store') }}" method="POST" enctype="multipart/form-data" class="two-col" data-rental-range="1">
        @csrf
        <input type="hidden" id="versi" name="versi" value="{{ old('versi') }}">

        <div>
            <section class="panel">
                <div class="panel-title">
                    <div>
                        <h2>Data Pelanggan</h2>
                        <p>Cari dan pilih pelanggan terdaftar, atau kosongkan untuk mendaftarkan pelanggan baru secara otomatis.</p>
                    </div>
                </div>

                <div class="form-grid">
                    @php($customerSearchDescribedBy = trim('customer-search-hint '.($errors->has('user_id') ? 'user-id-error' : '')))
                    <div class="field full">
                        <label for="customer_search">Pelanggan Terdaftar (Opsional)</label>
                        <span id="customer-search-hint" class="hint">Ketik minimal 2 karakter (nama, email, nomor HP/WA, atau nomor SIM). Kosongkan untuk membuat pelanggan baru.</span>
                        <input type="hidden" id="user_id" name="user_id" value="{{ $selectedCustomer['id'] ?? '' }}">

                        <div
                            class="customer-combobox"
                            id="customer-combobox"
                            data-search-url="{{ route('kasir.pelanggan.search') }}"
                            data-min-length="{{ \App\Http\Controllers\Kasir\TransaksiController::MIN_CUSTOMER_SEARCH_LENGTH }}"
                            data-selected-customer="{{ json_encode($selectedCustomer) }}"
                        >
                            <div class="customer-combobox-input-wrap" id="customer-search-wrap" @if($selectedCustomer) hidden @endif>
                                <x-icon name="search" class="customer-combobox-icon" />
                                <input
                                    id="customer_search"
                                    type="search"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-expanded="false"
                                    aria-controls="customer-search-listbox"
                                    aria-activedescendant=""
                                    aria-describedby="{{ $customerSearchDescribedBy }}"
                                    autocomplete="off"
                                    autocorrect="off"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    enterkeyhint="search"
                                    maxlength="100"
                                    placeholder="Cari nama, email, HP/WA, atau nomor SIM..."
                                    @error('user_id') aria-invalid="true" @enderror
                                >
                            </div>

                            <ul
                                id="customer-search-listbox"
                                class="customer-combobox-list"
                                role="listbox"
                                aria-label="Hasil pencarian pelanggan"
                                hidden
                            ></ul>

                            <div class="customer-selected-card" id="customer-selected-card" @unless($selectedCustomer) hidden @endunless>
                                <div class="customer-selected-info">
                                    <strong id="customer-selected-name">{{ $selectedCustomer['name'] ?? '' }}</strong>
                                    <span class="tiny muted" id="customer-selected-meta">
                                        @if($selectedCustomer)
                                            {{ $selectedCustomer['email'] }}@if(! empty($selectedCustomer['phone'])) &bull; {{ $selectedCustomer['phone'] }}@endif
                                        @endif
                                    </span>
                                </div>
                                <div class="customer-selected-actions">
                                    <span id="customer-selected-badge" class="badge{{ ! empty($selectedCustomer['doc_badge_class']) ? ' '.$selectedCustomer['doc_badge_class'] : '' }}">
                                        {{ $selectedCustomer['doc_label'] ?? 'Belum Upload' }}
                                    </span>
                                    <button
                                        type="button"
                                        id="customer-clear-btn"
                                        class="btn btn-outline btn-small customer-clear-btn"
                                        aria-label="Ganti pelanggan terpilih"
                                    >
                                        Ganti
                                    </button>
                                </div>
                            </div>

                            <p id="customer-search-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></p>
                        </div>

                        @error('user_id')<p id="user-id-error" class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="customer_name">Nama Pelanggan Baru</label>
                        <input id="customer_name" name="customer_name" type="text" maxlength="100" autocomplete="name" value="{{ old('customer_name') }}" placeholder="Wajib jika pelanggan baru" @error('customer_name') aria-invalid="true" @enderror>
                        @error('customer_name')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="customer_email">Email Pelanggan Baru</label>
                        <input id="customer_email" name="customer_email" type="email" maxlength="255" autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('customer_email') }}" placeholder="pelanggan@contoh.com" @error('customer_email') aria-invalid="true" @enderror>
                        @error('customer_email')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="customer_phone">Nomor Telepon / WA</label>
                        <input id="customer_phone" name="customer_phone" type="tel" maxlength="30" autocomplete="tel" value="{{ old('customer_phone') }}" placeholder="0812xxxxxxxx" @error('customer_phone') aria-invalid="true" @enderror>
                        @error('customer_phone')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="sim_number">Nomor SIM A <span aria-hidden="true">*</span></label>
                        <input id="sim_number" name="sim_number" type="text" maxlength="50" required autocorrect="off" spellcheck="false" value="{{ old('sim_number') }}" placeholder="SIM-A-xxxxxxxx" @error('sim_number') aria-invalid="true" @enderror>
                        @error('sim_number')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <hr class="rule">

                <div style="margin-bottom:16px;">
                    <strong class="small" style="display:block;">Dokumen Identitas KTP &amp; SIM (Opsional)</strong>
                    <p class="tiny muted" style="margin-top:4px;">Unggah foto KTP dan SIM A agar arsip dokumen pelanggan tercatat aman di sistem.</p>
                </div>

                <div id="customer-doc-notice" class="notice" style="margin-bottom:16px;" hidden>
                    <x-icon name="shield" />
                    <span id="customer-doc-notice-text"></span>
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label for="file_ktp">Foto KTP Asli</label>
                        <input id="file_ktp" name="file_ktp" type="file" accept="image/jpeg,image/png,image/webp" data-compress-image data-max-dimension="1600" data-quality="0.85" data-max-bytes="3145728">
                        <span class="hint">JPG, PNG, atau WebP (maks 3MB, otomatis dikompresi).</span>
                        @error('file_ktp')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="file_sim">Foto SIM A Asli</label>
                        <input id="file_sim" name="file_sim" type="file" accept="image/jpeg,image/png,image/webp" data-compress-image data-max-dimension="1600" data-quality="0.85" data-max-bytes="3145728">
                        <span class="hint">JPG, PNG, atau WebP (maks 3MB, otomatis dikompresi).</span>
                        @error('file_sim')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <label class="check-label" style="margin-bottom:0;">
                    <input type="checkbox" name="verifikasi_dokumen" value="1" @checked(old('verifikasi_dokumen', true))>
                    <span>KTP &amp; SIM fisik sudah diperiksa di loket &mdash; langsung tandai <strong>Disetujui</strong> bila kedua foto lengkap</span>
                </label>
            </section>

            <section class="panel">
                <div class="panel-title">
                    <div>
                        <h2>Jadwal &amp; Armada</h2>
                        <p>Tentukan unit armada yang tersedia, tanggal sewa, dan lokasi serah-terima.</p>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="field full">
                        <label for="id_mobil">Pilih Armada *</label>
                        <select id="id_mobil" name="id_mobil" required>
                            <option value="">-- Pilih Unit Tersedia --</option>
                            @foreach($cars as $car)
                                <option value="{{ $car->id_mobil }}"
                                        data-versi="{{ $car->versi }}"
                                        @selected((string) old('id_mobil') === (string) $car->id_mobil)>
                                    {{ $car->merk_model }} ({{ $car->plat_nomor }}) &mdash; {{ $car->formatted_price }}/hari
                                </option>
                            @endforeach
                        </select>
                        @error('id_mobil')<p class="form-error">{{ $message }}</p>@enderror
                        @error('mobil')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="start">Tanggal Mulai *</label>
                        <input
                            id="start"
                            name="start"
                            type="date"
                            min="{{ now()->format('Y-m-d') }}"
                            data-error="walkin-start-error"
                            data-min-error="Tanggal mulai sewa minimal hari ini."
                            data-required-error="Tanggal mulai sewa wajib diisi."
                            required
                            value="{{ old('start', now()->format('Y-m-d')) }}"
                            @error('start') aria-invalid="true" aria-describedby="walkin-start-error" data-server-error="{{ $message }}" @enderror
                        >
                        <p id="walkin-start-error" class="form-error" @unless($errors->has('start')) hidden @endunless>@error('start'){{ $message }}@enderror</p>
                    </div>

                    <div class="field">
                        <label for="end">Tanggal Selesai *</label>
                        <input
                            id="end"
                            name="end"
                            type="date"
                            min="{{ \App\Services\RentalDateRangeService::minEndDate(old('start', now()->format('Y-m-d'))) }}"
                            data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                            data-error="walkin-end-error"
                            data-range-error="Tanggal selesai sewa harus setelah tanggal mulai."
                            data-required-error="Tanggal selesai sewa wajib diisi."
                            required
                            value="{{ old('end', now()->addDays(2)->format('Y-m-d')) }}"
                            @error('end') aria-invalid="true" aria-describedby="walkin-end-error" data-server-error="{{ $message }}" @enderror
                        >
                        <p id="walkin-end-error" class="form-error" @unless($errors->has('end')) hidden @endunless>@error('end'){{ $message }}@enderror</p>
                    </div>

                    <div class="field">
                        <label for="waktu_ambil">Jam Ambil *</label>
                        <input id="waktu_ambil" name="waktu_ambil" type="time" required value="{{ old('waktu_ambil', '09:00') }}">
                        @error('waktu_ambil')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="opsi_pengemudi">Opsi Pengemudi *</label>
                        <select id="opsi_pengemudi" name="opsi_pengemudi" required>
                            <option value="Lepas kunci" @selected(old('opsi_pengemudi', 'Lepas kunci') === 'Lepas kunci')>Lepas kunci</option>
                            <option value="Dengan sopir" @selected(old('opsi_pengemudi') === 'Dengan sopir')>Dengan sopir (+Rp200.000/hari)</option>
                        </select>
                        @error('opsi_pengemudi')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field full">
                        <label for="metode_pengambilan">Metode Pengambilan *</label>
                        <select id="metode_pengambilan" name="metode_pengambilan" required>
                            <option value="Ambil di pool MAZSEH" @selected(old('metode_pengambilan', 'Ambil di pool MAZSEH') === 'Ambil di pool MAZSEH')>Ambil di pool MAZSEH</option>
                            <option value="Antar ke lokasi saya" @selected(old('metode_pengambilan') === 'Antar ke lokasi saya')>Antar ke lokasi pelanggan</option>
                        </select>
                        @error('metode_pengambilan')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field full">
                        <label for="titik_jemput">Titik Jemput / Lokasi Serah-Terima *</label>
                        <textarea id="titik_jemput" name="titik_jemput" rows="2" maxlength="500" required>{{ old('titik_jemput', 'Pool MAZSEH Klaten') }}</textarea>
                        @error('titik_jemput')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field full">
                        <label for="catatan">Catatan Tambahan</label>
                        <textarea id="catatan" name="catatan" rows="2" maxlength="500" placeholder="Opsional">{{ old('catatan') }}</textarea>
                        @error('catatan')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>
        </div>

        <aside class="panel sticky-panel">
            <h3>Pembayaran Loket</h3>
            <div class="field spaced">
                <label for="metode_pembayaran">Metode Pembayaran *</label>
                <select id="metode_pembayaran" name="metode_pembayaran" required>
                    <option value="Tunai di kasir" @selected(old('metode_pembayaran', 'Tunai di kasir') === 'Tunai di kasir')>Tunai di kasir</option>
                    <option value="QRIS" @selected(old('metode_pembayaran') === 'QRIS')>QRIS</option>
                    <option value="Transfer bank" @selected(old('metode_pembayaran') === 'Transfer bank')>Transfer bank</option>
                </select>
                @error('metode_pembayaran')<p class="form-error">{{ $message }}</p>@enderror
            </div>

            <div class="field">
                <label for="referensi_pembayaran">Nomor Referensi / Struk</label>
                <input id="referensi_pembayaran" name="referensi_pembayaran" type="text" maxlength="100" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('referensi_pembayaran') }}" placeholder="Opsional" @error('referensi_pembayaran') aria-invalid="true" @enderror>
                @error('referensi_pembayaran')<p class="form-error">{{ $message }}</p>@enderror
            </div>

            <label class="check-label">
                <input type="checkbox" name="langsung_lunas" value="1" @checked(old('langsung_lunas', true))>
                <span>Tandai pembayaran langsung <strong>Lunas</strong> &amp; konfirmasi pesanan sekarang</span>
            </label>

            <button type="submit" class="btn btn-primary wfull">
                <x-icon name="check" />
                <span>Simpan Transaksi Walk-in</span>
            </button>
            <a href="{{ route('kasir.transaksi.index') }}" class="btn btn-ghost wfull" style="margin-top:8px;">Batal</a>
        </aside>
    </form>

    @push('scripts')
    <script>
        (function () {
            const carSelect = document.getElementById('id_mobil');
            const versiInput = document.getElementById('versi');
            const userIdInput = document.getElementById('user_id');
            const combobox = document.getElementById('customer-combobox');
            const searchWrap = document.getElementById('customer-search-wrap');
            const searchInput = document.getElementById('customer_search');
            const listbox = document.getElementById('customer-search-listbox');
            const selectedCard = document.getElementById('customer-selected-card');
            const selectedName = document.getElementById('customer-selected-name');
            const selectedMeta = document.getElementById('customer-selected-meta');
            const selectedBadge = document.getElementById('customer-selected-badge');
            const clearBtn = document.getElementById('customer-clear-btn');
            const statusRegion = document.getElementById('customer-search-status');
            const simInput = document.getElementById('sim_number');
            const docNotice = document.getElementById('customer-doc-notice');
            const docNoticeText = document.getElementById('customer-doc-notice-text');

            const searchUrl = combobox?.dataset.searchUrl || '';
            const minLength = Number.parseInt(combobox?.dataset.minLength || '2', 10) || 2;
            const DEBOUNCE_MS = 250;

            let results = [];
            let activeIndex = -1;
            let lastQuery = '';
            let debounceTimer = 0;
            let fetchController = null;
            let requestSeq = 0;
            let autoFilledSim = '';

            function syncVersion() {
                const selected = carSelect?.options[carSelect.selectedIndex];
                if (versiInput && selected) {
                    versiInput.value = selected.dataset.versi ?? '';
                }
            }

            function announce(message) {
                if (!statusRegion) return;
                statusRegion.textContent = '';
                window.requestAnimationFrame(() => {
                    if (document.body.contains(statusRegion)) {
                        statusRegion.textContent = message;
                    }
                });
            }

            function formatMeta(customer) {
                return [customer.email, customer.phone].filter(Boolean).join(' • ');
            }

            function syncCustomerDocNotice(customer) {
                if (!docNotice || !docNoticeText) return;

                if (!customer) {
                    docNotice.hidden = true;
                    return;
                }

                const status = customer.doc_status || 'belum_upload';
                const label = customer.doc_label || 'Belum Upload';

                docNotice.className = 'notice ' + (status === 'disetujui' ? 'success' : 'warning');
                docNoticeText.textContent = status === 'disetujui'
                    ? 'Dokumen KTP & SIM pelanggan ini sudah Disetujui. Kosongkan unggahan di bawah kecuali ingin memperbarui.'
                    : 'Status dokumen KTP & SIM pelanggan ini: ' + label + '. Disarankan mengunggah foto KTP & SIM di loket.';
                docNotice.hidden = false;
            }

            function closeList() {
                if (!listbox || !searchInput) return;
                listbox.hidden = true;
                activeIndex = -1;
                searchInput.setAttribute('aria-expanded', 'false');
                searchInput.setAttribute('aria-activedescendant', '');
            }

            function openList() {
                if (!listbox || !searchInput) return;
                listbox.hidden = false;
                searchInput.setAttribute('aria-expanded', 'true');
            }

            function setActiveIndex(nextIndex) {
                if (!listbox || !searchInput) return;
                const options = listbox.querySelectorAll('[role="option"]');
                options.forEach((option, index) => {
                    const isActive = index === nextIndex;
                    option.setAttribute('aria-selected', String(isActive));
                    if (isActive) {
                        searchInput.setAttribute('aria-activedescendant', option.id);
                        option.scrollIntoView({ block: 'nearest' });
                    }
                });
                activeIndex = nextIndex;
                if (nextIndex < 0) {
                    searchInput.setAttribute('aria-activedescendant', '');
                }
            }

            function renderMessage(text) {
                if (!listbox) return;
                listbox.textContent = '';
                const item = document.createElement('li');
                item.className = 'customer-combobox-empty';
                item.setAttribute('role', 'presentation');
                item.textContent = text;
                listbox.appendChild(item);
                activeIndex = -1;
                searchInput?.setAttribute('aria-activedescendant', '');
                openList();
            }

            function renderResults(items) {
                if (!listbox) return;
                listbox.textContent = '';
                results = items;
                activeIndex = -1;
                searchInput?.setAttribute('aria-activedescendant', '');

                if (items.length === 0) {
                    renderMessage('Tidak ada pelanggan aktif yang cocok.');
                    return;
                }

                items.forEach((customer, index) => {
                    const option = document.createElement('li');
                    option.id = 'customer-option-' + customer.id;
                    option.className = 'customer-combobox-option';
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');

                    const main = document.createElement('div');
                    main.className = 'customer-combobox-main';

                    const nameEl = document.createElement('span');
                    nameEl.className = 'customer-combobox-name';
                    nameEl.textContent = String(customer.name || '');

                    const metaEl = document.createElement('span');
                    metaEl.className = 'customer-combobox-meta';
                    metaEl.textContent = formatMeta(customer);

                    main.append(nameEl, metaEl);

                    const badge = document.createElement('span');
                    badge.className = 'badge' + (customer.doc_badge_class ? ' ' + customer.doc_badge_class : '');
                    badge.textContent = String(customer.doc_label || 'Belum Upload');

                    option.append(main, badge);

                    option.addEventListener('mouseenter', () => setActiveIndex(index));
                    option.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                    });
                    option.addEventListener('click', () => selectCustomer(customer));

                    listbox.appendChild(option);
                });

                openList();
            }

            function selectCustomer(customer) {
                if (!userIdInput || !searchWrap || !selectedCard || !selectedName || !selectedMeta || !selectedBadge || !searchInput) {
                    return;
                }

                userIdInput.value = String(customer.id);
                selectedName.textContent = String(customer.name || '');
                selectedMeta.textContent = formatMeta(customer);
                selectedBadge.className = 'badge' + (customer.doc_badge_class ? ' ' + customer.doc_badge_class : '');
                selectedBadge.textContent = String(customer.doc_label || 'Belum Upload');

                searchInput.value = '';
                searchInput.removeAttribute('aria-invalid');
                searchWrap.hidden = true;
                selectedCard.hidden = false;
                results = [];
                lastQuery = '';
                closeList();

                if (simInput && customer.sim_number && (!simInput.value || simInput.value === autoFilledSim)) {
                    simInput.value = String(customer.sim_number);
                    autoFilledSim = String(customer.sim_number);
                }

                syncCustomerDocNotice(customer);
                announce('Pelanggan ' + String(customer.name || '') + ' dipilih.');
                clearBtn?.focus();
            }

            function clearSelection() {
                if (!userIdInput || !searchWrap || !selectedCard || !searchInput) return;

                if (fetchController) {
                    fetchController.abort();
                    fetchController = null;
                }
                window.clearTimeout(debounceTimer);

                userIdInput.value = '';
                selectedCard.hidden = true;
                searchWrap.hidden = false;
                searchInput.value = '';
                results = [];
                lastQuery = '';
                closeList();

                if (simInput && autoFilledSim && simInput.value === autoFilledSim) {
                    simInput.value = '';
                }
                autoFilledSim = '';

                syncCustomerDocNotice(null);
                announce('Pilihan pelanggan dihapus. Mode pelanggan baru aktif.');
                searchInput.focus();
            }

            async function performSearch(query) {
                if (!searchUrl || !document.body.contains(combobox)) return;

                if (fetchController) {
                    fetchController.abort();
                }

                const controller = new AbortController();
                fetchController = controller;
                const seq = ++requestSeq;

                renderMessage('Mencari pelanggan...');

                try {
                    const url = new URL(searchUrl, window.location.origin);
                    url.searchParams.set('q', query);

                    const response = await fetch(url.toString(), {
                        method: 'GET',
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    });

                    if (seq !== requestSeq || !document.body.contains(combobox)) return;

                    if (response.status === 429) {
                        results = [];
                        renderMessage('Terlalu banyak pencarian. Tunggu sebentar.');
                        announce('Terlalu banyak pencarian. Tunggu sebentar.');
                        return;
                    }

                    if (!response.ok) {
                        results = [];
                        renderMessage('Gagal memuat data pelanggan. Coba lagi.');
                        announce('Gagal memuat data pelanggan. Coba lagi.');
                        return;
                    }

                    const payload = await response.json();
                    if (seq !== requestSeq || !document.body.contains(combobox)) return;

                    const items = Array.isArray(payload?.data) ? payload.data : [];
                    lastQuery = query;
                    renderResults(items);
                    announce(items.length === 0 ? 'Tidak ada pelanggan aktif yang cocok.' : 'Ditemukan ' + items.length + ' pelanggan.');
                } catch (error) {
                    if (error?.name === 'AbortError' || seq !== requestSeq || !document.body.contains(combobox)) {
                        return;
                    }
                    results = [];
                    renderMessage('Koneksi terputus. Gagal memuat data pelanggan.');
                    announce('Koneksi terputus. Gagal memuat data pelanggan.');
                }
            }

            carSelect?.addEventListener('change', syncVersion);
            syncVersion();

            simInput?.addEventListener('input', () => {
                autoFilledSim = '';
            });

            searchInput?.addEventListener('input', () => {
                searchInput.removeAttribute('aria-invalid');
                const query = searchInput.value.trim();

                window.clearTimeout(debounceTimer);
                if (fetchController) {
                    fetchController.abort();
                    fetchController = null;
                }

                if (query.length < minLength) {
                    results = [];
                    lastQuery = '';
                    closeList();
                    return;
                }

                debounceTimer = window.setTimeout(() => {
                    performSearch(query);
                }, DEBOUNCE_MS);
            });

            searchInput?.addEventListener('focus', () => {
                const query = searchInput.value.trim();
                if (query.length >= minLength && query === lastQuery && results.length > 0) {
                    openList();
                }
            });

            searchInput?.addEventListener('keydown', (event) => {
                const isOpen = listbox && !listbox.hidden;

                if (event.key === 'ArrowDown') {
                    if (results.length === 0) return;
                    event.preventDefault();
                    if (!isOpen) {
                        openList();
                        setActiveIndex(0);
                    } else {
                        setActiveIndex((activeIndex + 1) % results.length);
                    }
                } else if (event.key === 'ArrowUp') {
                    if (!isOpen || results.length === 0) return;
                    event.preventDefault();
                    setActiveIndex((activeIndex - 1 + results.length) % results.length);
                } else if (event.key === 'Enter') {
                    if (event.isComposing) return;
                    if (isOpen) {
                        event.preventDefault();
                        if (activeIndex >= 0 && results[activeIndex]) {
                            selectCustomer(results[activeIndex]);
                        }
                    }
                } else if (event.key === 'Escape') {
                    if (isOpen) {
                        event.preventDefault();
                        closeList();
                    }
                }
            });

            clearBtn?.addEventListener('click', clearSelection);

            if (combobox) {
                const handleOutsideClick = (event) => {
                    if (!document.body.contains(combobox)) {
                        document.removeEventListener('click', handleOutsideClick);
                        return;
                    }
                    if (!combobox.contains(event.target)) {
                        closeList();
                    }
                };
                document.addEventListener('click', handleOutsideClick);

                try {
                    const initialRaw = combobox.dataset.selectedCustomer || '';
                    const initialCustomer = initialRaw ? JSON.parse(initialRaw) : null;
                    if (initialCustomer && initialCustomer.id) {
                        syncCustomerDocNotice(initialCustomer);
                    }
                } catch (_) {
                    syncCustomerDocNotice(null);
                }
            }
        })();
    </script>
    @endpush
</x-layouts.staff>
