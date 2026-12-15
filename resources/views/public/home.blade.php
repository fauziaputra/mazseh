<x-layouts.app title="MAZSEH | Sewa Mobil untuk Setiap Perjalanan">
    <div class="container hero-wrap">
        <section class="hero">
            <div class="hero-copy">
                <div class="eyebrow">Setiap perjalanan punya cerita</div>
                <h1>Tujuan Anda.<br>Mobilnya, <span>MAZSEH.</span></h1>
                <p>Dari urusan kerja hingga waktu bersama keluarga. Pilih mobil yang pas, atur jadwal, dan mulai perjalanan Anda dengan tenang.</p>
                <a href="{{ route('catalog.index') }}" class="btn btn-primary">
                    <span>Temukan Mobil Anda</span>
                    <x-icon name="arrow" />
                </a>
            </div>
            <div class="hero-visual">
                <div class="hero-word" aria-hidden="true">FORTUNER</div>
                <img src="{{ asset('assets/fortuner.png') }}" width="600" height="400" alt="Toyota Fortuner, SUV tangguh pilihan MAZSEH" fetchpriority="high">
                <div class="hero-car-label">
                    <span><strong>Toyota Fortuner</strong>SUV &bull; 7 penumpang</span>
                </div>
            </div>
        </section>

        <!-- Booking Console Form -->
        <form action="{{ route('catalog.index') }}" method="GET">
            <div class="booking-console">
                <div class="console-field">
                    <div class="console-label">
                        <x-icon name="pin" />
                        <label for="home-city">Lokasi pengambilan</label>
                    </div>
                    <select id="home-city" name="city">
                        <option value="Semua kota">Semua kota</option>
                        <option value="Klaten" {{ request('city') === 'Klaten' ? 'selected' : '' }}>Klaten</option>
                    </select>
                </div>

                <div class="console-field">
                    <div class="console-label">
                        <x-icon name="car" />
                        <label for="home-category">Jenis mobil</label>
                    </div>
                    <select id="home-category" name="category">
                        <option value="Semua">Semua</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->nama_kategori }}" {{ request('category') === $cat->nama_kategori ? 'selected' : '' }}>
                                {{ $cat->nama_kategori }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="console-dates">
                    <div>
                        <div class="console-label">
                            <x-icon name="calendar" />
                            <label for="home-start">Tanggal ambil</label>
                        </div>
                        <input id="home-start" name="start" type="date" value="{{ request('start', now()->addDay()->format('Y-m-d')) }}" min="{{ now()->format('Y-m-d') }}" required>
                    </div>
                    <div>
                        <div class="console-label">
                            <x-icon name="calendar" />
                            <label for="home-end">Tanggal kembali</label>
                        </div>
                        <input id="home-end" name="end" type="date" value="{{ request('end', now()->addDays(3)->format('Y-m-d')) }}" min="{{ now()->addDay()->format('Y-m-d') }}" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="gap:8px;">
                    <x-icon name="search" />
                    <span>Cari Mobil</span>
                </button>
            </div>
        </form>

        <!-- Advantages Grid -->
        <div class="advantages">
            <div class="advantage">
                <x-icon name="car" />
                <div>
                    <strong>City car hingga SUV premium</strong>
                </div>
            </div>
            <div class="advantage">
                <x-icon name="receipt" />
                <div>
                    <strong>Rincian biaya sebelum bayar</strong>
                </div>
            </div>
            <div class="advantage">
                <x-icon name="calendar" />
                <div>
                    <strong>Ketersediaan sesuai tanggal Anda</strong>
                </div>
            </div>
        </div>

        <!-- Featured Cars Section -->
        <section class="section">
            <div class="section-head">
                <h2>Mobil yang pas untuk Anda</h2>
                <a href="{{ route('catalog.index') }}" class="text-link">
                    <span>Lihat semua mobil</span>
                    <x-icon name="arrow" />
                </a>
            </div>

            <div class="category-tabs" aria-label="Kategori mobil">
                <a href="{{ route('home') }}" data-keep-scroll class="chip {{ !request('category') || request('category') === 'Semua' ? 'active' : '' }}">
                    <span>Semua mobil</span>
                </a>
                @foreach($categories as $cat)
                    <a href="{{ route('home', ['category' => $cat->nama_kategori]) }}" data-keep-scroll class="chip {{ request('category') === $cat->nama_kategori ? 'active' : '' }}">
                        <span>{{ $cat->nama_kategori }}</span>
                    </a>
                @endforeach
            </div>

            <div class="car-grid">
                @forelse($cars as $car)
                    <x-car-card :car="$car" />
                @empty
                    <div class="empty-state">
                        <x-icon name="search" />
                        <h3>Kategori belum memiliki mobil</h3>
                        <p>Pilih kategori lain untuk melihat armada kami.</p>
                    </div>
                @endforelse
            </div>
        </section>

    </div>

    <!-- How It Works Section -->
    <section class="how-section section">
        <div class="container how-layout">
            <div>
                <h2>Rencana jalan?<br>Mulai dari sini.</h2>
            </div>
            <div class="steps-grid">
                <div>
                    <span class="step-number">01 / PILIH</span>
                    <h3>Temukan mobil Anda</h3>
                    <p>Tentukan lokasi, tanggal, dan kendaraan yang sesuai dengan jumlah penumpang dan rute perjalanan.</p>
                </div>
                <div>
                    <span class="step-number">02 / PESAN</span>
                    <h3>Lengkapi detail sewa</h3>
                    <p>Tentukan opsi pengemudi, unggah dokumen identitas KTP & SIM, dan tinjau rincian biaya.</p>
                </div>
                <div>
                    <span class="step-number">03 / BERANGKAT</span>
                    <h3>Konfirmasi & ambil mobil</h3>
                    <p>Selesaikan pembayaran aman, lakukan serah-terima unit di pool atau antar ke lokasi Anda, lalu nikmati perjalanan.</p>
                </div>
            </div>
        </div>
    </section>

    <div class="container">
        <!-- Contact Banner -->
        <div class="section">
            <div class="contact-banner">
                <div>
                    <h2>Ada rencana, tapi belum yakin pilih mobil yang mana?</h2>
                    <p>Tanya tim kami, atau Asisten AI MAZSEH di pojok kanan bawah.</p>
                </div>
                <a href="{{ route('contact') }}" class="btn btn-dark">
                    <span>Hubungi MAZSEH</span>
                    <x-icon name="arrow" />
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
