<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;

class RentalDateRangeService
{
    public const int MIN_RENTAL_DAYS = 1;

    public const string ERROR_START_REQUIRED = 'Tanggal ambil wajib diisi.';

    public const string ERROR_START_INVALID = 'Format tanggal ambil tidak valid.';

    public const string ERROR_START_PAST = 'Tanggal ambil minimal hari ini.';

    public const string ERROR_END_REQUIRED = 'Tanggal kembali wajib diisi.';

    public const string ERROR_END_INVALID = 'Format tanggal kembali tidak valid.';

    public const string ERROR_END_NOT_AFTER_START = 'Tanggal kembali harus setelah tanggal ambil (minimal 1 hari sewa).';

    /**
     * Parse tanggal ISO kalender (YYYY-MM-DD) secara ketat tanpa overflow (mis. 2026-02-31).
     */
    public static function parseStrictDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $parsed->startOfDay();
    }

    /**
     * Pastikan rentang tanggal mulai dan selesai valid serta memiliki durasi minimal 1 hari.
     */
    public static function isValidRange(mixed $start, mixed $end, bool $allowPast = true): bool
    {
        $startDate = self::parseStrictDate($start);
        $endDate = self::parseStrictDate($end);

        if ($startDate === null || $endDate === null) {
            return false;
        }

        if (! $allowPast && $startDate->lessThan(now()->startOfDay())) {
            return false;
        }

        return $endDate->greaterThanOrEqualTo($startDate->copy()->addDays(self::MIN_RENTAL_DAYS));
    }

    /**
     * Hitung atribut `min` tanggal kembali (YYYY-MM-DD) berdasarkan tanggal ambil dan batas besok.
     */
    public static function minEndDate(mixed $start = null): string
    {
        $today = now()->startOfDay();
        $baseMin = $today->copy()->addDays(self::MIN_RENTAL_DAYS);
        $startDate = self::parseStrictDate($start);

        if ($startDate !== null && $startDate->greaterThanOrEqualTo($today)) {
            return $startDate->copy()->addDays(self::MIN_RENTAL_DAYS)->format('Y-m-d');
        }

        return $baseMin->format('Y-m-d');
    }

    /**
     * Validasi dan selesaikan parameter query `start` dan `end` untuk halaman publik dan checkout.
     *
     * Nilai tanggal yang sudah berformat YYYY-MM-DD dipertahankan apa adanya agar tidak berubah
     * diam-diam; caller menampilkan error dan memblokir aksi sewa ketika `is_valid` bernilai false.
     *
     * @return array{
     *     start: string,
     *     end: string,
     *     min_end: string,
     *     is_valid: bool,
     *     days: ?int,
     *     start_error: ?string,
     *     end_error: ?string,
     *     error: ?string,
     *     has_query: bool
     * }
     */
    public function resolveQueryRange(Request $request): array
    {
        $today = now()->startOfDay();
        $defaultStart = $today->copy()->addDay()->format('Y-m-d');
        $defaultEnd = $today->copy()->addDays(3)->format('Y-m-d');

        $query = $request->query->all();
        $hasStart = array_key_exists('start', $query);
        $hasEnd = array_key_exists('end', $query);
        $hasQuery = $hasStart || $hasEnd;

        $rawStart = $hasStart ? $query['start'] : $defaultStart;
        $startError = null;
        $startDate = null;

        if ($hasStart && ($rawStart === null || (is_string($rawStart) && trim($rawStart) === ''))) {
            $startError = self::ERROR_START_REQUIRED;
        } else {
            $startDate = self::parseStrictDate($rawStart);
            if ($startDate === null) {
                $startError = self::ERROR_START_INVALID;
            } elseif ($startDate->lessThan($today)) {
                $startError = self::ERROR_START_PAST;
            }
        }

        $fallbackEnd = ($hasStart && ! $hasEnd && $startDate !== null && $startDate->greaterThanOrEqualTo($today))
            ? $startDate->copy()->addDays(2)->format('Y-m-d')
            : $defaultEnd;

        $rawEnd = $hasEnd ? $query['end'] : $fallbackEnd;
        $endError = null;
        $endDate = null;

        if ($hasEnd && ($rawEnd === null || (is_string($rawEnd) && trim($rawEnd) === ''))) {
            $endError = self::ERROR_END_REQUIRED;
        } else {
            $endDate = self::parseStrictDate($rawEnd);
            if ($endDate === null) {
                $endError = self::ERROR_END_INVALID;
            } elseif ($startDate !== null && $endDate->lessThan($startDate->copy()->addDays(self::MIN_RENTAL_DAYS))) {
                $endError = self::ERROR_END_NOT_AFTER_START;
            }
        }

        $startValue = $startDate?->format('Y-m-d') ?? '';
        $endValue = $endDate?->format('Y-m-d') ?? '';
        $isValid = $startError === null && $endError === null;

        return [
            'start' => $startValue,
            'end' => $endValue,
            'min_end' => self::minEndDate($startDate?->format('Y-m-d')),
            'is_valid' => $isValid,
            'days' => ($isValid && $startDate !== null && $endDate !== null)
                ? (int) $startDate->diffInDays($endDate)
                : null,
            'start_error' => $startError,
            'end_error' => $endError,
            'error' => $startError ?? $endError,
            'has_query' => $hasQuery,
        ];
    }

    /**
     * Ambil pasangan query `start` dan `end` berbentuk string untuk dibawa ulang saat redirect.
     *
     * @return array<string, string>
     */
    public function preservedQueryParams(Request $request): array
    {
        $query = $request->query->all();
        $params = [];

        if (array_key_exists('start', $query)) {
            $rawStart = $query['start'];
            $params['start'] = is_string($rawStart) ? trim($rawStart) : '';
        }

        if (array_key_exists('end', $query)) {
            $rawEnd = $query['end'];
            $params['end'] = is_string($rawEnd) ? trim($rawEnd) : '';
        }

        return $params;
    }
}
