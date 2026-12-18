<?php

namespace App\Http\Controllers;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Services\RentalDateRangeService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(public RentalDateRangeService $rentalDateRange) {}

    /**
     * Tampilkan halaman utama MAZSEH.
     */
    public function index(Request $request): View
    {
        $categories = KategoriMobil::orderBy('nama_kategori')->get();

        $categoryFilter = $request->query('category');
        $carsQuery = KatalogMobil::with('kategori')
            ->where('status_ketersediaan', '!=', 'maintenance');

        if ($categoryFilter && $categoryFilter !== 'Semua') {
            $carsQuery->whereHas('kategori', function ($q) use ($categoryFilter): void {
                $q->where('nama_kategori', $categoryFilter);
            });
        }

        $cars = $carsQuery->get();

        $cities = KatalogMobil::query()
            ->whereNotNull('kota')
            ->where('kota', '!=', '')
            ->distinct()
            ->orderBy('kota')
            ->pluck('kota');
        $heroSlides = $this->buildHeroSlides();
        $dateRange = $this->rentalDateRange->resolveQueryRange($request);

        return view('public.home', compact('categories', 'cars', 'cities', 'heroSlides', 'dateRange'));
    }

    /**
     * Susun daftar slide untuk hero banner beranda dari armada yang tersedia.
     *
     * @return list<array{
     *     eyebrow: string,
     *     title: string,
     *     is_primary_heading: bool,
     *     description: string,
     *     cta_label: string,
     *     cta_url: string,
     *     word: string,
     *     image: string,
     *     alt: string,
     *     car_name: string,
     *     car_meta: string
     * }>
     */
    private function buildHeroSlides(): array
    {
        $preferredOrder = ['fortuner', 'zenix', 'alphard', 'avanza'];

        /** @var Collection<int, KatalogMobil> $availableCars */
        $availableCars = KatalogMobil::with('kategori')
            ->where('status_ketersediaan', '!=', 'maintenance')
            ->get()
            ->sortBy(function (KatalogMobil $car) use ($preferredOrder): int {
                $index = array_search($car->slug, $preferredOrder, true);

                return $index === false ? 999 : $index;
            })
            ->values()
            ->take(4);

        if ($availableCars->isEmpty()) {
            return [
                [
                    'eyebrow' => 'Setiap perjalanan punya cerita',
                    'title' => 'Tujuan Anda.<br>Mobilnya, <span>MAZSEH.</span>',
                    'is_primary_heading' => true,
                    'description' => 'Dari urusan kerja hingga waktu bersama keluarga. Pilih mobil yang pas, atur jadwal, dan mulai perjalanan Anda dengan tenang.',
                    'cta_label' => 'Temukan Mobil Anda',
                    'cta_url' => route('catalog.index'),
                    'word' => 'FORTUNER',
                    'image' => asset('assets/fortuner.webp'),
                    'alt' => 'Toyota Fortuner, SUV tangguh pilihan MAZSEH',
                    'car_name' => 'Toyota Fortuner',
                    'car_meta' => 'SUV • 7 penumpang',
                ],
            ];
        }

        return $availableCars->values()->map(function (KatalogMobil $car, int $index): array {
            $categoryName = $car->kategori?->nama_kategori ?? 'Mobil';
            $isFirst = $index === 0;
            $word = Str::upper(Str::afterLast($car->merk_model, ' '));

            return [
                'eyebrow' => $isFirst ? 'Setiap perjalanan punya cerita' : ($car->label ?: 'Armada pilihan MAZSEH'),
                'title' => $isFirst
                    ? 'Tujuan Anda.<br>Mobilnya, <span>MAZSEH.</span>'
                    : e($car->merk_model).'<br><span>'.e($car->label ?: $categoryName).'.</span>',
                'is_primary_heading' => $isFirst,
                'description' => $isFirst
                    ? 'Dari urusan kerja hingga waktu bersama keluarga. Pilih mobil yang pas, atur jadwal, dan mulai perjalanan Anda dengan tenang.'
                    : Str::limit((string) ($car->deskripsi ?: 'Armada terawat siap menemani perjalanan Anda.'), 145),
                'cta_label' => $isFirst ? 'Temukan Mobil Anda' : 'Lihat Detail Unit',
                'cta_url' => $isFirst ? route('catalog.index') : route('catalog.show', $car->slug),
                'word' => $word !== '' ? $word : 'MAZSEH',
                'image' => asset(ltrim((string) $car->foto_mobil, '/')),
                'alt' => $car->merk_model.', '.$categoryName.' pilihan MAZSEH',
                'car_name' => $car->merk_model,
                'car_meta' => $categoryName.' • '.$car->jumlah_kursi.' penumpang',
            ];
        })->all();
    }
}
