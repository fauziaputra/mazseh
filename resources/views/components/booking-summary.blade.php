@props(['car', 'start', 'end', 'time' => '09:00', 'service' => 'Lepas kunci'])

@php
    $startDate = \App\Services\RentalDateRangeService::parseStrictDate($start);
    $endDate = \App\Services\RentalDateRangeService::parseStrictDate($end);
    $isValidRange = $startDate !== null && $endDate !== null && $endDate->greaterThan($startDate);
    $days = $isValidRange ? (int) $startDate->diffInDays($endDate) : null;
    $dailyRate = (float) $car->harga_sewa;
    $driverRate = ($service === 'Dengan sopir') ? 200000 : 0;
    $rentalTotal = $days !== null ? $dailyRate * $days : null;
    $driverTotal = $days !== null ? $driverRate * $days : null;
    $grandTotal = ($rentalTotal !== null && $driverTotal !== null) ? $rentalTotal + $driverTotal : null;
@endphp

<aside
    class="panel sticky-panel"
    id="booking-summary"
    data-daily-rate="{{ (float) $car->harga_sewa }}"
    data-driver-fee="200000"
>
    <h3>Ringkasan sewa</h3>
    <div class="mini-car spaced">
        <img src="{{ asset($car->foto_mobil ?? 'assets/avanza.webp') }}" width="600" height="400" alt="{{ $car->merk_model }}">
        <div>
            <h3>{{ $car->merk_model }}</h3>
            <p>{{ $car->kategori->nama_kategori ?? 'Armada' }} &bull; {{ $car->jumlah_kursi }} kursi</p>
        </div>
    </div>

    <div class="summary-line">
        <span>Pengambilan</span>
        <strong id="summary-pickup">
            <span id="summary-pickup-date">{{ $startDate ? $startDate->translatedFormat('d M Y') : '-' }}</span><br>
            <span id="summary-pickup-time">{{ $time }} WIB</span>
        </strong>
    </div>
    <div class="summary-line">
        <span>Pengembalian</span>
        <strong id="summary-return">
            <span id="summary-return-date">{{ $endDate ? $endDate->translatedFormat('d M Y') : '-' }}</span><br>
            <span id="summary-return-time">{{ $time }} WIB</span>
        </strong>
    </div>
    <div class="summary-line">
        <span>Lokasi Unit</span>
        <strong>{{ $car->kota }}</strong>
    </div>

    <hr class="rule">

    <div class="summary-line">
        <span id="summary-rental-label">{{ $car->formatted_price }} &times; {{ $days !== null ? $days : '-' }} hari</span>
        <strong id="summary-rental-total">{{ $rentalTotal !== null ? 'Rp' . number_format($rentalTotal, 0, ',', '.') : '-' }}</strong>
    </div>
    <div class="summary-line">
        <span id="summary-driver-label">Sopir {{ $driverRate ? '× ' . ($days !== null ? $days : '-') . ' hari' : '' }}</span>
        <strong id="summary-driver-total">{{ $driverRate ? ($driverTotal !== null ? 'Rp' . number_format($driverTotal, 0, ',', '.') : '-') : 'Tidak dipilih' }}</strong>
    </div>
    <div class="summary-line summary-total">
        <span>Total sewa</span>
        <strong id="summary-grand-total">{{ $grandTotal !== null ? 'Rp' . number_format($grandTotal, 0, ',', '.') : '-' }}</strong>
    </div>

    <p class="tiny muted spaced">Tarif transparan. Bahan bakar, tol, parkir, dan opsi pengantaran di luar pool disesuaikan saat serah-terima.</p>
</aside>
