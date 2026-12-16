<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class GeminiModelRouter
{
    /**
     * Status HTTP yang aman untuk mencoba model cadangan berikutnya.
     *
     * @var array<int, int>
     */
    protected const RETRYABLE_HTTP_STATUSES = [404, 408, 429, 500, 502, 503, 504];

    /**
     * Status HTTP yang menandakan model sedang kehabisan kuota, overload, atau tidak tersedia
     * sehingga perlu diberi cooldown sementara di cache.
     *
     * @var array<int, int>
     */
    protected const COOLDOWN_HTTP_STATUSES = [404, 429, 503];

    protected const MIN_RETRY_AFTER_SECONDS = 15;

    protected const MAX_RETRY_AFTER_SECONDS = 300;

    /**
     * Mengambil daftar seluruh model Gemini terkonfigurasi secara berurutan (utama lalu cadangan),
     * sudah dibersihkan dari string kosong dan duplikat.
     *
     * @return array<int, string>
     */
    public function getConfiguredModels(): array
    {
        $primary = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
        if ($primary === '') {
            $primary = 'gemini-3.5-flash-lite';
        }

        $rawFallbacks = config('services.gemini.fallback_models', []);

        if (is_string($rawFallbacks)) {
            $fallbacks = explode(',', $rawFallbacks);
        } elseif (is_array($rawFallbacks)) {
            $fallbacks = $rawFallbacks;
        } else {
            $fallbacks = [];
        }

        $candidates = array_merge([$primary], $fallbacks);
        $normalized = [];

        foreach ($candidates as $model) {
            if (! is_string($model)) {
                continue;
            }

            $trimmed = trim($model);
            if ($trimmed !== '' && ! in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        $maxAttempts = max(1, (int) config('services.gemini.max_model_attempts', 3));

        return array_slice($normalized, 0, $maxAttempts);
    }

    /**
     * Mengambil daftar model yang siap dicoba (melewatkan model yang sedang cooldown).
     *
     * @return array<int, string>
     */
    public function getAvailableModels(): array
    {
        $available = [];

        foreach ($this->getConfiguredModels() as $model) {
            if (! $this->isInCooldown($model)) {
                $available[] = $model;
            }
        }

        return $available;
    }

    /**
     * Memeriksa apakah model tertentu sedang dalam masa cooldown.
     */
    public function isInCooldown(string $model): bool
    {
        if ($this->defaultCooldownSeconds() <= 0) {
            return false;
        }

        return Cache::has($this->cooldownCacheKey($model));
    }

    /**
     * Menandai model sedang tidak tersedia sementara di cache.
     */
    public function markUnavailable(string $model, ?int $retryAfterSeconds = null): void
    {
        $defaultTtl = $this->defaultCooldownSeconds();
        if ($defaultTtl <= 0) {
            return;
        }

        $ttl = $retryAfterSeconds !== null
            ? max(self::MIN_RETRY_AFTER_SECONDS, min(self::MAX_RETRY_AFTER_SECONDS, $retryAfterSeconds))
            : $defaultTtl;

        Cache::put($this->cooldownCacheKey($model), true, now()->addSeconds($ttl));
    }

    /**
     * Menghapus status cooldown untuk model tertentu.
     */
    public function clearCooldown(string $model): void
    {
        Cache::forget($this->cooldownCacheKey($model));
    }

    /**
     * Menentukan apakah status HTTP dari Gemini layak dilanjutkan ke model cadangan.
     */
    public function isRetryableStatus(int $status): bool
    {
        return in_array($status, self::RETRYABLE_HTTP_STATUSES, true);
    }

    /**
     * Menentukan apakah status HTTP harus memicu cooldown sementara untuk model terkait.
     */
    public function shouldCooldownStatus(int $status): bool
    {
        return in_array($status, self::COOLDOWN_HTTP_STATUSES, true);
    }

    /**
     * Mengekstrak nilai detik dari header HTTP Retry-After (format angka detik).
     */
    public function parseRetryAfterHeader(?string $headerValue): ?int
    {
        if ($headerValue === null) {
            return null;
        }

        $trimmed = trim($headerValue);
        if ($trimmed === '' || ! ctype_digit($trimmed)) {
            return null;
        }

        return (int) $trimmed;
    }

    /**
     * Mengambil durasi default cooldown (detik) dari konfigurasi.
     */
    protected function defaultCooldownSeconds(): int
    {
        return max(0, (int) config('services.gemini.cooldown_seconds', 60));
    }

    /**
     * Menghasilkan key cache yang aman untuk semua driver cache (array, database, file, redis).
     */
    protected function cooldownCacheKey(string $model): string
    {
        return 'gemini_model_cooldown:'.sha1(strtolower(trim($model)));
    }
}
