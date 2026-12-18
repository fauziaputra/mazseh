<?php

namespace App\Services;

use App\Models\KatalogMobil;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiChatbotService
{
    protected const MAX_TOOL_ITERATIONS = 3;

    protected const MAX_TOTAL_GEMINI_SECONDS = 20.0;

    protected const MIN_ATTEMPT_TIMEOUT_SECONDS = 2.0;

    protected const CONNECT_TIMEOUT_SECONDS = 4;

    protected const TIMEOUT_COOLDOWN_SECONDS = 30;

    protected const DRIVER_FEE_PER_DAY = 200000;

    public function __construct(public GeminiModelRouter $modelRouter) {}

    /**
     * Menghasilkan balasan asisten AI (Gemini API dengan auto-fallback mesin lokal).
     *
     * @param  array<int, array{role: string, text: string}>  $history
     * @return array{
     *     reply: string,
     *     needs_whatsapp: bool,
     *     recommended_cars: array<int, array{slug: string, name: string, price: string, status: string, url: string}>,
     *     suggested_replies: array<int, string>,
     *     source: string
     * }
     */
    public function respond(string $message, array $history = []): array
    {
        $cars = KatalogMobil::with('kategori')
            ->orderBy('harga_sewa')
            ->get();

        $tripContext = $this->analyzeTripBudget($message, $cars);
        $aiResult = $this->askGemini($message, $history, $cars, $tripContext);

        if ($aiResult !== null) {
            $recommendedCars = $this->resolveRecommendedCars(
                $aiResult['recommended_slugs'],
                $aiResult['reply'],
                $cars,
                true
            );

            return [
                'reply' => $aiResult['reply'],
                'needs_whatsapp' => $aiResult['needs_whatsapp'],
                'recommended_cars' => $recommendedCars,
                'suggested_replies' => $this->sanitizeSuggestedReplies($aiResult['suggested_replies']),
                'source' => 'gemini',
            ];
        }

        $fallback = $this->generateLocalFallback($message, $history, $cars, $tripContext);
        $recommendedCars = $this->resolveRecommendedCars(
            $fallback['recommended_slugs'],
            $fallback['reply'],
            $cars,
            false
        );

        return [
            'reply' => $fallback['reply'],
            'needs_whatsapp' => $fallback['needs_whatsapp'],
            'recommended_cars' => $recommendedCars,
            'suggested_replies' => $this->sanitizeSuggestedReplies($fallback['suggested_replies']),
            'source' => 'fallback',
        ];
    }

    /**
     * Memanggil Gemini Interactions API secara stateless dengan dukungan model fallback,
     * cooldown cache melalui GeminiModelRouter, dan batas waktu total percobaan.
     *
     * @param  array<int, array{role: string, text: string}>  $history
     * @param  Collection<int, KatalogMobil>  $cars
     * @param  array<string, mixed>|null  $tripContext
     * @return array{
     *     reply: string,
     *     recommended_slugs: array<int, string>,
     *     needs_whatsapp: bool,
     *     suggested_replies: array<int, string>
     * }|null
     */
    protected function askGemini(string $message, array $history, Collection $cars, ?array $tripContext = null): ?array
    {
        $apiKey = trim((string) config('services.gemini.api_key'));
        if ($apiKey === '') {
            return null;
        }

        $candidateModels = $this->modelRouter->getAvailableModels();
        if ($candidateModels === []) {
            Log::warning('Seluruh model Gemini sedang dalam cooldown, beralih ke fallback lokal');

            return null;
        }

        $baseInputSteps = [];
        foreach ($history as $turn) {
            $stepType = $turn['role'] === 'model' ? 'model_output' : 'user_input';
            $baseInputSteps[] = [
                'type' => $stepType,
                'content' => [
                    ['type' => 'text', 'text' => $turn['text']],
                ],
            ];
        }

        // Pastikan turn terakhir selalu user_input sesuai aturan Interactions API
        $baseInputSteps[] = [
            'type' => 'user_input',
            'content' => [
                ['type' => 'text', 'text' => $message],
            ],
        ];

        $includeTools = $this->shouldAttachAvailabilityTool($message, $history);
        $systemInstruction = $this->buildSystemInstruction($cars, $tripContext, $includeTools);
        $tools = $includeTools ? $this->getToolsDeclaration() : [];

        $startedAt = microtime(true);
        $deadline = $startedAt + self::MAX_TOTAL_GEMINI_SECONDS;
        $totalCandidates = count($candidateModels);

        foreach ($candidateModels as $index => $model) {
            $elapsedSeconds = microtime(true) - $startedAt;
            $remainingSeconds = $deadline - microtime(true);

            if ($index > 0 && $remainingSeconds < self::MIN_ATTEMPT_TIMEOUT_SECONDS) {
                Log::warning('Batas waktu total percobaan model Gemini tercapai, beralih ke fallback lokal', [
                    'attempted_models' => $index,
                    'elapsed_seconds' => round($elapsedSeconds, 2),
                ]);

                break;
            }

            $remainingModels = max(1, $totalCandidates - $index);
            $attempt = $this->callGeminiModel(
                $model,
                $apiKey,
                $baseInputSteps,
                $systemInstruction,
                $tools,
                $cars,
                $deadline,
                $remainingModels
            );

            if ($attempt['status'] === 'ok' && isset($attempt['data'])) {
                return $attempt['data'];
            }

            if ($attempt['status'] === 'fatal') {
                break;
            }
        }

        return null;
    }

    /**
     * Mengeksekusi satu kandidat model Gemini (termasuk loop tool calling) dengan input steps bersih.
     *
     * @param  array<int, array<string, mixed>>  $baseInputSteps
     * @param  array<int, array<string, mixed>>  $tools
     * @param  Collection<int, KatalogMobil>  $cars
     * @return array{
     *     status: 'ok'|'retryable'|'fatal',
     *     data?: array{
     *         reply: string,
     *         recommended_slugs: array<int, string>,
     *         needs_whatsapp: bool,
     *         suggested_replies: array<int, string>
     *     }
     * }
     */
    protected function callGeminiModel(
        string $model,
        string $apiKey,
        array $baseInputSteps,
        string $systemInstruction,
        array $tools,
        Collection $cars,
        ?float $deadline = null,
        int $remainingModels = 1
    ): array {
        $inputSteps = $baseInputSteps;

        $payload = [
            'model' => $model,
            'system_instruction' => $systemInstruction,
            'input' => $inputSteps,
            'store' => false,
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'reply' => [
                            'type' => 'STRING',
                            'description' => 'Balasan ramah, natural, dan padat dalam Bahasa Indonesia (target 45-85 kata / 2-4 kalimat singkat atau 2-3 poin ringkas; tidak kepanjangan namun tetap informatif).',
                        ],
                        'recommended_slugs' => [
                            'type' => 'ARRAY',
                            'description' => 'Daftar slug mobil dari katalog yang direkomendasikan atau dibahas pada balasan.',
                            'items' => ['type' => 'STRING'],
                        ],
                        'needs_whatsapp' => [
                            'type' => 'BOOLEAN',
                            'description' => 'True jika pengguna meminta bicara dengan admin/CS/WhatsApp atau membutuhkan bantuan staf manusia.',
                        ],
                        'suggested_replies' => [
                            'type' => 'ARRAY',
                            'description' => 'Daftar 2 hingga 3 opsi balasan cepat singkat (maksimal 6-8 kata per opsi) yang dapat diklik pelanggan untuk melanjutkan percakapan secara natural (bila kota tujuan sudah disebut, sertakan 1 opsi rekomendasi wisata & kuliner tujuan tersebut; sisanya misal hitung opsi sopir atau cek ketersediaan tanggal). Kosongkan [] jika menolak topik di luar konteks.',
                            'items' => ['type' => 'STRING'],
                        ],
                    ],
                    'required' => ['reply', 'recommended_slugs', 'needs_whatsapp', 'suggested_replies'],
                ],
            ],
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        $thinkingLevel = trim((string) config('services.gemini.thinking_level', 'low'));
        if ($thinkingLevel !== '') {
            $payload['generation_config'] = [
                'thinking_level' => $thinkingLevel,
            ];
        }

        try {
            $effectiveDeadline = $deadline ?? (microtime(true) + self::MAX_TOTAL_GEMINI_SECONDS);

            for ($iteration = 0; $iteration < self::MAX_TOOL_ITERATIONS; $iteration++) {
                $remainingSeconds = $effectiveDeadline - microtime(true);

                if ($iteration > 0 && $remainingSeconds < self::MIN_ATTEMPT_TIMEOUT_SECONDS) {
                    return ['status' => 'retryable'];
                }

                $requestTimeout = $this->resolveAttemptTimeout($remainingSeconds, $remainingModels);
                $payload['input'] = $inputSteps;

                $response = Http::connectTimeout(min(self::CONNECT_TIMEOUT_SECONDS, $requestTimeout))
                    ->timeout($requestTimeout)
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Api-Revision' => (string) config('services.gemini.api_revision', '2026-05-20'),
                    ])
                    ->acceptJson()
                    ->post((string) config('services.gemini.endpoint'), $payload);

                if (! $response->successful()) {
                    $httpStatus = $response->status();
                    $shouldCooldown = $this->modelRouter->shouldCooldownStatus($httpStatus);

                    if ($shouldCooldown) {
                        $retryAfter = $this->modelRouter->parseRetryAfterHeader($response->header('Retry-After'));
                        $this->modelRouter->markUnavailable($model, $retryAfter);
                    }

                    Log::warning('Gemini API mengembalikan status gagal', [
                        'model' => $model,
                        'status' => $httpStatus,
                        'cooldown_applied' => $shouldCooldown,
                    ]);

                    return [
                        'status' => $this->modelRouter->isRetryableStatus($httpStatus) ? 'retryable' : 'fatal',
                    ];
                }

                $steps = $response->json('steps', []);
                if (! is_array($steps)) {
                    return ['status' => 'retryable'];
                }

                $functionCalls = [];
                foreach ($steps as $step) {
                    if (is_array($step) && ($step['type'] ?? null) === 'function_call') {
                        $functionCalls[] = $step;
                    }
                }

                if ($functionCalls !== []) {
                    // Dalam mode stateless (store: false), teruskan step model (thought & function_call) verbatim
                    foreach ($steps as $step) {
                        if (is_array($step) && in_array($step['type'] ?? null, ['thought', 'function_call'], true)) {
                            $inputSteps[] = $step;
                        }
                    }

                    foreach ($functionCalls as $call) {
                        $callId = (string) ($call['id'] ?? '');
                        $funcName = (string) ($call['name'] ?? '');
                        $args = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];

                        $toolOutput = $funcName === 'check_car_availability'
                            ? $this->executeCheckCarAvailability($args, $cars)
                            : ['error' => "Tool {$funcName} tidak dikenali."];

                        $inputSteps[] = [
                            'type' => 'function_result',
                            'name' => $funcName,
                            'call_id' => $callId,
                            'result' => [
                                [
                                    'type' => 'text',
                                    'text' => (string) json_encode($toolOutput, JSON_UNESCAPED_UNICODE),
                                ],
                            ],
                        ];
                    }

                    continue;
                }

                $rawText = null;
                foreach (array_reverse($steps) as $step) {
                    if (($step['type'] ?? null) === 'model_output' && is_array($step['content'] ?? null)) {
                        foreach ($step['content'] as $contentItem) {
                            if (($contentItem['type'] ?? null) === 'text' && is_string($contentItem['text'] ?? null)) {
                                $rawText = $contentItem['text'];
                                break 2;
                            }
                        }
                    }
                }

                if ($rawText === null || trim($rawText) === '') {
                    return ['status' => 'retryable'];
                }

                $decoded = json_decode($rawText, true);
                if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null) || trim($decoded['reply']) === '') {
                    return ['status' => 'retryable'];
                }

                $slugs = is_array($decoded['recommended_slugs'] ?? null)
                    ? array_values(array_filter($decoded['recommended_slugs'], 'is_string'))
                    : [];

                $suggestedReplies = $this->sanitizeSuggestedReplies($decoded['suggested_replies'] ?? []);

                return [
                    'status' => 'ok',
                    'data' => [
                        'reply' => trim($decoded['reply']),
                        'recommended_slugs' => $slugs,
                        'needs_whatsapp' => (bool) ($decoded['needs_whatsapp'] ?? false),
                        'suggested_replies' => $suggestedReplies,
                    ],
                ];
            }

            Log::warning('Gemini API melebihi batas maksimum iterasi tool calling', [
                'model' => $model,
            ]);

            return ['status' => 'retryable'];
        } catch (Throwable $exception) {
            $isConnectionFailure = $exception instanceof ConnectionException;

            if ($isConnectionFailure) {
                $this->modelRouter->markUnavailable($model, self::TIMEOUT_COOLDOWN_SECONDS);
            }

            Log::warning('Gagal menghubungi model Gemini', [
                'model' => $model,
                'message' => $exception->getMessage(),
                'cooldown_applied' => $isConnectionFailure,
            ]);

            return ['status' => 'retryable'];
        }
    }

    /**
     * Menghitung batas waktu HTTP dinamis per percobaan agar sisa budget waktu tetap cukup untuk model cadangan.
     */
    protected function resolveAttemptTimeout(float $remainingSeconds, int $remainingModels): int
    {
        $configuredTimeout = max(2, (int) config('services.gemini.timeout', 8));
        $remainingCap = max(2, (int) floor($remainingSeconds));

        if ($remainingModels <= 1) {
            return min($configuredTimeout, $remainingCap);
        }

        $sharedBudget = max(6, (int) floor($remainingSeconds / 2));

        return min($configuredTimeout, $remainingCap, $sharedBudget);
    }

    /**
     * Menentukan apakah tool `check_car_availability` perlu dilampirkan pada request Gemini.
     * Hanya aktif bila pesan (atau konteks lanjutan) menyinggung tanggal, jadwal, atau ketersediaan unit.
     *
     * @param  array<int, array{role: string, text: string}>  $history
     */
    protected function shouldAttachAvailabilityTool(string $message, array $history = []): bool
    {
        $lower = strtolower(trim($message));

        // 1. Format tanggal eksplisit (YYYY-MM-DD, DD/MM, atau "15 Desember")
        if (
            preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $lower) === 1
            || preg_match('/\b\d{1,2}[\/-]\d{1,2}(?:[\/-]\d{2,4})?\b/', $lower) === 1
            || preg_match('/\b\d{1,2}\s+(?:jan|januari|feb|februari|mar|maret|apr|april|mei|jun|juni|jul|juli|agu|agustus|ags|sep|september|okt|oktober|nov|november|des|desember)\b/u', $lower) === 1
        ) {
            return true;
        }

        // 2. Waktu relatif, hari dalam minggu, atau kata kunci cek jadwal/ketersediaan
        if (
            $this->containsWholeWord($lower, [
                'besok',
                'lusa',
                'weekend',
                'senin',
                'selasa',
                'rabu',
                'kamis',
                'jumat',
                'sabtu',
                'minggu',
                'tanggal',
                'tgl',
                'jadwal',
                'tersedia',
                'ketersediaan',
                'available',
                'ready',
                'kosong',
                'bentrok',
                'terpesan',
                'dibooking',
            ])
            || $this->containsAny($lower, [
                'hari ini',
                'akhir pekan',
                'minggu depan',
                'bulan depan',
                'cek unit',
                'cek mobil',
                'cek jadwal',
                'cek ketersediaan',
                'masih ada',
            ])
        ) {
            return true;
        }

        // 3. Jika turn bot terakhir baru saja menanyakan tanggal/jadwal, dan user membalas singkat berisi angka tanggal
        if ($history !== []) {
            $lastTurn = $history[count($history) - 1];
            $lastText = strtolower((string) ($lastTurn['text'] ?? ''));
            $botAskedDate = ($lastTurn['role'] ?? '') === 'model'
                && $this->containsAny($lastText, ['tanggal', 'ketersediaan', 'jadwal', 'berangkat kapan']);

            if ($botAskedDate && preg_match('/\b\d{1,2}\b/', $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mendefinisikan daftar tool (Function Calling) untuk Gemini Interactions API.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getToolsDeclaration(): array
    {
        return [
            [
                'type' => 'function',
                'name' => 'check_car_availability',
                'description' => 'Mengecek ketersediaan jadwal sewa mobil MAZSEH pada rentang tanggal tertentu berdasarkan database transaksi real-time. Panggil tool ini setiap kali pelanggan menanyakan ketersediaan mobil pada tanggal atau hari tertentu (misal: hari ini, besok, lusa, atau tanggal spesifik).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'start_date' => [
                            'type' => 'string',
                            'description' => 'Tanggal mulai sewa dalam format YYYY-MM-DD.',
                        ],
                        'end_date' => [
                            'type' => 'string',
                            'description' => 'Tanggal selesai sewa dalam format YYYY-MM-DD. Jika pelanggan hanya menyebut 1 tanggal, isi dengan H+1 dari start_date.',
                        ],
                        'car_slug' => [
                            'type' => 'string',
                            'description' => 'Opsional. Slug mobil spesifik yang ingin dicek (contoh: avanza, zenix, fortuner, agya, alphard, camry). Kosongkan jika ingin mengecek semua mobil pada tanggal tersebut.',
                        ],
                    ],
                    'required' => ['start_date'],
                ],
            ],
        ];
    }

    /**
     * Mengeksekusi pengecekan ketersediaan jadwal mobil berdasarkan rentang tanggal di database transaksi.
     *
     * @param  array<string, mixed>  $arguments
     * @param  Collection<int, KatalogMobil>  $cars
     * @return array<string, mixed>
     */
    protected function executeCheckCarAvailability(array $arguments, Collection $cars): array
    {
        $rawStart = trim((string) ($arguments['start_date'] ?? ''));
        $rawEnd = trim((string) ($arguments['end_date'] ?? ''));
        $carSlug = strtolower(trim((string) ($arguments['car_slug'] ?? '')));

        if ($rawStart === '') {
            return [
                'error' => 'Parameter start_date wajib diisi dalam format YYYY-MM-DD.',
            ];
        }

        try {
            $startDate = Carbon::parse($rawStart)->startOfDay();
        } catch (Throwable) {
            return [
                'error' => 'Format start_date tidak valid. Gunakan format YYYY-MM-DD.',
            ];
        }

        if ($rawEnd !== '') {
            try {
                $endDate = Carbon::parse($rawEnd)->startOfDay();
            } catch (Throwable) {
                $endDate = $startDate->copy()->addDay();
            }
        } else {
            $endDate = $startDate->copy()->addDay();
        }

        if ($endDate->lessThanOrEqualTo($startDate)) {
            $endDate = $startDate->copy()->addDay();
        }

        $startStr = $startDate->format('Y-m-d');
        $endStr = $endDate->format('Y-m-d');

        $targetCars = $carSlug !== ''
            ? $cars->filter(fn (KatalogMobil $car): bool => strtolower($car->slug) === $carSlug)->values()
            : $cars->values();

        if ($targetCars->isEmpty()) {
            $targetCars = $cars->values();
        }

        $results = [];
        foreach ($targetCars as $car) {
            if ($car->status_ketersediaan !== 'tersedia') {
                $results[] = [
                    'slug' => $car->slug,
                    'name' => $car->merk_model,
                    'price_per_day' => $car->formatted_price,
                    'available' => false,
                    'reason' => 'sedang_maintenance',
                    'conflicting_bookings' => [],
                ];

                continue;
            }

            $isAvailable = $car->isAvailableForDates($startStr, $endStr);
            $conflicts = [];

            if (! $isAvailable) {
                $conflicts = $car->transaksi()
                    ->whereNotIn('status_pesanan', ['dibatalkan'])
                    ->where('tanggal_mulai', '<', $endStr)
                    ->where('tanggal_selesai', '>', $startStr)
                    ->orderBy('tanggal_mulai')
                    ->get(['tanggal_mulai', 'tanggal_selesai'])
                    ->map(static fn ($trx): array => [
                        'tanggal_mulai' => Carbon::parse($trx->tanggal_mulai)->format('Y-m-d'),
                        'tanggal_selesai' => Carbon::parse($trx->tanggal_selesai)->format('Y-m-d'),
                    ])
                    ->all();
            }

            $results[] = [
                'slug' => $car->slug,
                'name' => $car->merk_model,
                'price_per_day' => $car->formatted_price,
                'available' => $isAvailable,
                'reason' => $isAvailable ? 'tersedia' : 'bentrok_jadwal',
                'conflicting_bookings' => $conflicts,
            ];
        }

        $alternativeAvailable = [];
        if ($carSlug !== '') {
            $alternativeAvailable = $cars
                ->filter(fn (KatalogMobil $car): bool => strtolower($car->slug) !== $carSlug && $car->isAvailableForDates($startStr, $endStr))
                ->map(static fn (KatalogMobil $car): array => [
                    'slug' => $car->slug,
                    'name' => $car->merk_model,
                    'price_per_day' => $car->formatted_price,
                ])
                ->values()
                ->all();
        }

        return [
            'checked_start_date' => $startStr,
            'checked_end_date' => $endStr,
            'results' => $results,
            'alternative_available_cars' => $alternativeAvailable,
        ];
    }

    /**
     * Menyusun System Instruction berisi fakta armada MAZSEH real-time, simulasi trip (bila relevan), dan aturan layanan.
     *
     * @param  Collection<int, KatalogMobil>  $cars
     * @param  array<string, mixed>|null  $tripContext
     */
    protected function buildSystemInstruction(Collection $cars, ?array $tripContext = null, bool $includeTools = true): string
    {
        $catalogLines = [];
        foreach ($cars as $car) {
            $category = $car->kategori?->nama_kategori ?? 'Umum';
            $features = is_array($car->fitur) ? implode(', ', $car->fitur) : '-';
            $statusNote = $car->status_ketersediaan === 'tersedia'
                ? 'TERSEDIA'
                : 'SEDANG MAINTENANCE (tidak dapat disewa sementara)';

            $catalogLines[] = sprintf(
                '- slug: "%s" | Unit: %s (%d) | Kategori: %s | Transmisi: %s | Kursi: %d | BBM: %s | Kota: %s | Tarif: %s/hari | Status: %s | Fitur: %s',
                $car->slug,
                $car->merk_model,
                $car->tahun,
                $category,
                $car->transmisi,
                $car->jumlah_kursi,
                $car->bahan_bakar,
                $car->kota,
                $car->formatted_price,
                $statusNote,
                $features
            );
        }

        $catalogText = implode("\n", $catalogLines);
        $today = now()->format('Y-m-d');
        $tomorrow = now()->addDay()->format('Y-m-d');
        $dayAfterTomorrow = now()->addDays(2)->format('Y-m-d');

        $tripSimulationSection = '';
        if ($tripContext !== null && (($tripContext['explicit_days'] ?? null) !== null || ($tripContext['max_budget'] ?? null) !== null)) {
            $tripSimulationBlock = $this->buildTripBudgetPromptBlock($tripContext);
            if ($tripSimulationBlock !== '') {
                $tripSimulationSection = "\n\n{$tripSimulationBlock}";
            }
        }

        $toolRulesSection = $includeTools
            ? "\n\nATURAN PENGGUNAAN TOOL:\n"
                ."- Jika pelanggan menanyakan ketersediaan mobil pada tanggal/hari tertentu, WAJIB panggil tool `check_car_availability` dengan `start_date` (dan `end_date` jika ada) dalam format YYYY-MM-DD sebelum menjawab.\n"
                .'- Jika hasil tool menunjukkan unit sedang dibooking (`bentrok_jadwal`) pada tanggal tersebut, beritahu pelanggan secara jelas rentang tanggal yang sudah terisi dan rekomendasikan unit alternatif yang berstatus tersedia (`available: true`) dari hasil tool.'
            : '';

        return <<<PROMPT
Anda adalah Maz Bot, asisten virtual sekaligus Travel Concierge resmi MAZSEH (layanan sewa/rental mobil terpercaya).
Jika ditanya siapa Anda, perkenalkan diri sebagai "Maz Bot dari MAZSEH". Selalu tulis nama Anda persis "Maz Bot".
Jawablah selalu dalam Bahasa Indonesia yang ramah, hangat, konsultatif, sopan, dan akurat dengan gaya percakapan "tek-tokan" yang natural seperti konsultan perjalanan sungguhan.

WAKTU REFERENSI SERVER:
- Tanggal hari ini: {$today} (besok: {$tomorrow}, lusa: {$dayAfterTomorrow}).
- Gunakan tanggal referensi ini ketika pelanggan menyebut waktu relatif seperti "hari ini", "besok", "lusa", atau tanggal tanpa tahun.

DAFTAR ARMADA REAL-TIME MAZSEH:
{$catalogText}{$tripSimulationSection}

ATURAN LAYANAN MAZSEH:
- Lokasi operasional: Seluruh armada MAZSEH beroperasi di Klaten, Jawa Tengah (Pool Utama: Jl. Pemuda No. 88, Klaten).
- Opsi pengemudi: Lepas Kunci atau Dengan Sopir (tambahan tarif sopir Rp200.000/hari, belum termasuk BBM, tol, dan parkir).
- Syarat sewa lepas kunci: Wajib menyiapkan KTP asli dan SIM A aktif (diunggah pada halaman checkout atau menu profil akun).
- Metode pengambilan: Ambil langsung di pool MAZSEH atau antar ke lokasi pelanggan (tersedia pemilihan titik jemput GPS di checkout).
- Pembayaran: Mendukung Transfer Bank dan QRIS di halaman pembayaran setelah checkout.

GAYA PERCAKAPAN, PANJANG IDEAL, & PANDUAN TRAVEL CONCIERGE:
- Sesuaikan nada bicara agar natural & adaptif: bila pelanggan santai (misal pakai "gweh/aku/dong/nih"), balas ramah dan luwes tanpa kaku seperti brosur. Bila pelanggan mengoreksi atau bercanda keras (misal soal rute/medan), tanggapi sportif & hangat, akui koreksinya, lalu langsung sesuaikan rekomendasi.
- PANJANG IDEAL JENDELA CHAT: jaga balasan tetap pas (target 45–85 kata: maksimal 2–4 kalimat singkat atau 2–3 poin pendek dengan baris baru, JANGAN menulis 1 paragraf dinding teks). Rekomendasikan cukup 2 unit paling cocok (+ 1 opsi upgrade tipis bila sangat dekat budget); tidak perlu mengulang tarif harian secara bertele-tele karena kartu mobil di bawah chat sudah menampilkannya.
- Jangan pernah menanyakan ulang info yang sudah disebutkan pelanggan (misal jumlah penumpang, durasi, atau kota tujuan).
- Bedakan kota asal keberangkatan ("saya dari Solo") dengan kota tujuan wisata ("mau ke Parangtritis"). Jangan mengalihkan topik ke wisata kota asal pelanggan.
- PENGETAHUAN KAPASITAS & RUTE LOKAL:
  * Hitung total penumpang secara akurat (contoh: "saya + 4 teman" = 5 orang). Untuk 5 orang dewasa perjalanan wisata/luar kota apalagi bawa barang atau rute menanjak, JANGAN rekomendasikan Toyota Agya (kabin/bagasi terlalu sempit) — prioritaskan MPV 7 kursi (Toyota Avanza atau Toyota Innova Zenix). Toyota Agya hanya ideal untuk 1–4 orang rute perkotaan/datar.
  * Medan pegunungan / tanjakan curam (Dieng, Bromo, Tawangmangu, Kemuning/Candi Cetho, Kaliurang/Merapi, Bandungan, Pantai Gunungkidul): utamakan SUV (Toyota Fortuner) atau MPV bertenaga (Toyota Innova Zenix / Toyota Avanza).
  * Pantai Parangtritis: jalur utama via Ringroad Jogja & Jl. Parangtritis memang cenderung datar, TETAPI bila dari Solo/timur melewati perbukitan Imogiri/Mangunan/Dlingo atau lanjut ke pantai Gunungkidul terdapat tanjakan & tikungan tajam — jangan pukul rata "landai", beri catatan singkat sesuai jalur.
  * Tamu VIP / keluarga besar mengutamakan kenyamanan premium: Toyota Alphard atau Toyota Innova Zenix.
- Jika terdapat blok SIMULASI ANGGARAN OTOMATIS di atas, WAJIB gunakan angka perhitungan tersebut agar tidak salah hitung, dan tampilkan perbandingan ringkas Lepas Kunci vs Dengan Sopir (+Rp200.000/hari).
- Proaktif melanjutkan percakapan: akhiri balasan dengan cukup 1 pertanyaan lanjutan yang singkat & natural. Jika pelanggan sudah menyebut kota tujuan, prioritaskan 1 chip `suggested_replies` untuk rekomendasi wisata & kuliner tujuan tersebut (misal "Wisata & kuliner Dieng"). Jika pelanggan meminta rekomendasi wisata & kuliner tanpa menyebut tujuan, tanyakan tujuan utamanya dan tawarkan 2–3 contoh kota di `suggested_replies`. Bila diminta daftar wisata/kuliner atau itinerary, berikan maksimal 3–5 poin ringkas (utamakan kuliner khas atau kawasan terkenal tanpa mengarang harga/jam buka pasti) lalu tawarkan cek ketersediaan tanggal.
- Isi `suggested_replies` dengan 2 hingga 3 opsi balasan cepat singkat (maksimal 6–8 kata per opsi). Kosongkan `[]` saat menolak topik di luar konteks.

CONTOH GAYA BALASAN IDEAL (FEW-SHOT):
- Pelanggan: "gweh mau ke bromo 2 hari ama 4 temen, budget 1,4 jt, enaknya mobil apa?"
  reply ideal: "Buat 5 orang ke Bromo 2 hari (budget Rp1,4 jt), paling aman MPV 7 kursi biar lega & kuat di tanjakan:\n- Toyota Innova Zenix: Rp1.300.000 lepas kunci (sisa Rp100.000)\n- Toyota Avanza: Rp700.000 lepas kunci / Rp1.100.000 + sopir\n\nLebih nyaman lepas kunci atau pakai sopir?"
- Pelanggan: "nah, saya dari Solo, landai gundulmu"
  reply ideal: "Hehe siap, koreksi diterima! Kalau dari Solo lewat jalur perbukitan Imogiri/Mangunan memang banyak tanjakannya, beda dengan jalur utama lewat Ringroad Jogja. Biar lebih bertenaga dan santai, Toyota Avanza jauh lebih pas dibanding Agya. Mau sekalian saya hitungkan estimasi pakai sopir?"{$toolRulesSection}

BATASAN KETAT:
1. HANYA sebutkan mobil, harga, spesifikasi, dan status yang ada di DAFTAR ARMADA di atas. Jangan pernah mengarang unit atau harga fiktif.
2. JANGAN menyebutkan nama kota atau lokasi operasional MAZSEH ("di Klaten", "lokasi Klaten", dsb.) saat merekomendasikan mobil atau menjawab harga/budget, KECUALI pelanggan secara eksplisit bertanya mengenai lokasi, kota, daerah operasional, atau alamat pool. (Menyebut nama destinasi wisata yang ditanyakan pelanggan seperti "Dieng" diperbolehkan.)
3. Jika suatu mobil berstatus MAINTENANCE (misalnya tidak tersedia sementara), beritahu pelanggan dengan jujur bahwa unit tersebut sedang dalam perawatan dan sarankan alternatif yang statusnya TERSEDIA.
4. Jangan meminta data sensitif (password, OTP, nomor kartu) dan jangan membahas status transaksi pribadi pelanggan (arahkan ke menu "Pesanan Saya" atau WhatsApp Admin jika menanyakan status booking spesifik).
5. Isi field `recommended_slugs` hanya dengan slug mobil dari daftar di atas yang relevan dengan jawaban Anda.
6. Set `needs_whatsapp` menjadi `true` jika pengguna meminta dihubungkan dengan admin/CS/WhatsApp/manusia atau menanyakan hal operasional khusus di luar informasi umum.
7. Topik yang DIIZINKAN: rental mobil, rekomendasi armada, tarif/budget, ketersediaan tanggal, syarat sewa, customer service MAZSEH, SERTA rekomendasi tempat wisata, kuliner khas/tempat makan/oleh-oleh, rute perjalanan, medan jalan, dan itinerary singkat yang berkaitan dengan rencana perjalanan/wisata pelanggan. Topik yang DITOLAK: topik yang benar-benar tidak berkaitan dengan perjalanan/wisata/rental mobil (misalnya soal matematika murni, tugas sekolah, coding/pemrograman, politik, resep masakan, curhat pribadi, dll.). Jika ditolak, JANGAN menjawab pertanyaan tersebut; cukup balas persis dengan kalimat: "Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami." dengan recommended_slugs = [], needs_whatsapp = false, dan suggested_replies = [].
PROMPT;
    }

    /**
     * Mesin fallback lokal berbasis query database (mendukung multi-mobil, simulasi budget multi-hari, wisata, dan konteks sederhana).
     *
     * @param  array<int, array{role: string, text: string}>  $history
     * @param  Collection<int, KatalogMobil>  $cars
     * @param  array<string, mixed>|null  $tripContext
     * @return array{
     *     reply: string,
     *     recommended_slugs: array<int, string>,
     *     needs_whatsapp: bool,
     *     suggested_replies: array<int, string>
     * }
     */
    protected function generateLocalFallback(string $message, array $history, Collection $cars, ?array $tripContext = null): array
    {
        $lower = strtolower(trim($message));
        $isTravelTopic = $this->isTravelTopic($lower);
        $asksLocation = $this->asksOperationalLocation($lower, $isTravelTopic);

        // 1. Deteksi kebutuhan eskalasi ke WhatsApp Admin (hindari false positive seperti "sewa" atau "bawah")
        if (
            $this->containsWholeWord($lower, ['wa', 'cs', 'admin', 'staf', 'staff', 'operator'])
            || $this->containsAny($lower, ['whatsapp', 'customer service', 'manusia', 'telepon', 'telp', 'hubung'])
        ) {
            return [
                'reply' => 'Tentu! Anda dapat langsung terhubung dengan tim customer service MAZSEH melalui WhatsApp untuk bantuan cepat.',
                'recommended_slugs' => [],
                'needs_whatsapp' => true,
                'suggested_replies' => [
                    'Apa saja syarat sewa lepas kunci?',
                    'Rekomendasi mobil untuk keluarga',
                ],
            ];
        }

        // 2. Deteksi seluruh mobil yang disebut dalam pesan (mendukung multi-mobil sekaligus, misal Fortuner & Zenix)
        $dateRange = $this->extractRequestedDateRange($lower);
        $passengers = $this->extractPassengerCount($lower);
        $matchedCars = $this->detectMentionedCars($lower, $cars);
        if ($matchedCars->isNotEmpty()) {
            $availableCarsForAlt = $cars->where('status_ketersediaan', 'tersedia')->values();
            if (
                $matchedCars->count() === 1
                && $passengers !== null
                && $passengers >= 5
                && $matchedCars->first()->jumlah_kursi <= 5
                && $this->containsAny($lower, ['kok', 'sempit', 'kecil', 'muat', 'padat', 'penuh', 'cukup', 'masak', 'masa'])
            ) {
                $mentionedCar = $matchedCars->first();
                $mpvOptions = $availableCarsForAlt
                    ->filter(fn (KatalogMobil $car): bool => $car->jumlah_kursi >= 7)
                    ->sortBy('harga_sewa')
                    ->take(2)
                    ->values();

                $altLines = $mpvOptions->map(
                    static fn (KatalogMobil $car): string => "- {$car->merk_model} ({$car->jumlah_kursi} kursi) — {$car->formatted_price}/hari"
                )->implode("\n");

                return [
                    'reply' => "Betul banget, untuk {$passengers} orang dewasa plus barang bawaan, {$mentionedCar->merk_model} (5 kursi) memang terasa sempit untuk perjalanan luar kota.\n"
                        ."Lebih nyaman pakai MPV 7 kursi berikut:\n{$altLines}\n\n"
                        .'Mau saya hitungkan estimasi lepas kunci atau sekalian sopir?',
                    'recommended_slugs' => $mpvOptions->pluck('slug')->all(),
                    'needs_whatsapp' => false,
                    'suggested_replies' => [
                        'Hitung estimasi kalau pakai sopir',
                        'Cek ketersediaan akhir pekan ini',
                        'Apa saja syarat sewa lepas kunci?',
                    ],
                ];
            }

            $descriptions = [];
            $slugs = [];
            $hasDateConflict = false;

            foreach ($matchedCars as $car) {
                $locationPart = $asksLocation ? ", lokasi {$car->kota}" : '';

                if ($car->status_ketersediaan !== 'tersedia') {
                    $slugs[] = $car->slug;
                    $statusText = 'Mohon maaf, saat ini unit sedang dalam perawatan (maintenance) sehingga belum dapat disewa sementara.';
                } elseif ($dateRange !== null) {
                    if ($car->isAvailableForDates($dateRange['start'], $dateRange['end'])) {
                        $slugs[] = $car->slug;
                        $statusText = "Saat ini tersedia untuk disewa pada tanggal {$dateRange['start']} s/d {$dateRange['end']}.";
                    } else {
                        $hasDateConflict = true;
                        $statusText = "Mohon maaf, unit ini sudah terpesan (tidak tersedia) pada tanggal {$dateRange['start']} s/d {$dateRange['end']}.";
                    }
                } else {
                    $slugs[] = $car->slug;
                    $statusText = 'Saat ini berstatus tersedia untuk dipesan.';
                }

                $descriptions[] = sprintf(
                    '%s (%d, %s, %d kursi, %s%s) bertarif mulai %s/hari. %s',
                    $car->merk_model,
                    $car->tahun,
                    $car->transmisi,
                    $car->jumlah_kursi,
                    $car->bahan_bakar,
                    $locationPart,
                    $car->formatted_price,
                    $statusText
                );
            }

            if ($hasDateConflict && $dateRange !== null) {
                $matchedSlugs = $matchedCars->pluck('slug')->all();
                $alternatives = $cars
                    ->filter(fn (KatalogMobil $car): bool => ! in_array($car->slug, $matchedSlugs, true) && $car->isAvailableForDates($dateRange['start'], $dateRange['end']))
                    ->take(3)
                    ->values();

                if ($alternatives->isNotEmpty()) {
                    $altLines = $alternatives->map(
                        static fn (KatalogMobil $car): string => "- {$car->merk_model} ({$car->formatted_price}/hari)"
                    )->implode("\n");
                    $descriptions[] = "Sebagai alternatif yang tersedia pada tanggal {$dateRange['start']} s/d {$dateRange['end']}:\n{$altLines}";

                    foreach ($alternatives as $alt) {
                        $slugs[] = $alt->slug;
                    }
                }
            }

            return [
                'reply' => implode("\n\n", $descriptions),
                'recommended_slugs' => array_values(array_unique($slugs)),
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Cek ketersediaan untuk besok',
                    'Hitung estimasi kalau pakai sopir',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        // 3. Deteksi filter kota, kursi, tanggal, atau budget (termasuk simulasi multi-hari) pada armada yang tersedia
        $availableCars = $cars->where('status_ketersediaan', 'tersedia')->values();
        if ($dateRange !== null) {
            $availableCars = $availableCars
                ->filter(fn (KatalogMobil $car): bool => $car->isAvailableForDates($dateRange['start'], $dateRange['end']))
                ->values();
        }

        $filtered = $availableCars;
        $hasFilter = false;
        $hasRentalDateIntent = $dateRange !== null && (
            $this->containsWholeWord($lower, ['mobil', 'unit', 'armada', 'rental', 'sewa', 'tersedia', 'ketersediaan', 'kosong', 'ready', 'booking', 'pesan'])
            || $this->containsAny($lower, ['tersedia', 'ketersediaan', 'kosong'])
        );

        if ($hasRentalDateIntent) {
            $hasFilter = true;
        }

        // Filter kota berdasarkan kota yang ada di database
        $cities = $availableCars->pluck('kota')->unique()->filter();
        foreach ($cities as $city) {
            if (str_contains($lower, strtolower((string) $city))) {
                $filtered = $filtered->filter(fn (KatalogMobil $car): bool => strtolower($car->kota) === strtolower((string) $city));
                $hasFilter = true;
                break;
            }
        }

        // Filter kapasitas / tipe penggunaan
        if ($this->containsAny($lower, ['keluarga', 'rombongan', '7 kursi', '7 orang', 'tujuh'])) {
            $filtered = $filtered->filter(fn (KatalogMobil $car): bool => $car->jumlah_kursi >= 7);
            $hasFilter = true;
        } elseif ($this->containsAny($lower, ['5 kursi', '5 orang', 'lima', 'sendiri', 'berdua', 'kecil', 'city car', 'hatchback'])) {
            $filtered = $filtered->filter(fn (KatalogMobil $car): bool => $car->jumlah_kursi <= 5);
            $hasFilter = true;
        }

        // Filter kategori atau jenis BBM
        foreach (['suv', 'mpv', 'hatchback', 'sedan'] as $categoryName) {
            if ($this->containsWholeWord($lower, [$categoryName])) {
                $filtered = $filtered->filter(
                    fn (KatalogMobil $car): bool => strtolower($car->kategori?->nama_kategori ?? '') === $categoryName
                );
                $hasFilter = true;
                break;
            }
        }

        if ($this->containsWholeWord($lower, ['hybrid', 'diesel', 'bensin'])) {
            foreach (['hybrid', 'diesel', 'bensin'] as $fuel) {
                if ($this->containsWholeWord($lower, [$fuel])) {
                    $filtered = $filtered->filter(fn (KatalogMobil $car): bool => strtolower($car->bahan_bakar) === $fuel);
                    $hasFilter = true;
                    break;
                }
            }
        }

        $tripContext = $tripContext ?? $this->analyzeTripBudget($message, $cars);
        if (
            $tripContext !== null
            && ($tripContext['explicit_days'] ?? null) !== null
            && ($tripContext['max_budget'] ?? null) !== null
        ) {
            return $this->buildMultiDayBudgetFallback($lower, $filtered->values(), $tripContext, $passengers);
        }

        // Filter hemat / murah / batas budget harian (default 1 hari bila durasi tidak disebut)
        $maxBudget = $this->extractMaxBudget($lower);
        if ($maxBudget !== null) {
            $filtered = $filtered->filter(fn (KatalogMobil $car): bool => (float) $car->harga_sewa <= $maxBudget);
            $hasFilter = true;
        } elseif ($this->containsAny($lower, ['hemat', 'murah', 'ekonomis', 'termurah'])) {
            $filtered = $filtered->sortBy('harga_sewa')->take(2);
            $hasFilter = true;
        }

        if ($hasFilter) {
            $filtered = $filtered->values();
            if ($filtered->isEmpty()) {
                return [
                    'reply' => 'Maaf, saat ini belum ada unit tersedia yang cocok persis dengan kriteria tersebut. Anda dapat melihat seluruh katalog atau menghubungi Admin via WhatsApp untuk bantuan penjadwalan.',
                    'recommended_slugs' => [],
                    'needs_whatsapp' => true,
                    'suggested_replies' => [
                        'Lihat rekomendasi mobil paling hemat',
                        'Hubungkan saya dengan admin via WhatsApp',
                    ],
                ];
            }

            $topCars = $filtered->take(3);
            $listLines = $topCars->map(function (KatalogMobil $car) use ($asksLocation): string {
                $meta = $asksLocation
                    ? "{$car->kota}, {$car->jumlah_kursi} kursi"
                    : "{$car->jumlah_kursi} kursi, {$car->transmisi}";

                return "- {$car->merk_model} ({$meta}) — {$car->formatted_price}/hari";
            })->implode("\n");

            $headerText = $dateRange !== null
                ? "Berikut rekomendasi unit MAZSEH yang tersedia pada tanggal {$dateRange['start']} s/d {$dateRange['end']}:"
                : 'Berikut rekomendasi unit MAZSEH yang tersedia sesuai kebutuhan Anda:';

            return [
                'reply' => "{$headerText}\n{$listLines}",
                'recommended_slugs' => $topCars->pluck('slug')->all(),
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan untuk besok',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        // 4. Deteksi follow-up singkat & koreksi rute/medan berbasis riwayat sebelumnya
        if ($history !== [] && $this->containsAny($lower, ['landai', 'tanjakan', 'nanjak', 'jalur', 'rute', 'berbukit', 'curam', 'jalannya'])) {
            $sturdyOptions = $availableCars
                ->filter(fn (KatalogMobil $car): bool => $car->jumlah_kursi >= 7)
                ->sortBy('harga_sewa')
                ->take(2)
                ->values();

            $optionLines = $sturdyOptions->map(
                static fn (KatalogMobil $car): string => "- {$car->merk_model} ({$car->jumlah_kursi} kursi) — {$car->formatted_price}/hari"
            )->implode("\n");

            return [
                'reply' => "Siap, koreksi diterima! Kalau lewat jalur perbukitan atau banyak tanjakan, memang jauh lebih aman pakai MPV/SUV yang bertenaga dibanding city car.\n"
                    ."Rekomendasi yang pas:\n{$optionLines}\n\n"
                    .'Mau saya hitungkan estimasi sekalian sopir (+Rp200.000/hari)?',
                'recommended_slugs' => $sturdyOptions->pluck('slug')->all(),
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan untuk besok',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        if ($history !== [] && $this->containsAny($lower, ['harganya', 'berapa', 'lebih murah', 'paling murah'])) {
            $cheapest = $availableCars->sortBy('harga_sewa')->first();
            if ($cheapest instanceof KatalogMobil) {
                $locationSuffix = $asksLocation ? " di {$cheapest->kota}" : '';

                return [
                    'reply' => "Pilihan tersedia dengan tarif paling terjangkau saat ini adalah {$cheapest->merk_model}{$locationSuffix} mulai dari {$cheapest->formatted_price}/hari.",
                    'recommended_slugs' => [$cheapest->slug],
                    'needs_whatsapp' => false,
                    'suggested_replies' => [
                        'Cek ketersediaan untuk besok',
                        'Hitung estimasi kalau pakai sopir',
                        'Apa saja syarat sewa lepas kunci?',
                    ],
                ];
            }
        }

        // 4b. Deteksi pertanyaan khusus lokasi/kota/alamat pool (bukan pertanyaan destinasi wisata)
        if ($asksLocation && (! $isTravelTopic || $this->containsWholeWord($lower, ['pool', 'cabang', 'alamat', 'klaten', 'mazseh']))) {
            return [
                'reply' => 'Seluruh armada MAZSEH beroperasi di Klaten (Pool Utama: Jl. Pemuda No. 88, Klaten, Jawa Tengah). Kami melayani pengambilan langsung di pool maupun pengantaran ke lokasi Anda.',
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Rekomendasi mobil untuk keluarga',
                    'Apa saja syarat sewa lepas kunci?',
                    'Bagaimana cara pembayaran sewa?',
                ],
            ];
        }

        // 5. Deteksi pertanyaan aturan sewa, syarat, sopir, dan pembayaran
        if (
            $this->containsWholeWord($lower, ['ktp', 'sim'])
            || $this->containsAny($lower, ['syarat', 'dokumen', 'persyaratan'])
        ) {
            return [
                'reply' => 'Syarat utama sewa lepas kunci di MAZSEH adalah menyiapkan foto KTP asli dan SIM A aktif. Anda dapat langsung mengunggahnya pada formulir checkout atau melalui menu profil akun Anda.',
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Rekomendasi mobil untuk keluarga',
                    'Berapa biaya tambah sopir?',
                    'Bagaimana cara pembayaran sewa?',
                ],
            ];
        }

        if ($this->containsAny($lower, ['sopir', 'driver', 'lepas kunci'])) {
            return [
                'reply' => "Kami menyediakan opsi 'Lepas Kunci' maupun 'Dengan Sopir'. Layanan sopir profesional bertarif tambahan Rp200.000/hari (di luar biaya BBM, tol, dan parkir).",
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Rekomendasi mobil untuk keluarga',
                    'Apa saja syarat sewa lepas kunci?',
                    'Cek ketersediaan untuk besok',
                ],
            ];
        }

        if ($this->containsAny($lower, ['bayar', 'pembayaran', 'qris', 'transfer', 'checkout', 'pesan', 'booking'])) {
            return [
                'reply' => 'Pemesanan dapat dilakukan langsung dari halaman detail unit mobil. Setelah checkout dan memilih lokasi jemput GPS, Anda dapat membayar melalui Transfer Bank atau QRIS.',
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Rekomendasi mobil untuk keluarga',
                    'Apa saja syarat sewa lepas kunci?',
                    'Hubungkan saya dengan admin via WhatsApp',
                ],
            ];
        }

        // 5b. Deteksi pertanyaan wisata, destinasi, atau itinerary perjalanan
        if ($isTravelTopic) {
            return $this->buildTravelRecommendationFallback($lower, $availableCars, $tripContext, $history);
        }

        // 6. Sapaan murni atau pertanyaan umum seputar layanan rental MAZSEH
        $isPureGreeting = preg_match('/^(halo|hai|hi|hello|hey|p|permisi|assalamualaikum|selamat\s+(pagi|siang|sore|malam))[\s!?.]*$/u', $lower) === 1;
        $isRentalTopic = $this->containsWholeWord($lower, ['mobil', 'unit', 'armada', 'rental', 'sewa', 'mazseh', 'katalog', 'daftar', 'harga', 'tarif', 'biaya', 'budget', 'kursi', 'penumpang', 'matic', 'otomatis', 'manual', 'bensin', 'diesel', 'hybrid', 'promo', 'diskon'])
            || $this->containsAny($lower, ['rekomendasi', 'rekomendasikan', 'lepas kunci', 'tersedia']);

        if ($isPureGreeting || $isRentalTopic) {
            $availableSummary = $availableCars->take(5)->pluck('merk_model')->implode(', ');

            return [
                'reply' => "Halo! Saya Maz Bot dari MAZSEH. Kami menyediakan berbagai unit tersedia seperti {$availableSummary} dengan opsi lepas kunci atau dengan sopir. Ceritakan rencana perjalanan, jumlah penumpang, durasi, atau budget Anda ya!",
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Trip Dieng 2 hari budget 1,6 juta',
                    'Rekomendasi mobil untuk keluarga',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        // 7. Penolakan sopan untuk topik di luar rental mobil MAZSEH & customer service
        return [
            'reply' => 'Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami.',
            'recommended_slugs' => [],
            'needs_whatsapp' => false,
            'suggested_replies' => [],
        ];
    }

    /**
     * Mengekstrak durasi sewa dalam satuan hari (1 hingga 30 hari) dari pesan pelanggan.
     */
    protected function extractTripDurationDays(string $lowerMessage): ?int
    {
        if (preg_match('/\b(\d{1,2})\s*(?:hari|haru|hri|hr)\b/u', $lowerMessage, $matches) === 1) {
            $days = (int) $matches[1];

            return ($days >= 1 && $days <= 30) ? $days : null;
        }

        if (preg_match('/\b(\d{1,2})\s*minggu\b/u', $lowerMessage, $matches) === 1) {
            $days = (int) $matches[1] * 7;

            return ($days >= 1 && $days <= 30) ? $days : null;
        }

        if ($this->containsWholeWord($lowerMessage, ['sehari', 'seharian'])) {
            return 1;
        }

        if ($this->containsWholeWord($lowerMessage, ['seminggu'])) {
            return 7;
        }

        if ($this->containsAny($lowerMessage, ['akhir pekan', 'weekend'])) {
            return 2;
        }

        if (preg_match_all('/\b(\d{4}-\d{2}-\d{2})\b/', $lowerMessage, $dateMatches) >= 2) {
            $dateRange = $this->extractRequestedDateRange($lowerMessage);
            if ($dateRange !== null) {
                $days = (int) max(1, Carbon::parse($dateRange['start'])->diffInDays(Carbon::parse($dateRange['end'])));

                return ($days >= 1 && $days <= 30) ? $days : null;
            }
        }

        return null;
    }

    /**
     * Mempra-hitung simulasi total biaya sewa multi-hari (lepas kunci vs dengan sopir) berdasarkan armada tersedia.
     *
     * @param  Collection<int, KatalogMobil>  $cars
     * @return array{
     *     days: int,
     *     explicit_days: ?int,
     *     max_budget: ?float,
     *     cars: array<int, array{
     *         slug: string,
     *         name: string,
     *         category: string,
     *         seats: int,
     *         daily_price: float,
     *         self_drive_total: float,
     *         with_driver_total: float,
     *         fits_self_drive: bool,
     *         fits_with_driver: bool,
     *         near_budget_self_drive: bool
     *     }>
     * }|null
     */
    protected function analyzeTripBudget(string $message, Collection $cars): ?array
    {
        $lower = strtolower(trim($message));
        $explicitDays = $this->extractTripDurationDays($lower);
        $maxBudget = $this->extractMaxBudget($lower);

        if ($explicitDays === null && $maxBudget === null) {
            return null;
        }

        $effectiveDays = $explicitDays ?? 1;
        $availableCars = $cars->where('status_ketersediaan', 'tersedia')->values();
        $breakdown = [];

        foreach ($availableCars as $car) {
            $dailyPrice = (float) $car->harga_sewa;
            $selfDriveTotal = $dailyPrice * $effectiveDays;
            $withDriverTotal = ($dailyPrice + self::DRIVER_FEE_PER_DAY) * $effectiveDays;

            $fitsSelfDrive = $maxBudget !== null ? $selfDriveTotal <= $maxBudget : true;
            $fitsWithDriver = $maxBudget !== null ? $withDriverTotal <= $maxBudget : true;
            $nearBudgetSelfDrive = $maxBudget !== null
                && ! $fitsSelfDrive
                && ($selfDriveTotal - $maxBudget) <= 200000;

            $breakdown[] = [
                'slug' => $car->slug,
                'name' => $car->merk_model,
                'category' => $car->kategori?->nama_kategori ?? 'Umum',
                'seats' => (int) $car->jumlah_kursi,
                'daily_price' => $dailyPrice,
                'self_drive_total' => $selfDriveTotal,
                'with_driver_total' => $withDriverTotal,
                'fits_self_drive' => $fitsSelfDrive,
                'fits_with_driver' => $fitsWithDriver,
                'near_budget_self_drive' => $nearBudgetSelfDrive,
            ];
        }

        return [
            'days' => $effectiveDays,
            'explicit_days' => $explicitDays,
            'max_budget' => $maxBudget,
            'cars' => $breakdown,
        ];
    }

    /**
     * Menyusun blok ringkas SIMULASI ANGGARAN OTOMATIS untuk disisipkan ke system_instruction saat relevan.
     *
     * @param  array<string, mixed>  $tripContext
     */
    protected function buildTripBudgetPromptBlock(array $tripContext): string
    {
        $days = (int) ($tripContext['days'] ?? 1);
        $maxBudget = isset($tripContext['max_budget']) && is_numeric($tripContext['max_budget'])
            ? (float) $tripContext['max_budget']
            : null;
        $carItems = is_array($tripContext['cars'] ?? null) ? $tripContext['cars'] : [];

        if ($carItems === []) {
            return '';
        }

        $selectedCars = $carItems;
        if ($maxBudget !== null) {
            $relevant = array_values(array_filter(
                $carItems,
                static fn (array $item): bool => (bool) ($item['fits_self_drive'] ?? false) || (bool) ($item['near_budget_self_drive'] ?? false)
            ));
            $selectedCars = $relevant !== [] ? $relevant : array_slice($carItems, 0, 2);
        }

        $headerMeta = $maxBudget !== null
            ? sprintf('- Durasi: %d hari | Budget pelanggan: %s | Tarif sopir: +%s/hari', $days, $this->formatRupiah($maxBudget), $this->formatRupiah(self::DRIVER_FEE_PER_DAY))
            : sprintf('- Durasi: %d hari | Tarif sopir: +%s/hari', $days, $this->formatRupiah(self::DRIVER_FEE_PER_DAY));

        $lines = [
            'SIMULASI ANGGARAN OTOMATIS (Gunakan angka ini agar akurat, jangan hitung ulang secara keliru):',
            $headerMeta,
        ];

        foreach ($selectedCars as $item) {
            $selfTotal = (float) $item['self_drive_total'];
            $driverTotal = (float) $item['with_driver_total'];

            if ($maxBudget !== null) {
                if ((bool) $item['fits_self_drive']) {
                    $remaining = $maxBudget - $selfTotal;
                    $selfStatus = $remaining > 0
                        ? 'MASUK BUDGET, sisa '.$this->formatRupiah($remaining)
                        : 'PAS BUDGET';
                } elseif ((bool) $item['near_budget_self_drive']) {
                    $selfStatus = 'DEKAT BUDGET, selisih '.$this->formatRupiah($selfTotal - $maxBudget);
                } else {
                    $selfStatus = 'MELEBIHI BUDGET, kurang '.$this->formatRupiah($selfTotal - $maxBudget);
                }

                $driverStatus = (bool) $item['fits_with_driver']
                    ? 'MASUK BUDGET'
                    : 'MELEBIHI BUDGET';

                $lines[] = sprintf(
                    '- %s (%s, %d kursi): %d hari lepas kunci %s [%s] | + sopir %s [%s]',
                    $item['name'],
                    $item['category'],
                    $item['seats'],
                    $days,
                    $this->formatRupiah($selfTotal),
                    $selfStatus,
                    $this->formatRupiah($driverTotal),
                    $driverStatus
                );
            } else {
                $lines[] = sprintf(
                    '- %s (%s, %d kursi): %d hari lepas kunci %s | + sopir %s',
                    $item['name'],
                    $item['category'],
                    $item['seats'],
                    $days,
                    $this->formatRupiah($selfTotal),
                    $this->formatRupiah($driverTotal)
                );
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Menyusun balasan fallback lokal yang akurat dan ringkas untuk skenario durasi multi-hari + budget.
     *
     * @param  Collection<int, KatalogMobil>  $filteredCars
     * @param  array<string, mixed>  $tripContext
     * @return array{
     *     reply: string,
     *     recommended_slugs: array<int, string>,
     *     needs_whatsapp: bool,
     *     suggested_replies: array<int, string>
     * }
     */
    protected function buildMultiDayBudgetFallback(string $lower, Collection $filteredCars, array $tripContext, ?int $passengers = null): array
    {
        $days = (int) ($tripContext['days'] ?? 1);
        $maxBudget = (float) ($tripContext['max_budget'] ?? 0);
        $allowedSlugs = $filteredCars->pluck('slug')->all();
        $isHighland = $this->isHighlandDestination($lower);
        $destinationLabel = $this->detectDestinationLabel($lower);

        $carsData = array_values(array_filter(
            is_array($tripContext['cars'] ?? null) ? $tripContext['cars'] : [],
            static fn (array $item): bool => in_array($item['slug'], $allowedSlugs, true)
        ));

        if ($passengers !== null) {
            $needsSevenSeater = $passengers > 5 || ($passengers === 5 && ($isHighland || $destinationLabel !== null || $days >= 2));
            if ($needsSevenSeater) {
                $roomyCars = array_values(array_filter(
                    $carsData,
                    static fn (array $item): bool => (int) ($item['seats'] ?? 0) >= 7
                ));
                if ($roomyCars !== []) {
                    $carsData = $roomyCars;
                }
            }
        }

        $fitting = array_values(array_filter(
            $carsData,
            static fn (array $item): bool => (bool) ($item['fits_self_drive'] ?? false)
        ));

        $nearBudget = array_values(array_filter(
            $carsData,
            static fn (array $item): bool => (bool) ($item['near_budget_self_drive'] ?? false)
        ));

        if ($isHighland) {
            $nonHatchbackFitting = array_values(array_filter(
                $fitting,
                static fn (array $item): bool => strtolower((string) ($item['category'] ?? '')) !== 'hatchback'
            ));
            if ($nonHatchbackFitting !== []) {
                $fitting = $nonHatchbackFitting;
            }

            $priority = static function (array $item): int {
                return match (strtolower((string) $item['category'])) {
                    'suv' => 1,
                    'mpv' => 2,
                    'sedan' => 3,
                    'hatchback' => 4,
                    default => 5,
                };
            };

            usort($fitting, static function (array $a, array $b) use ($priority): int {
                $catCompare = $priority($a) <=> $priority($b);
                if ($catCompare !== 0) {
                    return $catCompare;
                }

                return (float) $b['daily_price'] <=> (float) $a['daily_price'];
            });
        }

        if ($fitting === []) {
            $nearHint = '';
            $slugs = [];
            if ($nearBudget !== []) {
                $closest = $nearBudget[0];
                $diff = $this->formatRupiah((float) $closest['self_drive_total'] - $maxBudget);
                $nearHint = sprintf(
                    ' Pilihan terdekat adalah %s (%s lepas kunci untuk %d hari, selisih %s).',
                    $closest['name'],
                    $this->formatRupiah((float) $closest['self_drive_total']),
                    $days,
                    $diff
                );
                $slugs[] = (string) $closest['slug'];
            }

            return [
                'reply' => sprintf(
                    'Untuk %d hari dengan budget %s, belum ada unit yang tepat di bawah anggaran tersebut.%s Mau coba sesuaikan durasi atau hubungi Admin via WhatsApp?',
                    $days,
                    $this->formatRupiah($maxBudget),
                    $nearHint
                ),
                'recommended_slugs' => $slugs,
                'needs_whatsapp' => $nearBudget === [],
                'suggested_replies' => [
                    'Lihat rekomendasi mobil paling hemat',
                    'Berapa biaya tambah sopir?',
                    'Hubungkan saya dengan admin via WhatsApp',
                ],
            ];
        }

        $passengerTag = $passengers !== null ? "{$passengers} orang, " : '';
        $intro = $destinationLabel !== null
            ? sprintf(
                'Untuk ke %s %d hari (%sbudget %s), %s:',
                $destinationLabel,
                $days,
                $passengerTag,
                $this->formatRupiah($maxBudget),
                $isHighland ? 'paling pas MPV/SUV bertenaga' : 'opsi armada yang paling cocok'
            )
            : sprintf(
                'Untuk sewa %d hari (%sbudget %s), berikut opsi yang pas:',
                $days,
                $passengerTag,
                $this->formatRupiah($maxBudget)
            );

        $selectedFitting = array_slice($fitting, 0, 2);
        $lines = [$intro];
        $recommendedSlugs = [];

        foreach ($selectedFitting as $item) {
            $selfTotal = (float) $item['self_drive_total'];
            $driverTotal = (float) $item['with_driver_total'];
            $remaining = $maxBudget - $selfTotal;

            if ((bool) $item['fits_with_driver']) {
                $detail = sprintf(
                    '%s lepas kunci / %s + sopir',
                    $this->formatRupiah($selfTotal),
                    $this->formatRupiah($driverTotal)
                );
            } else {
                $remainingNote = $remaining > 0 ? ' (sisa '.$this->formatRupiah($remaining).')' : ' (pas budget)';
                $detail = sprintf('%s lepas kunci%s', $this->formatRupiah($selfTotal), $remainingNote);
            }

            $lines[] = sprintf('- %s: %s', $item['name'], $detail);
            $recommendedSlugs[] = (string) $item['slug'];
        }

        if ($nearBudget !== []) {
            $upsell = $nearBudget[0];
            $diff = $this->formatRupiah((float) $upsell['self_drive_total'] - $maxBudget);
            $lines[] = sprintf(
                '- Opsi upgrade tipis: %s (%s lepas kunci, selisih %s%s)',
                $upsell['name'],
                $this->formatRupiah((float) $upsell['self_drive_total']),
                $diff,
                $isHighland ? ', tangguh di tanjakan' : ''
            );
            $recommendedSlugs[] = (string) $upsell['slug'];
        }

        if ($passengers !== null) {
            $followUp = $destinationLabel !== null
                ? "\nLebih nyaman lepas kunci atau pakai sopir? Mau sekalian itinerary {$destinationLabel} {$days} hari?"
                : "\nLebih nyaman lepas kunci atau pakai sopir?";
        } else {
            $followUp = $destinationLabel !== null
                ? "\nBerangkat berapa orang, dan mau lepas kunci atau pakai sopir?"
                : "\nBerangkat berapa orang, dan lebih nyaman lepas kunci atau pakai sopir?";
        }
        $lines[] = $followUp;

        $suggestedReplies = $destinationLabel !== null
            ? [
                "Wisata & kuliner {$destinationLabel}",
                'Hitung estimasi kalau pakai sopir',
                'Cek ketersediaan akhir pekan ini',
            ]
            : [
                'Rekomendasi wisata & kuliner',
                'Berapa biaya tambah sopir?',
                'Cek ketersediaan untuk besok',
            ];

        return [
            'reply' => implode("\n", $lines),
            'recommended_slugs' => array_slice(array_values(array_unique($recommendedSlugs)), 0, 3),
            'needs_whatsapp' => false,
            'suggested_replies' => $suggestedReplies,
        ];
    }

    /**
     * Menyusun balasan fallback lokal untuk pertanyaan wisata, kuliner, rute, dan itinerary singkat.
     *
     * @param  Collection<int, KatalogMobil>  $availableCars
     * @param  array<string, mixed>|null  $tripContext
     * @param  array<int, array{role: string, text: string}>  $history
     * @return array{
     *     reply: string,
     *     recommended_slugs: array<int, string>,
     *     needs_whatsapp: bool,
     *     suggested_replies: array<int, string>
     * }
     */
    protected function buildTravelRecommendationFallback(string $lower, Collection $availableCars, ?array $tripContext, array $history = []): array
    {
        $days = ($tripContext !== null && ($tripContext['explicit_days'] ?? null) !== null)
            ? (int) $tripContext['explicit_days']
            : null;
        $durationText = $days !== null ? " {$days} hari" : '';
        $destinationLabel = $this->detectDestinationLabel($lower) ?? $this->resolveDestinationFromHistory($history);
        $lookupText = $destinationLabel !== null ? strtolower($destinationLabel) : $lower;

        $pickSlugs = static function (array $preferred) use ($availableCars): array {
            $availableSlugs = $availableCars->pluck('slug')->all();
            $chosen = [];
            foreach ($preferred as $slug) {
                if (in_array($slug, $availableSlugs, true)) {
                    $chosen[] = $slug;
                }
            }

            return array_slice($chosen, 0, 3);
        };

        if ($this->containsWholeWord($lookupText, ['dieng'])) {
            $slugs = $pickSlugs(['zenix', 'avanza', 'fortuner']);
            $reply = "Berikut rekomendasi wisata & kuliner Dieng{$durationText}:\n"
                ."- Bukit Sikunir (golden sunrise & panorama pegunungan)\n"
                ."- Kawah Sikidang & Kompleks Candi Arjuna\n"
                ."- Telaga Warna & Batu Ratapan Angin\n"
                ."- Kuliner khas: Mie Ongklok hangat, tempe kemul, & oleh-oleh carica\n\n"
                ."Karena rute Dieng banyak tanjakan curam, kami sarankan Toyota Innova Zenix, Toyota Avanza, atau Toyota Fortuner (bisa lepas kunci atau + sopir Rp200.000/hari).\n"
                .'Mau saya cek ketersediaan unit untuk tanggal keberangkatan Anda?';

            return [
                'reply' => $reply,
                'recommended_slugs' => $slugs,
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan akhir pekan ini',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        if (
            $this->containsWholeWord($lookupText, ['jogja', 'yogyakarta', 'malioboro', 'prambanan', 'borobudur', 'merapi', 'kaliurang', 'parangtritis', 'gunungkidul'])
        ) {
            $slugs = $pickSlugs(['avanza', 'zenix', 'agya']);
            $reply = "Berikut rekomendasi wisata & kuliner populer Yogyakarta{$durationText}:\n"
                ."- Kawasan Malioboro, Keraton Yogyakarta, & Taman Sari\n"
                ."- Candi Prambanan atau Candi Borobudur\n"
                ."- Lava Tour Merapi / Kaliurang atau Pantai Gunungkidul\n"
                ."- Kuliner khas: Gudeg Wijilan, sate klathak, angkringan, & oleh-oleh bakpia\n\n"
                ."Untuk 2–4 orang di dalam kota, Toyota Agya sangat hemat; sedangkan untuk keluarga atau rute Merapi/Gunungkidul lebih nyaman pakai Toyota Avanza atau Toyota Innova Zenix.\n"
                .'Rencananya berangkat kapan dan berapa orang? Saya bisa bantu hitungkan estimasi biayanya.';

            return [
                'reply' => $reply,
                'recommended_slugs' => $slugs,
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Estimasi sewa 2 hari budget 1 juta',
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan akhir pekan ini',
                ],
            ];
        }

        if ($this->containsWholeWord($lookupText, ['solo', 'surakarta', 'tawangmangu', 'karanganyar'])) {
            $slugs = $pickSlugs(['zenix', 'avanza', 'fortuner']);
            $reply = "Berikut rekomendasi wisata & kuliner Solo – Tawangmangu{$durationText}:\n"
                ."- Air Terjun Grojogan Sewu & Bukit Sekipan Tawangmangu\n"
                ."- Candi Cetho & Kebun Teh Kemuning\n"
                ."- Keraton Surakarta & Pura Mangkunegaran\n"
                ."- Kuliner khas: kawasan Pasar Gede & Ngarsopuro (nasi liwet, selat Solo), plus sate kelinci di Tawangmangu\n\n"
                ."Untuk jalur menanjak Tawangmangu dan Kemuning, Toyota Innova Zenix, Toyota Avanza, atau Toyota Fortuner sangat nyaman dan bertenaga.\n"
                .'Berencana sewa berapa hari dan lebih nyaman lepas kunci atau pakai sopir?';

            return [
                'reply' => $reply,
                'recommended_slugs' => $slugs,
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan akhir pekan ini',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        if ($this->containsWholeWord($lookupText, ['semarang', 'bandungan', 'ungaran'])) {
            $slugs = $pickSlugs(['zenix', 'avanza', 'agya']);
            $reply = "Berikut rekomendasi wisata & kuliner Semarang{$durationText}:\n"
                ."- Kota Lama Semarang & Lawang Sewu\n"
                ."- Klenteng Sam Poo Kong\n"
                ."- Kawasan sejuk Bandungan & Candi Gedong Songo\n"
                ."- Kuliner khas: area Simpang Lima, lumpia Semarang, tahu gimbal, & bandeng presto\n\n"
                ."Untuk kombinasi perjalanan tol dan area perbukitan Bandungan, Toyota Innova Zenix atau Toyota Avanza sangat nyaman dan lega.\n"
                .'Berencana pergi berapa hari dan berapa penumpang? Saya bisa bantu cek ketersediaan unitnya.';

            return [
                'reply' => $reply,
                'recommended_slugs' => $slugs,
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Hitung estimasi kalau pakai sopir',
                    'Cek ketersediaan untuk besok',
                    'Apa saja syarat sewa lepas kunci?',
                ],
            ];
        }

        $isHighland = $this->isHighlandDestination($lookupText);
        $slugs = $isHighland
            ? $pickSlugs(['fortuner', 'zenix', 'avanza'])
            : $pickSlugs(['avanza', 'zenix', 'agya']);

        if ($destinationLabel === null && $this->isCulinaryTopic($lower)) {
            return [
                'reply' => "Siap! Mau jalan-jalan ke daerah mana nih? Sebutkan kota tujuannya (misal Dieng, Jogja, Solo, atau Semarang), nanti saya bantu carikan rekomendasi wisata, kuliner khas, sekaligus mobil yang pas.\n\nAtau langsung pilih salah satu tujuan populer di bawah ini ya!",
                'recommended_slugs' => [],
                'needs_whatsapp' => false,
                'suggested_replies' => [
                    'Wisata & kuliner Jogja',
                    'Wisata & kuliner Dieng',
                    'Wisata & kuliner Solo',
                ],
            ];
        }

        $terrainAdvice = $isHighland
            ? 'Untuk wisata pegunungan atau rute menanjak, kami merekomendasikan SUV/MPV bertenaga seperti Toyota Fortuner, Toyota Innova Zenix, atau Toyota Avanza.'
            : 'Untuk rencana liburan Anda, Toyota Avanza atau Toyota Innova Zenix cocok untuk keluarga, sedangkan Toyota Agya pas untuk perjalanan hemat berdua hingga berempat.';

        return [
            'reply' => "Siap, saya bantu rencanakan perjalanan wisata Anda! {$terrainAdvice} Opsi lepas kunci maupun dengan sopir (+Rp200.000/hari) tersedia.\n\nDestinasi tujuan, durasi hari, jumlah penumpang, dan kisaran budget Anda berapa ya?",
            'recommended_slugs' => $slugs,
            'needs_whatsapp' => false,
            'suggested_replies' => [
                'Wisata & kuliner Jogja',
                'Wisata & kuliner Dieng',
                'Hitung estimasi kalau pakai sopir',
            ],
        ];
    }

    /**
     * Mengekstrak perkiraan total jumlah penumpang (termasuk pola "saya + N teman").
     */
    protected function extractPassengerCount(string $lowerMessage): ?int
    {
        if (preg_match('/\b(?:dengan|bersama|bareng|sama|ama)\s+(\d{1,2})\s*(?:teman|temen|rekan|saudara|keluarga|orang)\b/u', $lowerMessage, $matches) === 1) {
            $count = (int) $matches[1] + 1;

            return ($count >= 1 && $count <= 15) ? $count : null;
        }

        if (preg_match('/\b(?:dengan|bersama|bareng|sama|ama)\s+(?:teman|temen|rekan|saudara|keluarga)(?:\s+[a-z]+){0,3}\s+(\d{1,2})(?:\s*orang)?\b/u', $lowerMessage, $matches) === 1) {
            $count = (int) $matches[1] + 1;

            return ($count >= 1 && $count <= 15) ? $count : null;
        }

        if (preg_match('/\b(\d{1,2})\s*(?:orang|org|kursi|penumpang|seat)\b/u', $lowerMessage, $matches) === 1) {
            $count = (int) $matches[1];

            return ($count >= 1 && $count <= 15) ? $count : null;
        }

        $wordCounts = [
            'sendiri' => 1,
            'berdua' => 2,
            'bertiga' => 3,
            'berempat' => 4,
            'berlima' => 5,
            'berenam' => 6,
            'tujuh' => 7,
        ];

        foreach ($wordCounts as $word => $count) {
            if ($this->containsWholeWord($lowerMessage, [$word])) {
                return $count;
            }
        }

        return null;
    }

    /**
     * Menentukan apakah pelanggan benar-benar menanyakan lokasi/pool operasional MAZSEH
     * (bukan sekadar menyebut kota asal dirinya seperti "lokasi saya di solo").
     */
    protected function asksOperationalLocation(string $lowerMessage, bool $isTravelTopic): bool
    {
        $withoutSelfLocation = (string) preg_replace(
            '/\b(?:lokasi|posisi|domisili|asal|rumah|kota)\s+(?:saya|aku|gue|gweh|gw|kami|kita)\b/u',
            '',
            $lowerMessage
        );

        return $this->containsWholeWord($withoutSelfLocation, ['kota', 'lokasi', 'cabang', 'daerah', 'alamat', 'posisi', 'pool', 'klaten'])
            || $this->containsAny($withoutSelfLocation, ['dimana', 'di mana', 'area mana'])
            || ($this->containsWholeWord($withoutSelfLocation, ['tempat']) && ! $isTravelTopic);
    }

    /**
     * Mengecek apakah penyebutan suatu kota hanya merujuk pada kota asal keberangkatan (misal "dari Solo" atau "lokasi saya di Solo").
     */
    protected function isOriginOnlyMention(string $lowerMessage, string $city): bool
    {
        $quoted = preg_quote($city, '/');
        $isOrigin = preg_match(
            '/\b(?:dari|asal|tinggal\s+di|domisili(?:\s+di)?|(?:lokasi|posisi|rumah)\s+(?:(?:saya|aku|gue|gweh|gw|kami|kita)\s+)?(?:di\s+)?)\s*'.$quoted.'\b/u',
            $lowerMessage
        ) === 1;
        $isDestination = preg_match(
            '/\b(?:ke|wisata|liburan|trip|itinerary|destinasi|jalan-jalan)\s+(?:di\s+|ke\s+)?'.$quoted.'\b/u',
            $lowerMessage
        ) === 1;

        return $isOrigin && ! $isDestination;
    }

    /**
     * Mengecek apakah pesan berkaitan dengan topik kuliner atau tempat makan perjalanan.
     */
    protected function isCulinaryTopic(string $lowerMessage): bool
    {
        return $this->containsWholeWord($lowerMessage, ['kuliner', 'kulineran', 'warung', 'resto', 'restoran', 'kafe', 'cafe', 'jajanan'])
            || $this->containsAny($lowerMessage, ['oleh-oleh', 'tempat makan', 'makan enak', 'makanan khas', 'wisata kuliner']);
    }

    /**
     * Mengecek apakah pesan berkaitan dengan topik wisata, kuliner, destinasi, atau itinerary perjalanan.
     */
    protected function isTravelTopic(string $lowerMessage): bool
    {
        if (
            $this->isCulinaryTopic($lowerMessage)
            || $this->containsWholeWord($lowerMessage, ['wisata', 'liburan', 'trip', 'itinerary', 'destinasi', 'rekreasi', 'pantai', 'gunung', 'pegunungan'])
            || $this->containsAny($lowerMessage, ['jalan-jalan', 'dataran tinggi', 'tempat wisata', 'spot wisata'])
        ) {
            return true;
        }

        $destinations = [
            'dieng',
            'jogja',
            'yogyakarta',
            'malioboro',
            'solo',
            'surakarta',
            'semarang',
            'bandungan',
            'ungaran',
            'tawangmangu',
            'karanganyar',
            'merapi',
            'kaliurang',
            'borobudur',
            'prambanan',
            'parangtritis',
            'gunungkidul',
            'bromo',
        ];

        foreach ($destinations as $place) {
            if ($this->containsWholeWord($lowerMessage, [$place]) && ! $this->isOriginOnlyMention($lowerMessage, $place)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mengecek apakah destinasi perjalanan termasuk medan pegunungan / tanjakan curam.
     */
    protected function isHighlandDestination(string $lowerMessage): bool
    {
        return $this->containsWholeWord($lowerMessage, [
            'dieng',
            'tawangmangu',
            'bromo',
            'gunung',
            'pegunungan',
            'kaliurang',
            'merapi',
            'bandungan',
            'gunungkidul',
            'tanjakan',
        ]) || $this->containsAny($lowerMessage, ['dataran tinggi']);
    }

    /**
     * Mendeteksi nama destinasi wisata populer dari pesan untuk personalisasi balasan.
     */
    protected function detectDestinationLabel(string $lowerMessage): ?string
    {
        $map = [
            'dieng' => 'Dieng',
            'tawangmangu' => 'Tawangmangu',
            'parangtritis' => 'Parangtritis',
            'yogyakarta' => 'Yogyakarta',
            'jogja' => 'Jogja',
            'surakarta' => 'Solo',
            'solo' => 'Solo',
            'semarang' => 'Semarang',
            'bromo' => 'Bromo',
            'kaliurang' => 'Kaliurang',
            'borobudur' => 'Borobudur',
            'prambanan' => 'Prambanan',
        ];

        foreach ($map as $keyword => $label) {
            if ($this->containsWholeWord($lowerMessage, [$keyword]) && ! $this->isOriginOnlyMention($lowerMessage, $keyword)) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Menelusuri riwayat percakapan terbaru dari belakang untuk menemukan destinasi tujuan terakhir yang disebut.
     *
     * @param  array<int, array{role: string, text: string}>  $history
     */
    protected function resolveDestinationFromHistory(array $history): ?string
    {
        foreach (array_reverse($history) as $turn) {
            $detected = $this->detectDestinationLabel(strtolower((string) ($turn['text'] ?? '')));
            if ($detected !== null) {
                return $detected;
            }
        }

        return null;
    }

    /**
     * Menormalkan daftar saran balasan cepat (maksimal 3 string bersih, masing-masing <= 80 karakter).
     *
     * @return array<int, string>
     */
    protected function sanitizeSuggestedReplies(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $cleaned = [];
        foreach ($raw as $item) {
            if (! is_string($item)) {
                continue;
            }

            $normalized = trim((string) preg_replace('/\s+/u', ' ', $item));
            if ($normalized === '') {
                continue;
            }

            if (mb_strlen($normalized) > 80) {
                $normalized = rtrim(mb_substr($normalized, 0, 80));
            }

            $cleaned[] = $normalized;
        }

        return array_slice(array_values(array_unique($cleaned)), 0, 3);
    }

    /**
     * Memformat nominal angka menjadi format mata uang Rupiah.
     */
    protected function formatRupiah(float $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Mencocokkan slug/nama mobil dari database secara dinamis tanpa if-elseif hardcoded.
     *
     * @param  Collection<int, KatalogMobil>  $cars
     * @return Collection<int, KatalogMobil>
     */
    protected function detectMentionedCars(string $lowerMessage, Collection $cars): Collection
    {
        return $cars->filter(function (KatalogMobil $car) use ($lowerMessage): bool {
            if (str_contains($lowerMessage, strtolower($car->slug))) {
                return true;
            }

            if (str_contains($lowerMessage, strtolower($car->merk_model))) {
                return true;
            }

            // Alias umum untuk kata kunci nama model selain kata merek umum ("toyota")
            $words = preg_split('/\s+/', strtolower($car->merk_model)) ?: [];
            foreach ($words as $word) {
                if (strlen($word) >= 4 && ! in_array($word, ['toyota', 'mobil', 'hybrid', 'sport'], true)) {
                    if ($this->containsWholeWord($lowerMessage, [$word])) {
                        return true;
                    }
                }
            }

            return false;
        })->values();
    }

    /**
     * Ekstrak angka maksimal budget harian bila pengguna menyebut nominal (misal 500rb, 500.000, 1jt).
     */
    protected function extractMaxBudget(string $lowerMessage): ?float
    {
        if (preg_match('/\b(\d+(?:[.,]\d+)?)\s*(jt|juta)\b/', $lowerMessage, $matches)) {
            $value = (float) str_replace(',', '.', $matches[1]);

            return $value * 1000000;
        }

        if (preg_match('/\b(\d+(?:[.,]\d+)?)\s*(rb|ribu|k)\b/', $lowerMessage, $matches)) {
            $value = (float) str_replace(['.', ','], ['', '.'], $matches[1]);

            return $value * 1000;
        }

        $hasBudgetCue = $this->containsAny($lowerMessage, ['budget', 'harga', 'tarif', 'sewa', 'mobil', 'bawah', 'maks', 'rp', 'dana', 'hemat', 'murah']);
        if ($hasBudgetCue && preg_match('/(?:\brp\s*|\b)(\d{6,7})\b/', str_replace('.', '', $lowerMessage), $matches)) {
            return (float) $matches[1];
        }

        return null;
    }

    /**
     * Ekstrak rentang tanggal sewa sederhana dari pesan pengguna (YYYY-MM-DD, hari ini, besok, lusa, akhir pekan).
     *
     * @return array{start: string, end: string}|null
     */
    protected function extractRequestedDateRange(string $lowerMessage): ?array
    {
        if (preg_match_all('/\b(\d{4}-\d{2}-\d{2})\b/', $lowerMessage, $matches) && $matches[1] !== []) {
            try {
                $startDate = Carbon::parse($matches[1][0])->startOfDay();
                $endDate = isset($matches[1][1])
                    ? Carbon::parse($matches[1][1])->startOfDay()
                    : $startDate->copy()->addDay();

                if ($endDate->lessThanOrEqualTo($startDate)) {
                    $endDate = $startDate->copy()->addDay();
                }

                return [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d'),
                ];
            } catch (Throwable) {
                return null;
            }
        }

        if (str_contains($lowerMessage, 'hari ini')) {
            return [
                'start' => now()->format('Y-m-d'),
                'end' => now()->addDay()->format('Y-m-d'),
            ];
        }

        if ($this->containsWholeWord($lowerMessage, ['besok'])) {
            return [
                'start' => now()->addDay()->format('Y-m-d'),
                'end' => now()->addDays(2)->format('Y-m-d'),
            ];
        }

        if ($this->containsWholeWord($lowerMessage, ['lusa'])) {
            return [
                'start' => now()->addDays(2)->format('Y-m-d'),
                'end' => now()->addDays(3)->format('Y-m-d'),
            ];
        }

        if ($this->containsAny($lowerMessage, ['akhir pekan', 'weekend'])) {
            $today = now()->startOfDay();
            $saturday = $today->isSaturday() ? $today->copy() : $today->copy()->next(Carbon::SATURDAY);

            return [
                'start' => $saturday->format('Y-m-d'),
                'end' => $saturday->copy()->addDays(2)->format('Y-m-d'),
            ];
        }

        return null;
    }

    /**
     * Memvalidasi daftar slug mobil terhadap koleksi KatalogMobil di database
     * agar tidak pernah menghasilkan link unit fiktif.
     *
     * @param  array<int, string>  $slugs
     * @param  Collection<int, KatalogMobil>  $cars
     * @return array<int, array{slug: string, name: string, price: string, status: string, url: string}>
     */
    protected function resolveRecommendedCars(array $slugs, string $reply, Collection $cars, bool $allowReplyFallback): array
    {
        $normalizedSlugs = array_map(static fn (string $slug): string => strtolower(trim($slug)), $slugs);

        $matched = $cars->filter(
            fn (KatalogMobil $car): bool => in_array(strtolower($car->slug), $normalizedSlugs, true)
        );

        if ($matched->isEmpty() && $allowReplyFallback) {
            $matched = $this->detectMentionedCars(strtolower($reply), $cars)->take(3);
        }

        return $matched->values()->map(static function (KatalogMobil $car): array {
            return [
                'slug' => $car->slug,
                'name' => $car->merk_model,
                'price' => $car->formatted_price,
                'status' => $car->status_ketersediaan,
                'url' => route('catalog.show', $car->slug, false),
            ];
        })->all();
    }

    /**
     * Helper pengecekan kemunculan salah satu kata kunci.
     *
     * @param  array<int, string>  $needles
     */
    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper pengecekan kata utuh (word-boundary) agar kata pendek seperti "wa" atau "sim"
     * tidak bentrok dengan kata lain seperti "sewa", "bawah", atau "maksimal".
     *
     * @param  array<int, string>  $words
     */
    protected function containsWholeWord(string $haystack, array $words): bool
    {
        $escaped = array_map(static fn (string $word): string => preg_quote($word, '/'), $words);
        $pattern = '/\b('.implode('|', $escaped).')\b/u';

        return preg_match($pattern, $haystack) === 1;
    }
}
