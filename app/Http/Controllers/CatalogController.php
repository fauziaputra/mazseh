<?php

namespace App\Http\Controllers;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Services\RentalDateRangeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __construct(public RentalDateRangeService $rentalDateRange) {}

    /**
     * Tampilkan katalog mobil dengan filter lengkap.
     */
    public function index(Request $request): View
    {
        $categories = KategoriMobil::orderBy('nama_kategori')->get();
        $cities = KatalogMobil::query()
            ->whereNotNull('kota')
            ->where('kota', '!=', '')
            ->distinct()
            ->orderBy('kota')
            ->pluck('kota');

        $dateRange = $this->rentalDateRange->resolveQueryRange($request);
        $start = $dateRange['start'];
        $end = $dateRange['end'];

        $query = KatalogMobil::with('kategori');

        // Filter nama mobil
        if ($search = $request->query('query')) {
            $query->where('merk_model', 'like', "%{$search}%");
        }

        // Filter kota
        if (($city = $request->query('city')) && $city !== 'Semua kota') {
            $query->where('kota', $city);
        }

        // Filter kategori
        if (($category = $request->query('category')) && $category !== 'Semua') {
            $query->whereHas('kategori', function ($q) use ($category) {
                $q->where('nama_kategori', $category);
            });
        }

        // Filter transmisi
        if (($trans = $request->query('transmission')) && $trans !== 'Semua') {
            $query->where('transmisi', $trans);
        }

        // Filter tarif maksimum
        if ($max = $request->query('max')) {
            $query->where('harga_sewa', '<=', (float) $max);
        }

        // Pengurutan
        $sort = $request->query('sort', 'Pilihan MAZSEH');
        if ($sort === 'Harga terendah') {
            $query->orderBy('harga_sewa', 'asc');
        } elseif ($sort === 'Harga tertinggi') {
            $query->orderBy('harga_sewa', 'desc');
        } else {
            $query->orderBy('id_mobil', 'asc');
        }

        $cars = $query->get();

        return view('public.catalog.index', compact('categories', 'cities', 'cars', 'start', 'end', 'dateRange'));
    }

    /**
     * Tampilkan detail unit mobil spesifik.
     */
    public function show(string $slug, Request $request): View
    {
        $car = KatalogMobil::with('kategori')
            ->where('slug', $slug)
            ->firstOrFail();

        $dateRange = $this->rentalDateRange->resolveQueryRange($request);
        $start = $dateRange['start'];
        $end = $dateRange['end'];

        return view('public.catalog.show', compact('car', 'start', 'end', 'dateRange'));
    }
}
