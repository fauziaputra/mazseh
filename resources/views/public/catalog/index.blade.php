<x-layouts.app title="Katalog Mobil | MAZSEH">
    <div class="container catalog-page">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <span>Sewa Mobil</span>
            </div>
            <div class="page-title">
                <h1>Pilih mobil, mulai perjalanan.</h1>
                <p>Temukan armada yang sesuai dengan rencana dan kebutuhan Anda.</p>
            </div>
        </div>

        <div
            id="catalog-navigation-error"
            class="notice error catalog-navigation-error"
            data-offline-message="Koneksi internet terputus. Filter tetap tersimpan dan hasil yang terlihat masih dari pencarian sebelumnya."
            data-error-message="Katalog belum bisa dimuat. Filter tetap tersimpan dan hasil yang terlihat masih dari pencarian sebelumnya."
            hidden
        >
            <span role="alert"></span>
            <button type="button" class="btn btn-outline">Coba Lagi</button>
        </div>

        @php
            $activeFilterCount = collect([
                filled(request('query')),
                request('city', 'Semua kota') !== 'Semua kota',
                request('category', 'Semua') !== 'Semua',
                request('transmission', 'Semua') !== 'Semua',
                filled(request('max')),
            ])->filter()->count();
        @endphp

        <div class="catalog-layout">
            <!-- Filter Sidebar -->
            <aside class="panel filter-panel" id="catalog-filter">
                <div class="filter-head">
                    <h3>Filter</h3>
                    <button type="button" class="filter-toggle" aria-expanded="false" aria-controls="catalog-filter-form">
                        <span>Filter</span>
                        @if($activeFilterCount > 0)
                            <span class="filter-count" aria-hidden="true">{{ $activeFilterCount }}</span>
                            <span class="sr-only">, {{ $activeFilterCount }} filter aktif</span>
                        @endif
                        <x-icon name="down" />
                    </button>
                    <a href="{{ route('catalog.index') }}" class="text-link" style="min-height:auto;">Reset</a>
                </div>

                <form action="{{ route('catalog.index') }}" method="GET" id="catalog-filter-form" data-rental-range="1" data-schedule-check>
                    <div class="filter-fields">
                        <div class="field">
                            <label for="filter-query">Cari mobil</label>
                            <div class="search-field">
                                <x-icon name="search" />
                                <input id="filter-query" name="query" type="search" value="{{ request('query') }}" placeholder="Nama mobil...">
                            </div>
                        </div>

                        <div class="field">
                            <label for="filter-city">Kota pengambilan</label>
                            <select id="filter-city" name="city">
                                <option value="Semua kota" @selected(request('city', 'Semua kota') === 'Semua kota')>Semua kota</option>
                                @foreach($cities as $city)
                                    <option value="{{ $city }}" @selected(request('city') === $city)>{{ $city }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field">
                            <label for="filter-category">Kategori</label>
                            <select id="filter-category" name="category">
                                <option value="Semua">Semua</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->nama_kategori }}" {{ request('category') === $cat->nama_kategori ? 'selected' : '' }}>
                                        {{ $cat->nama_kategori }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field filter-date-field">
                            <label for="filter-start">Tanggal ambil</label>
                            <input
                                id="filter-start"
                                name="start"
                                type="date"
                                value="{{ $start }}"
                                min="{{ now()->format('Y-m-d') }}"
                                data-error="filter-start-error"
                                @if($dateRange['start_error']) aria-invalid="true" aria-describedby="filter-start-error" data-server-error="{{ $dateRange['start_error'] }}" @endif
                                required
                            >
                            <p id="filter-start-error" class="form-error" @if(! $dateRange['start_error']) hidden @endif>{{ $dateRange['start_error'] }}</p>
                        </div>

                        <div class="field filter-date-field">
                            <label for="filter-end">Tanggal kembali</label>
                            <input
                                id="filter-end"
                                name="end"
                                type="date"
                                value="{{ $end }}"
                                min="{{ $dateRange['min_end'] }}"
                                data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                                data-error="filter-end-error"
                                @if($dateRange['end_error']) aria-invalid="true" aria-describedby="filter-end-error" data-server-error="{{ $dateRange['end_error'] }}" @endif
                                required
                            >
                            <p id="filter-end-error" class="form-error" @if(! $dateRange['end_error']) hidden @endif>{{ $dateRange['end_error'] }}</p>
                        </div>

                        <div class="field">
                            <label for="filter-transmission">Transmisi</label>
                            <select id="filter-transmission" name="transmission">
                                <option value="Semua">Semua</option>
                                <option value="Otomatis" {{ request('transmission') === 'Otomatis' ? 'selected' : '' }}>Otomatis</option>
                                <option value="Manual" {{ request('transmission') === 'Manual' ? 'selected' : '' }}>Manual</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="filter-max">Maksimum tarif /hari</label>
                            <input id="filter-max" name="max" type="number" min="0" step="50000" value="{{ request('max') }}" placeholder="Tanpa batas">
                        </div>

                        <input type="hidden" name="sort" value="{{ request('sort', 'Pilihan MAZSEH') }}">
                    </div>

                    <button type="submit" class="btn btn-dark wfull" style="margin-top:8px;">
                        Periksa Jadwal
                    </button>
                    <div class="spaced" role="status" aria-atomic="true">
                        <div id="catalog-availability-notice" data-schedule-notice hidden></div>
                    </div>
                </form>
            </aside>

            <!-- Car Grid & Toolbar -->
            <div id="catalog-results" data-schedule-update>
                @if(! $dateRange['is_valid'])
                    <div class="notice error" role="alert" style="margin-bottom:20px;">
                        <x-icon name="info" />
                        <span data-schedule-error>{{ $dateRange['error'] }}</span>
                    </div>
                @endif

                <div class="catalog-toolbar">
                    <span>
                        <strong>{{ $cars->count() }} mobil</strong> <span class="muted">ditemukan</span><br>
                        @if($dateRange['is_valid'])
                            <small class="muted">{{ \Carbon\Carbon::parse($start)->translatedFormat('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($end)->translatedFormat('d M Y') }}</small>
                        @else
                            <small class="form-error">Rentang tanggal belum valid</small>
                        @endif
                    </span>

                    <form id="sort-form" action="{{ route('catalog.index') }}" method="GET" data-navigation-error="catalog-navigation-error" style="display:inline-flex;">
                        @foreach(request()->except('sort') as $key => $val)
                            @if(is_scalar($val))
                                <input type="hidden" name="{{ $key }}" value="{{ $val }}">
                            @endif
                        @endforeach
                        <select aria-label="Urutkan mobil" name="sort" onchange="this.form.requestSubmit()">
                            <option value="Pilihan MAZSEH" {{ request('sort') === 'Pilihan MAZSEH' ? 'selected' : '' }}>Pilihan MAZSEH</option>
                            <option value="Harga terendah" {{ request('sort') === 'Harga terendah' ? 'selected' : '' }}>Harga terendah</option>
                            <option value="Harga tertinggi" {{ request('sort') === 'Harga tertinggi' ? 'selected' : '' }}>Harga tertinggi</option>
                        </select>
                    </form>
                </div>

                <div class="car-grid">
                    @forelse($cars as $car)
                        <x-car-card :car="$car" :start="$start" :end="$end" :catalog-filters="$catalogFilters" />
                    @empty
                        <div class="empty-state">
                            <x-icon name="search" />
                            <h3>Mobil belum ditemukan</h3>
                            <p>Coba ubah nama, kota, kategori, atau batas tarif pencarian Anda.</p>
                            <a href="{{ route('catalog.index') }}" class="btn btn-dark" style="margin-top:12px;">Reset Filter</a>
                        </div>
                    @endforelse
                </div>

                <p class="data-note">Ketersediaan dihitung langsung dari kalender jadwal pesanan sistem. Spesifikasi dan tarif merupakan konfigurasi resmi armada MAZSEH.</p>
            </div>
        </div>
    </div>

    <x-schedule-check />

    @push('scripts')
    <script>
        (function () {
            const panel = document.getElementById('catalog-filter');
            const toggle = panel?.querySelector('.filter-toggle');
            if (!panel || !toggle) return;

            panel.classList.add('is-collapsible');
            toggle.addEventListener('click', () => {
                const isOpen = panel.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', String(isOpen));
            });
        })();
    </script>
    @endpush
</x-layouts.app>
