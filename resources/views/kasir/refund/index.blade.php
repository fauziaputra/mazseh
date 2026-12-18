<x-layouts.staff title="Proses Refund" heading="Proses Refund">
    @php
        $statusRefund = (string) request()->query('status_refund', '');
        $filterOptions = [
            '' => 'Semua',
            'menunggu_proses' => 'Menunggu Proses',
            'selesai' => 'Selesai',
        ];
    @endphp

    <div class="page-title">
        <div>
            <h1>Pengembalian Dana (Refund)</h1>
            <p>Proses pencairan refund untuk transaksi lunas yang dibatalkan maupun selisih ubah jadwal (reschedule).</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <nav class="category-tabs" aria-label="Filter status refund">
        @foreach($filterOptions as $key => $label)
            <a href="{{ route('kasir.refund.index', array_filter(['status_refund' => $key])) }}"
               class="chip {{ $statusRefund === $key ? 'active' : '' }}"
               @if($statusRefund === $key) aria-current="page" @endif>
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </nav>

    <section class="table-panel">
        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar pengajuan refund">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Pesanan</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col" class="text-right">Nominal Bayar</th>
                        <th scope="col">Status Refund</th>
                        <th scope="col">Proses Refund</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($refundList as $item)
                        @php
                            $order = $item->transaksi;
                            $maxRefund = (float) $item->remaining_refundable_amount;
                            $maxRefundInt = (int) round($maxRefund);
                            $defaultRefundMethod = $item->metode_pembayaran === 'Tunai di kasir'
                                ? 'Tunai di kasir'
                                : 'Transfer bank';
                        @endphp
                        <tr>
                            <th scope="row">
                                @if($order)
                                    <a href="{{ route('kasir.transaksi.show', $order->id_transaksi) }}" class="text-link" style="min-height:auto;">
                                        <strong class="od-nowrap">{{ $order->kode_booking }}</strong>
                                    </a>
                                    <small>{{ $order->mobil->merk_model ?? '-' }}</small>
                                    @if($order->alasan_batal)
                                        <small>Alasan: {{ $order->alasan_batal }}</small>
                                    @elseif($item->catatan_kasir)
                                        <small>{{ $item->catatan_kasir }}</small>
                                    @endif
                                @else
                                    <strong>#{{ $item->id_transaksi }}</strong>
                                @endif
                            </th>
                            <td>
                                <strong>{{ $order?->user?->name ?? '-' }}</strong>
                                <small>{{ $order?->user?->phone ?? $order?->user?->email ?? '-' }}</small>
                            </td>
                            <td class="text-right">
                                <strong>{{ $item->formatted_amount }}</strong>
                                <small>Via {{ $item->metode_pembayaran }}</small>
                                @if((float) $item->jumlah_refund > 0)
                                    <small>Direfund: Rp{{ number_format((float) $item->jumlah_refund, 0, ',', '.') }}</small>
                                @endif
                            </td>
                            <td>
                                <div class="cell-stack">
                                    <span class="badge {{ $item->status_refund === 'selesai' ? 'green' : 'amber' }}">
                                        {{ $item->status_refund === 'selesai' ? 'Selesai' : 'Menunggu Proses' }}
                                    </span>
                                    <span class="badge {{ $order?->status_pesanan === 'dibatalkan' ? 'red' : 'blue' }}">
                                        {{ $item->refund_reason_label }}
                                    </span>
                                    @if($item->metode_refund || $item->kasir)
                                        <small>
                                            {{ $item->metode_refund ? 'Via ' . $item->metode_refund : '' }}{{ $item->metode_refund && $item->kasir ? ' · ' : '' }}{{ $item->kasir ? 'Kasir: ' . $item->kasir->name : '' }}
                                        </small>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if($item->status_refund === 'menunggu_proses')
                                    <form action="{{ route('kasir.refund.process', $item->id_pembayaran) }}" method="POST" class="inline-process-form" aria-label="Proses refund {{ $order?->kode_booking ?? '#' . $item->id_transaksi }}">
                                        @csrf
                                        <div class="inline-form-fields">
                                            <label>
                                                <span>Nominal (maks. Rp{{ number_format($maxRefund, 0, ',', '.') }})</span>
                                                <input type="number" name="jumlah_refund" min="1" max="{{ $maxRefundInt }}" step="1" value="{{ $maxRefundInt }}" required>
                                            </label>
                                            <label>
                                                <span>Metode</span>
                                                <select name="metode_refund" required>
                                                    @foreach(\App\Models\Pembayaran::REFUND_METHODS as $refundMethod)
                                                        <option value="{{ $refundMethod }}" @selected($defaultRefundMethod === $refundMethod)>{{ $refundMethod }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label class="full">
                                                <span>No. referensi / catatan (opsional)</span>
                                                <input type="text" name="catatan" maxlength="500">
                                            </label>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-small wfull">
                                            <x-icon name="check" />
                                            <span>Selesaikan Refund</span>
                                        </button>
                                    </form>
                                @else
                                    <span class="tiny muted">Dana telah dicairkan{{ $item->metode_refund ? ' via '.$item->metode_refund : '' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty">
                                <x-icon name="receipt" />
                                <span>Tidak ada pengajuan refund saat ini.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($refundList->total() > 0)
                    Menampilkan {{ $refundList->firstItem() }}&ndash;{{ $refundList->lastItem() }} dari {{ $refundList->total() }} refund
                @else
                    0 refund
                @endif
            </span>
            @if($refundList->hasPages())
                <div class="inline-actions">
                    @if(! $refundList->onFirstPage())
                        <a href="{{ $refundList->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya">
                            <x-icon name="back" />
                        </a>
                    @endif
                    @if($refundList->hasMorePages())
                        <a href="{{ $refundList->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya">
                            <x-icon name="arrow" />
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
