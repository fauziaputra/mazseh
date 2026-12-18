@props(['car', 'start' => null, 'end' => null, 'catalogFilters' => []])

@php
    $start = $start ?? request()->query->all()['start'] ?? now()->addDay()->format('Y-m-d');
    $end = $end ?? request()->query->all()['end'] ?? now()->addDays(3)->format('Y-m-d');
    $start = is_string($start) ? trim($start) : '';
    $end = is_string($end) ? trim($end) : '';
    $startDate = \App\Services\RentalDateRangeService::parseStrictDate($start);
    $endDate = \App\Services\RentalDateRangeService::parseStrictDate($end);
    $isValidRange = $startDate !== null
        && $endDate !== null
        && $startDate->greaterThanOrEqualTo(now()->startOfDay())
        && $endDate->greaterThan($startDate);
    $isMaintenance = $car->status_ketersediaan === 'maintenance';
    $isAvailable = $isValidRange && $car->isAvailableForDates($start, $end);
    $detailParams = ['slug' => $car->slug] + $catalogFilters;
    if ($start !== '') {
        $detailParams['start'] = $start;
    }
    if ($end !== '') {
        $detailParams['end'] = $end;
    }
    $detailUrl = route('catalog.show', $detailParams);
@endphp

<article class="car-card" @if($isAvailable) data-schedule-available @endif>
    <a class="car-media" href="{{ $detailUrl }}" aria-label="Lihat {{ $car->merk_model }}">
        <span class="car-tag">{{ $car->kategori->nama_kategori ?? 'Armada' }}</span>
        <img src="{{ asset($car->foto_mobil ?? 'assets/avanza.webp') }}" width="600" height="400" alt="{{ $car->merk_model }}" loading="lazy">
    </a>
    <div class="car-body">
        <div class="car-heading">
            <h3>{{ $car->merk_model }}</h3>
            <span class="availability" data-schedule-hide @if($isMaintenance) style="color:var(--amber)" @elseif(! $isValidRange) style="color:var(--red)" @elseif(! $isAvailable) style="color:var(--blue)" @endif>
                @if($isMaintenance)
                    <x-icon name="wrench" />
                    <span>Perawatan</span>
                @elseif(! $isValidRange)
                    <x-icon name="info" />
                    <span>Tanggal tidak valid</span>
                @elseif($isAvailable)
                    <x-icon name="check" />
                    <span>Tersedia</span>
                @else
                    <x-icon name="clock" />
                    <span>Penuh {{ $startDate->translatedFormat($startDate->isSameMonth($endDate) ? 'j' : 'j M') }}&ndash;{{ $endDate->translatedFormat('j M') }}</span>
                @endif
            </span>
        </div>
        <p class="small">{{ $car->label ?? 'Pilihan armada MAZSEH' }}</p>
        
        <div class="car-specs">
            <span><x-icon name="transmission" /> {{ $car->transmisi }}</span>
            <span><x-icon name="users" /> {{ $car->jumlah_kursi }} kursi</span>
            <span><x-icon name="fuel" /> {{ $car->bahan_bakar }}</span>
        </div>

        <div class="car-bottom">
            <div>
                <span class="price-label">Mulai dari</span>
                <span class="price">{{ $car->formatted_price }}<small> /hari</small></span>
            </div>
            <a href="{{ $detailUrl }}" class="btn btn-outline">
                <span>Lihat Mobil</span>
                <x-icon name="arrow" />
            </a>
        </div>
    </div>
</article>
