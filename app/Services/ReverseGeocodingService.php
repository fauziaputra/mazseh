<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ReverseGeocodingService
{
    /**
     * Terjemahkan koordinat GPS (latitude/longitude) menjadi alamat teks via OpenStreetMap Nominatim.
     *
     * @return array{address: string, source: string}|null
     */
    public function resolveAddress(float $latitude, float $longitude): ?array
    {
        $cacheKey = sprintf('reverse_geocode:%.4f:%.4f', $latitude, $longitude);

        /** @var array{address: string, source: string}|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['address'])) {
            return [
                'address' => $cached['address'],
                'source' => 'cache',
            ];
        }

        $endpoint = trim((string) config('services.nominatim.endpoint', 'https://nominatim.openstreetmap.org/reverse'));
        if ($endpoint === '') {
            return null;
        }

        try {
            $response = Http::timeout((int) config('services.nominatim.timeout', 5))
                ->withHeaders([
                    'User-Agent' => (string) config('services.nominatim.user_agent', 'MAZSEH-Rental/1.0'),
                    'Accept-Language' => 'id-ID,id;q=0.9,en;q=0.5',
                ])
                ->acceptJson()
                ->get($endpoint, [
                    'format' => 'jsonv2',
                    'lat' => number_format($latitude, 6, '.', ''),
                    'lon' => number_format($longitude, 6, '.', ''),
                    'zoom' => 18,
                    'addressdetails' => 1,
                ]);

            if (! $response->successful()) {
                Log::warning('Reverse geocoding Nominatim mengembalikan status gagal', [
                    'status' => $response->status(),
                ]);

                return null;
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                return null;
            }

            $formatted = $this->formatAddress($payload);
            if ($formatted === null) {
                return null;
            }

            $result = [
                'address' => $formatted,
                'source' => 'nominatim',
            ];

            Cache::put($cacheKey, $result, now()->addHours(12));

            return $result;
        } catch (Throwable $e) {
            Log::warning('Gagal memanggil layanan reverse geocoding Nominatim', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Format komponen alamat dari respons Nominatim agar ringkas dan mudah dibaca driver/staf.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function formatAddress(array $payload): ?string
    {
        $details = is_array($payload['address'] ?? null) ? $payload['address'] : [];
        $parts = [];

        $landmark = $this->firstNonEmpty($details, ['amenity', 'building', 'shop', 'tourism', 'office', 'leisure']);
        $road = $this->firstNonEmpty($details, ['road', 'pedestrian', 'residential', 'footway', 'path']);
        $houseNumber = $this->firstNonEmpty($details, ['house_number']);

        if ($landmark !== null) {
            $parts[] = $landmark;
        }

        if ($road !== null) {
            $roadWithNumber = $houseNumber !== null ? $road.' No. '.$houseNumber : $road;
            $parts[] = $roadWithNumber;
        }

        $area = $this->firstNonEmpty($details, ['village', 'suburb', 'neighbourhood', 'quarter', 'hamlet']);
        if ($area !== null) {
            $parts[] = $area;
        }

        $district = $this->firstNonEmpty($details, ['city_district', 'municipality', 'subdistrict']);
        if ($district !== null) {
            $parts[] = $district;
        }

        $city = $this->firstNonEmpty($details, ['city', 'town', 'county', 'state_district']);
        if ($city !== null) {
            $parts[] = $city;
        }

        $state = $this->firstNonEmpty($details, ['state', 'region']);
        if ($state !== null) {
            $parts[] = $state;
        }

        $deduplicated = [];
        $seen = [];

        foreach ($parts as $part) {
            $normalized = Str::lower(trim($part));
            if ($normalized === '' || isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $deduplicated[] = trim($part);
        }

        $address = implode(', ', $deduplicated);

        if ($address === '') {
            $address = trim((string) ($payload['display_name'] ?? ''));
        }

        if ($address === '') {
            return null;
        }

        return Str::limit($address, 480, '');
    }

    /**
     * Ambil nilai string pertama yang tidak kosong dari daftar kunci alamat.
     *
     * @param  array<string, mixed>  $details
     * @param  array<int, string>  $keys
     */
    protected function firstNonEmpty(array $details, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $details[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
