<x-layouts.app title="MAZSEH | Sewa Mobil untuk Setiap Perjalanan">
    <div class="container hero-wrap">
        <a class="btn btn-primary home-date-shortcut" href="#cari-jadwal">Pilih Tanggal Sewa</a>
        @php($hasMultipleSlides = count($heroSlides) > 1)
        <section
            class="hero-carousel"
            @if($hasMultipleSlides)
                aria-roledescription="carousel"
                aria-label="Armada pilihan MAZSEH"
                data-hero-carousel
            @endif
        >
            <div
                class="hero-track"
                @if($hasMultipleSlides)
                    tabindex="0"
                    role="group"
                    aria-label="Daftar slide armada"
                @endif
            >
                @foreach($heroSlides as $slide)
                    <div
                        class="hero-slide"
                        @if($hasMultipleSlides)
                            role="group"
                            aria-roledescription="slide"
                            aria-label="{{ $loop->iteration }} dari {{ $loop->count }}"
                            data-marker-name="Pilih slide {{ $loop->iteration }}: {{ $slide['car_name'] }}"
                        @endif
                    >
                        <div class="hero">
                            <div class="hero-copy">
                                <div class="eyebrow">{{ $slide['eyebrow'] }}</div>
                                @if($slide['is_primary_heading'])
                                    <h1>{!! $slide['title'] !!}</h1>
                                @else
                                    <h2 class="hero-heading">{!! $slide['title'] !!}</h2>
                                @endif
                                <p>{{ $slide['description'] }}</p>
                                <a href="{{ $slide['cta_url'] }}" class="btn btn-primary">
                                    <span>{{ $slide['cta_label'] }}</span>
                                    <x-icon name="arrow" />
                                </a>
                            </div>
                            <div class="hero-visual">
                                <div class="hero-word" aria-hidden="true">{{ $slide['word'] }}</div>
                                <img
                                    src="{{ $slide['image'] }}"
                                    width="600"
                                    height="400"
                                    alt="{{ $slide['alt'] }}"
                                    @if($loop->first)
                                        fetchpriority="high"
                                        loading="eager"
                                    @else
                                        loading="lazy"
                                        decoding="async"
                                    @endif
                                >
                                <div class="hero-car-label">
                                    <span><strong>{{ $slide['car_name'] }}</strong>{{ $slide['car_meta'] }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($hasMultipleSlides)
                <p class="sr-only" role="status" aria-live="polite" data-carousel-status></p>

                <div class="hero-carousel-bar">
                    <nav class="hero-carousel-markers" aria-label="Pilih slide" data-carousel-markers>
                        @foreach($heroSlides as $slide)
                            <button
                                type="button"
                                class="hero-carousel-marker"
                                data-slide-index="{{ $loop->index }}"
                                aria-label="Pilih slide {{ $loop->iteration }}: {{ $slide['car_name'] }}"
                                @if($loop->first) aria-current="true" @endif
                            ></button>
                        @endforeach
                    </nav>
                </div>
            @endif
        </section>

        <!-- Booking Console Form -->
        <form id="cari-jadwal" tabindex="-1" action="{{ route('catalog.index') }}" method="GET" data-rental-range="1">
            <div class="booking-console is-compact">
                {{-- Satu kota: tampil sebagai teks, bukan pilihan. Lebih dari satu kota: kembali jadi dropdown. --}}
                @if($cities->count() > 1)
                    <div class="console-field">
                        <div class="console-label">
                            <label for="home-city">Lokasi pengambilan</label>
                        </div>
                        <select id="home-city" name="city">
                            <option value="Semua kota">Semua kota</option>
                            @foreach($cities as $city)
                                <option value="{{ $city }}" {{ request('city') === $city ? 'selected' : '' }}>{{ $city }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif($cities->isNotEmpty())
                    <div class="console-field console-static">
                        <span class="console-label">Lokasi pengambilan</span>
                        <span class="console-value">
                            <x-icon name="pin" />
                            {{ $cities->first() }}
                        </span>
                    </div>
                @endif

                <div class="console-dates">
                    <div>
                        <div class="console-label">
                            <label for="home-start">Tanggal ambil</label>
                        </div>
                        <input
                            id="home-start"
                            name="start"
                            type="date"
                            value="{{ $dateRange['start'] }}"
                            min="{{ now()->format('Y-m-d') }}"
                            data-error="home-date-error"
                            @if($dateRange['start_error']) aria-invalid="true" aria-describedby="home-date-error" data-server-error="{{ $dateRange['start_error'] }}" @endif
                            required
                        >
                    </div>
                    <div>
                        <div class="console-label">
                            <label for="home-end">Tanggal kembali</label>
                        </div>
                        <input
                            id="home-end"
                            name="end"
                            type="date"
                            value="{{ $dateRange['end'] }}"
                            min="{{ $dateRange['min_end'] }}"
                            data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                            data-error="home-date-error"
                            @if($dateRange['end_error']) aria-invalid="true" aria-describedby="home-date-error" data-server-error="{{ $dateRange['end_error'] }}" @endif
                            required
                        >
                    </div>
                    <p id="home-date-error" class="form-error booking-console-error" @if(! $dateRange['error']) hidden @endif>{{ $dateRange['error'] }}</p>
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
                    <x-car-card :car="$car" :start="$dateRange['start']" :end="$dateRange['end']" />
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
                    <p>Tanya tim kami, atau Maz Bot di pojok kanan bawah.</p>
                </div>
                <a href="{{ route('contact') }}" class="btn btn-dark">
                    <span>Hubungi MAZSEH</span>
                    <x-icon name="arrow" />
                </a>
            </div>
        </div>
    </div>

    @if(count($heroSlides) > 1)
        @push('scripts')
            <script>
                (function () {
                    const carousel = document.querySelector('[data-hero-carousel]');
                    if (!carousel) {
                        return;
                    }

                    const track = carousel.querySelector('.hero-track');
                    const slides = Array.from(track.querySelectorAll('.hero-slide'));
                    const markers = Array.from(carousel.querySelectorAll('.hero-carousel-marker'));
                    const statusEl = carousel.querySelector('[data-carousel-status]');

                    if (!track || slides.length < 2) {
                        return;
                    }

                    const canLoop = slides.length >= 3;
                    const supportsSiblingCount = CSS.supports('order: sibling-count()');
                    const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
                    const autoplayQuery = window.matchMedia('(min-width: 768px) and (hover: hover) and (pointer: fine)');

                    if (!supportsSiblingCount) {
                        track.style.setProperty('--children-count', String(slides.length));
                    }

                    let currentDomIndex = 0;
                    let settledDomIndex = 0;
                    let pendingTargetDomIndex = null;
                    let pendingScrollOrigin = null;
                    let isCompensating = false;
                    let isScrolling = false;
                    let userInteracted = false;
                    let scrollRaf = 0;
                    let fallbackSettleTimer = 0;
                    let overflowUnlockRaf = 0;

                    const AUTO_INTERVAL_MS = 3000;
                    let autoTimer = 0;
                    let isHovered = false;
                    let isFocusedInside = false;
                    let isInViewport = true;

                    function getVisualOrderSlides() {
                        return slides
                            .slice()
                            .sort((a, b) => a.offsetLeft - b.offsetLeft);
                    }

                    function getNearestSlideDomIndex() {
                        const trackCenter = track.scrollLeft + track.clientWidth / 2;
                        let bestIndex = 0;
                        let bestDistance = Infinity;

                        slides.forEach((slide, idx) => {
                            const slideCenter = slide.offsetLeft + slide.offsetWidth / 2;
                            const dist = Math.abs(slideCenter - trackCenter);
                            if (dist < bestDistance) {
                                bestDistance = dist;
                                bestIndex = idx;
                            }
                        });

                        return bestIndex;
                    }

                    function updateMarkers(activeDomIndex) {
                        markers.forEach((marker, idx) => {
                            if (idx === activeDomIndex) {
                                marker.setAttribute('aria-current', 'true');
                            } else {
                                marker.removeAttribute('aria-current');
                            }
                        });
                    }

                    function applyParking(targetDomIndex, lockOverflow = true) {
                        if (!canLoop) {
                            return;
                        }

                        const anchorSlide = slides[currentDomIndex];
                        const beforeOffset = anchorSlide.offsetLeft;

                        track.style.scrollSnapType = 'none';
                        track.style.scrollBehavior = 'auto';
                        if (lockOverflow) {
                            track.style.overflowX = 'hidden';
                        }

                        if (targetDomIndex === null) {
                            track.style.removeProperty('--current');
                        } else {
                            track.style.setProperty('--current', String(targetDomIndex));
                        }

                        const afterOffset = anchorSlide.offsetLeft;
                        const delta = afterOffset - beforeOffset;
                        if (delta !== 0) {
                            isCompensating = true;
                            track.scrollLeft += delta;
                            void track.offsetLeft;
                        }

                        track.style.scrollBehavior = '';
                        track.style.scrollSnapType = '';

                        if (delta !== 0) {
                            requestAnimationFrame(() => {
                                isCompensating = false;
                            });
                        }

                        if (lockOverflow) {
                            cancelAnimationFrame(overflowUnlockRaf);
                            overflowUnlockRaf = requestAnimationFrame(() => {
                                overflowUnlockRaf = requestAnimationFrame(() => {
                                    track.style.overflowX = '';
                                });
                            });
                        }
                    }

                    function clearAutoSlide() {
                        clearTimeout(autoTimer);
                        autoTimer = 0;
                    }

                    function scrollToSlide(targetDomIndex, { fromUser = false, resetParkingFirst = false } = {}) {
                        clearAutoSlide();

                        if (fromUser) {
                            userInteracted = true;
                        }

                        if (resetParkingFirst && canLoop) {
                            applyParking(null, false);
                        }

                        const targetSlide = slides[targetDomIndex];
                        if (!targetSlide) {
                            return;
                        }

                        pendingTargetDomIndex = targetDomIndex;
                        pendingScrollOrigin = track.scrollLeft;
                        updateMarkers(targetDomIndex);

                        const targetLeft = targetSlide.offsetLeft - (track.clientWidth - targetSlide.offsetWidth) / 2;
                        const behavior = reducedMotionQuery.matches ? 'instant' : 'smooth';

                        if (Math.abs(targetLeft - track.scrollLeft) < 1) {
                            pendingTargetDomIndex = null;
                            pendingScrollOrigin = null;
                            isScrolling = false;
                            handleSettle();
                            return;
                        }

                        isScrolling = true;
                        track.scrollTo({ left: targetLeft, behavior });
                    }

                    function advanceToNextSlide() {
                        if (isScrolling || (canLoop && track.style.getPropertyValue('--current') === '')) {
                            return;
                        }

                        const baseDomIndex = pendingTargetDomIndex !== null ? pendingTargetDomIndex : currentDomIndex;
                        const visualSlides = getVisualOrderSlides();
                        const visualPos = visualSlides.indexOf(slides[baseDomIndex]);

                        if (visualPos === -1) {
                            return;
                        }

                        const nextVisualPos = (visualPos + 1) % visualSlides.length;
                        const nextDomIndex = slides.indexOf(visualSlides[nextVisualPos]);
                        scrollToSlide(nextDomIndex, { fromUser: false });
                    }

                    function handleSettle() {
                        if (isCompensating) {
                            return;
                        }

                        if (
                            pendingTargetDomIndex !== null &&
                            pendingScrollOrigin !== null &&
                            Math.abs(track.scrollLeft - pendingScrollOrigin) < 1
                        ) {
                            return;
                        }

                        const settledIndex = getNearestSlideDomIndex();
                        currentDomIndex = settledIndex;
                        pendingTargetDomIndex = null;
                        pendingScrollOrigin = null;
                        isScrolling = false;

                        if (canLoop) {
                            const currentVar = track.style.getPropertyValue('--current');
                            const wasUnparked = currentVar === '';
                            if (currentVar !== String(settledIndex)) {
                                applyParking(settledIndex, !wasUnparked);
                            }
                        }

                        updateMarkers(settledIndex);

                        if (userInteracted && settledIndex !== settledDomIndex && statusEl) {
                            statusEl.textContent = `Slide ${settledIndex + 1} dari ${slides.length}`;
                        }
                        settledDomIndex = settledIndex;
                        userInteracted = false;
                        syncAutoPlayState();
                    }

                    function syncAutoPlayState() {
                        clearAutoSlide();

                        if (
                            !document.contains(carousel) ||
                            !autoplayQuery.matches ||
                            reducedMotionQuery.matches ||
                            isScrolling ||
                            isHovered ||
                            isFocusedInside ||
                            !isInViewport ||
                            document.hidden
                        ) {
                            return;
                        }

                        autoTimer = window.setTimeout(() => {
                            if (!document.contains(carousel)) {
                                clearAutoSlide();
                                return;
                            }
                            advanceToNextSlide();
                        }, AUTO_INTERVAL_MS);
                    }

                    markers.forEach((marker, idx) => {
                        marker.addEventListener('click', () => {
                            if (idx === currentDomIndex && pendingTargetDomIndex === null) {
                                return;
                            }
                            scrollToSlide(idx, { fromUser: true, resetParkingFirst: canLoop });
                        });
                    });

                    track.addEventListener('pointerdown', () => {
                        userInteracted = true;
                        clearAutoSlide();
                    }, { passive: true });

                    track.addEventListener('keydown', (event) => {
                        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                            userInteracted = true;
                            clearAutoSlide();
                        }
                    });

                    track.addEventListener('scroll', () => {
                        if (isCompensating) {
                            return;
                        }

                        clearAutoSlide();

                        if (pendingTargetDomIndex === null) {
                            cancelAnimationFrame(scrollRaf);
                            scrollRaf = requestAnimationFrame(() => {
                                const nearest = getNearestSlideDomIndex();
                                if (nearest !== currentDomIndex) {
                                    currentDomIndex = nearest;
                                    updateMarkers(nearest);
                                }
                            });
                        }

                        if (!('onscrollend' in window)) {
                            clearTimeout(fallbackSettleTimer);
                            fallbackSettleTimer = window.setTimeout(handleSettle, 140);
                        }
                    }, { passive: true });

                    if ('onscrollend' in window) {
                        track.addEventListener('scrollend', handleSettle, { passive: true });
                    }

                    carousel.addEventListener('pointerenter', () => {
                        isHovered = true;
                        syncAutoPlayState();
                    });

                    carousel.addEventListener('pointerleave', () => {
                        isHovered = false;
                        syncAutoPlayState();
                    });

                    carousel.addEventListener('focusin', () => {
                        isFocusedInside = true;
                        syncAutoPlayState();
                    });

                    carousel.addEventListener('focusout', (event) => {
                        if (!carousel.contains(event.relatedTarget)) {
                            isFocusedInside = false;
                            syncAutoPlayState();
                        }
                    });

                    const controller = new AbortController();
                    document.addEventListener('visibilitychange', () => {
                        if (!document.contains(carousel)) {
                            controller.abort();
                            clearAutoSlide();
                            return;
                        }
                        syncAutoPlayState();
                    }, { signal: controller.signal });

                    reducedMotionQuery.addEventListener('change', () => {
                        if (!document.contains(carousel)) {
                            return;
                        }
                        syncAutoPlayState();
                    }, { signal: controller.signal });

                    autoplayQuery.addEventListener('change', syncAutoPlayState, { signal: controller.signal });

                    let observer = null;
                    if ('IntersectionObserver' in window) {
                        observer = new IntersectionObserver((entries) => {
                            if (!document.contains(carousel)) {
                                observer.disconnect();
                                clearAutoSlide();
                                return;
                            }
                            isInViewport = entries.some((entry) => entry.isIntersecting);
                            syncAutoPlayState();
                        }, { threshold: 0.25 });
                        observer.observe(carousel);
                    }

                    if (canLoop) {
                        track.style.setProperty('--current', '0');
                    }
                    updateMarkers(0);
                    syncAutoPlayState();
                })();
            </script>
        @endpush
    @endif
</x-layouts.app>
