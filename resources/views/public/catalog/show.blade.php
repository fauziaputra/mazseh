<x-layouts.app :title="$car->merk_model . ' | Sewa Mobil MAZSEH'">
    @php
        $isValidRange = $dateRange['is_valid'];
        $days = $dateRange['days'];
        $estimateTotal = $days !== null ? (float) $car->harga_sewa * $days : null;
        $isMaintenance = $car->status_ketersediaan === 'maintenance';
        $isAvailable = $isValidRange && $car->isAvailableForDates($start, $end);
        $isStaffViewer = (bool) Auth::user()?->canAccessKasirPanel();
        $canBook = $isValidRange && $isAvailable && ! $isMaintenance;
        $checkoutUrl = route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]);
    @endphp

    <div class="container vehicle-detail">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <a id="detail-catalog-link" data-schedule-update href="{{ route('catalog.index', $catalogFilters + ['start' => $start, 'end' => $end]) }}">Sewa Mobil</a>
                <x-icon name="chevron" />
                <span>{{ $car->merk_model }}</span>
            </div>
            <div class="page-title">
                <h1>{{ $car->merk_model }}</h1>
                @if($car->label)
                    <p>{{ $car->label }}</p>
                @endif
            </div>
        </div>

        <div class="two-col section-small">
            <!-- Left Info Column -->
            <div>
                <div class="detail-media">
                    <img src="{{ asset($car->foto_mobil ?? 'assets/avanza.webp') }}" width="600" height="400" alt="{{ $car->merk_model }}">
                </div>

                <div class="detail-caption">
                    <p class="small">{{ $car->kategori->nama_kategori ?? 'Armada' }} &bull; {{ $car->tahun }} &bull; {{ $car->kota }}</p>
                    @if($isMaintenance)
                        <span id="detail-availability-badge" data-schedule-update data-schedule-hide class="badge amber"><x-icon name="wrench" /> Perawatan</span>
                    @elseif(! $isValidRange)
                        <span id="detail-availability-badge" data-schedule-update data-schedule-hide class="badge red"><x-icon name="info" /> Tanggal tidak valid</span>
                    @elseif($isAvailable)
                        <span id="detail-availability-badge" data-schedule-update data-schedule-hide class="badge green"><x-icon name="check" /> Tersedia</span>
                    @else
                        <span id="detail-availability-badge" data-schedule-update data-schedule-hide class="badge blue"><x-icon name="clock" /> Penuh di tanggal ini</span>
                    @endif
                </div>

                <div class="spec-grid">
                    <div class="spec-item">
                        <x-icon name="transmission" />
                        <strong>{{ $car->transmisi }}</strong>
                        <span>Transmisi</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="users" />
                        <strong>{{ $car->jumlah_kursi }} kursi</strong>
                        <span>Penumpang</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="fuel" />
                        <strong>{{ $car->bahan_bakar }}</strong>
                        <span>Bahan bakar</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="pin" />
                        <strong>{{ $car->kota }}</strong>
                        <span>Lokasi unit</span>
                    </div>
                </div>

                <div class="section-small">
                    <h3>Tentang mobil ini</h3>
                    <p class="spaced small">{{ $car->deskripsi }}</p>

                    @if(!empty($car->fitur))
                        <ul class="feature-list" style="margin-top:20px;">
                            @foreach($car->fitur as $feature)
                                <li>
                                    <x-icon name="check" />
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="panel">
                    <h3>Yang perlu disiapkan</h3>
                    <p class="panel-subtitle">KTP dan SIM A yang masih berlaku, data kontak aktif, serta konfirmasi jadwal. Dokumen akan diverifikasi sebelum unit diserahterimakan.</p>
                    <a href="{{ route('terms') }}" class="text-link" style="margin-top:12px;">Baca syarat & ketentuan sewa</a>
                </div>
            </div>

            <!-- Right Sticky Booking Panel -->
            <aside class="panel sticky-panel" id="booking">
                <span class="price-label">Tarif sewa /hari</span>
                <div id="detail-daily-rate" data-schedule-update class="price" style="font-size:32px">{{ $car->formatted_price }}<small> /hari</small></div>
                <hr class="rule">

                <form
                    id="detail-schedule-form"
                    action="{{ route('catalog.show', ['slug' => $car->slug]) }}"
                    method="GET"
                    data-rental-range="1"
                    data-schedule-check
                >
                    @foreach($catalogFilters as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="form-grid">
                        <div class="field">
                            <label for="detail-start">Tanggal ambil</label>
                            <input
                                id="detail-start"
                                name="start"
                                type="date"
                                value="{{ $start }}"
                                min="{{ now()->format('Y-m-d') }}"
                                data-error="detail-start-error"
                                @if($dateRange['start_error']) aria-invalid="true" aria-describedby="detail-start-error" data-server-error="{{ $dateRange['start_error'] }}" @endif
                                required
                            >
                            <p id="detail-start-error" class="form-error" @if(! $dateRange['start_error']) hidden @endif>{{ $dateRange['start_error'] }}</p>
                        </div>
                        <div class="field">
                            <label for="detail-end">Tanggal kembali</label>
                            <input
                                id="detail-end"
                                name="end"
                                type="date"
                                value="{{ $end }}"
                                min="{{ $dateRange['min_end'] }}"
                                data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                                data-error="detail-end-error"
                                @if($dateRange['end_error']) aria-invalid="true" aria-describedby="detail-end-error" data-server-error="{{ $dateRange['end_error'] }}" @endif
                                required
                            >
                            <p id="detail-end-error" class="form-error" @if(! $dateRange['end_error']) hidden @endif>{{ $dateRange['end_error'] }}</p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline wfull">Periksa Jadwal</button>
                    <div class="spaced" role="status" aria-atomic="true">
                        @if($isMaintenance)
                            <div id="detail-availability-notice" class="notice warning" data-schedule-notice>
                                <x-icon name="wrench" />
                                <span>Unit sedang dalam masa perawatan rutin. Silakan pilih unit lain.</span>
                            </div>
                        @elseif(! $isValidRange)
                            <div id="detail-availability-notice" class="notice error" data-schedule-notice>
                                <x-icon name="info" />
                                <span>{{ $dateRange['error'] }}</span>
                            </div>
                        @elseif($isAvailable)
                            <div id="detail-availability-notice" class="notice success" data-schedule-notice>
                                <x-icon name="check" />
                                <span>Mobil tersedia untuk {{ \Carbon\Carbon::parse($start)->locale('id')->translatedFormat('j F Y') }} hingga {{ \Carbon\Carbon::parse($end)->locale('id')->translatedFormat('j F Y') }}.</span>
                            </div>
                        @else
                            <div id="detail-availability-notice" class="notice warning" data-schedule-notice>
                                <x-icon name="clock" />
                                <span>Mobil sudah dipesan pada sebagian rentang tanggal ini. Coba jadwal lain.</span>
                            </div>
                        @endif
                    </div>
                </form>

                <div class="summary-line spaced">
                    <span>Durasi sewa</span>
                    <strong id="detail-days" data-schedule-update data-schedule-clear>{{ $days !== null ? $days . ' hari' : '-' }}</strong>
                </div>
                <div class="summary-line summary-total">
                    <span>Estimasi total</span>
                    <strong id="detail-estimate" data-schedule-update data-schedule-clear>{{ $estimateTotal !== null ? 'Rp' . number_format($estimateTotal, 0, ',', '.') : '-' }}</strong>
                </div>

                <div id="detail-booking-action" data-schedule-update style="margin-top:20px;">
                    @if($isStaffViewer)
                        <div class="notice">
                            <x-icon name="info" />
                            <span>Anda masuk sebagai staf. Pemesanan hanya dapat dilakukan dengan akun pelanggan.</span>
                        </div>
                    @elseif($canBook)
                        <a id="detail-book-cta" data-schedule-hide href="{{ $checkoutUrl }}" class="btn btn-primary wfull" style="gap:8px;">
                            <span>Sewa Mobil Ini</span>
                            <x-icon name="arrow" />
                        </a>
                        <button id="detail-book-blocked" data-schedule-blocked type="button" class="btn btn-primary wfull" disabled hidden>
                            <span id="detail-book-blocked-label">Rentang Tanggal Tidak Valid</span>
                        </button>
                    @else
                        <button id="detail-book-blocked" type="button" class="btn btn-primary wfull" disabled>
                            <span id="detail-book-blocked-label">{{ (! $isMaintenance && ! $isValidRange) ? 'Rentang Tanggal Tidak Valid' : 'Unit Tidak Tersedia' }}</span>
                        </button>
                    @endif
                </div>

                <p class="tiny muted spaced">Bahan bakar, tol, parkir, dan layanan sopir opsional dapat disesuaikan pada langkah berikutnya.</p>
            </aside>
        </div>
    </div>

    @unless($isStaffViewer)
        <div id="detail-mobile-booking" class="mobile-book-bar" data-schedule-update>
            <div>
                <span class="price">{{ $car->formatted_price }}<small> /hari</small></span>
                <span id="mobile-book-meta" data-schedule-clear class="mobile-book-meta">{{ $days !== null && $estimateTotal !== null ? $days . ' hari · Rp' . number_format($estimateTotal, 0, ',', '.') : 'Tanggal belum valid' }}</span>
            </div>
            @if($canBook)
                <a id="mobile-book-cta" data-schedule-hide href="{{ $checkoutUrl }}" class="btn btn-primary">
                    <span>Sewa Mobil Ini</span>
                    <x-icon name="arrow" />
                </a>
                <button id="mobile-book-blocked" data-schedule-blocked type="button" class="btn btn-primary" disabled hidden>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @elseif(! $isMaintenance && ! $isValidRange)
                <button id="mobile-book-blocked" data-schedule-blocked type="button" class="btn btn-primary" disabled>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @else
                <a id="mobile-book-cta" data-schedule-hide href="#booking" class="btn btn-outline">Ganti Tanggal</a>
                <button id="mobile-book-blocked" data-schedule-blocked type="button" class="btn btn-primary" disabled hidden>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @endif
        </div>
    @endunless

    <x-schedule-check />
</x-layouts.app>
