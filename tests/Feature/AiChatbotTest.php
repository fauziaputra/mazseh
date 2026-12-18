<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\AiChatbotService;
use App\Services\GeminiModelRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * Memastikan tamu belum login dapat mengirim pesan dan user_id tersimpan sebagai null.
     */
    public function test_tamu_dapat_mengirim_pesan_chat_dan_user_id_disimpan_null(): void
    {
        $response = $this->postJson('/ai-chat', [
            'message' => 'Halo MAZSEH',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'reply',
            'status',
            'whatsapp_url',
            'recommended_cars',
        ]);

        $this->assertDatabaseHas('sesi_chat_ai', [
            'user_id' => null,
            'pesan_pelanggan' => 'Halo MAZSEH',
            'status_sesi' => 'diselesaikan_ai',
        ]);
    }

    /**
     * Memastikan pengguna login mengirim pesan chat dan user_id tersimpan sesuai akunnya.
     */
    public function test_pengguna_login_mengirim_pesan_chat_dan_user_id_tersimpan(): void
    {
        $user = User::create([
            'name' => 'Chatbot User',
            'email' => 'chatbot_user@mazseh.test',
            'password' => Hash::make('Rahasia123'),
            'role' => 'pelanggan',
            'phone' => '081234567801',
        ]);

        $response = $this->actingAs($user)->postJson('/ai-chat', [
            'message' => 'Bagaimana syarat lepas kunci?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'diselesaikan_ai');

        $this->assertDatabaseHas('sesi_chat_ai', [
            'user_id' => $user->id,
            'pesan_pelanggan' => 'Bagaimana syarat lepas kunci?',
        ]);
    }

    /**
     * Memastikan fallback lokal mampu menjawab pertanyaan multi-mobil (Fortuner & Zenix) sekaligus.
     */
    public function test_fallback_lokal_menjawab_pertanyaan_multi_mobil_fortuner_dan_zenix(): void
    {
        $response = $this->postJson('/ai-chat', [
            'message' => 'Berapa tarif sewa Toyota Fortuner dan Innova Zenix?',
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');
        $this->assertStringContainsString('Fortuner', $reply);
        $this->assertStringContainsString('Zenix', $reply);
        $this->assertStringNotContainsStringIgnoringCase('klaten', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('fortuner', $recommendedSlugs);
        $this->assertContains('zenix', $recommendedSlugs);

        $recommendedUrls = collect($response->json('recommended_cars'))->pluck('url')->all();
        $this->assertContains(route('catalog.show', 'fortuner', false), $recommendedUrls);
        $this->assertContains(route('catalog.show', 'zenix', false), $recommendedUrls);
    }

    /**
     * Memastikan fallback lokal menginformasikan status maintenance pada Toyota Camry.
     */
    public function test_fallback_lokal_menginformasikan_status_maintenance_camry(): void
    {
        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Camry tersedia?',
        ]);

        $response->assertStatus(200);
        $reply = strtolower((string) $response->json('reply'));
        $this->assertTrue(
            str_contains($reply, 'maintenance') || str_contains($reply, 'perawatan')
        );
    }

    /**
     * Memastikan fallback lokal menyaring mobil berdasarkan budget tanpa menyebut nama kota kecuali diminta.
     */
    public function test_fallback_lokal_filter_budget_dan_kota_mengembalikan_unit_tersedia(): void
    {
        // 1. Tanya budget tanpa menyebut kota -> tidak boleh menyebut "Klaten"
        $response = $this->postJson('/ai-chat', [
            'message' => 'Budget saya cuma 400 ribu, kira kira pake mobil apa ya?',
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');
        $this->assertStringContainsString('Agya', $reply);
        $this->assertStringContainsString('Avanza', $reply);
        $this->assertStringNotContainsStringIgnoringCase('klaten', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('agya', $recommendedSlugs);
        $this->assertContains('avanza', $recommendedSlugs);
        $this->assertNotContains('fortuner', $recommendedSlugs);

        // 2. Tanya lokasi secara eksplisit -> wajib menyebut "Klaten"
        $locationResponse = $this->postJson('/ai-chat', [
            'message' => 'Di kota mana lokasi pool rental MAZSEH berada?',
        ]);

        $locationResponse->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase('klaten', (string) $locationResponse->json('reply'));
    }

    /**
     * Memastikan eskalasi WhatsApp mengembalikan status dialihkan_ke_wa dan nomor resmi 6285785180423.
     */
    public function test_eskalasi_whatsapp_mengembalikan_status_dialihkan_dan_nomor_resmi(): void
    {
        $response = $this->postJson('/ai-chat', [
            'message' => 'Hubungkan saya dengan admin via WhatsApp',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'dialihkan_ke_wa');
        $this->assertStringStartsWith(
            'https://wa.me/6285785180423?text=',
            (string) $response->json('whatsapp_url')
        );
    }

    /**
     * Memastikan integrasi Gemini Interactions API mengirim konteks armada & multi-turn history serta memparsing recommended_cars.
     */
    public function test_integrasi_gemini_api_sukses_dengan_konteks_dan_multi_turn_history(): void
    {
        config(['services.gemini.api_key' => 'fake-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_test_123',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Untuk perjalanan keluarga, Toyota Innova Zenix sangat nyaman dengan tarif Rp650.000/hari.',
                                    'recommended_slugs' => ['zenix', 'slug-fiktif-tidak-ada'],
                                    'needs_whatsapp' => false,
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Kalau yang paling nyaman untuk keluarga?',
            'history' => [
                ['role' => 'user', 'text' => 'Halo, saya mau sewa mobil.'],
                ['role' => 'model', 'text' => 'Halo! Ada rencana perjalanan ke mana?'],
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'diselesaikan_ai');
        $response->assertJsonPath('reply', 'Untuk perjalanan keluarga, Toyota Innova Zenix sangat nyaman dengan tarif Rp650.000/hari.');

        $recommended = $response->json('recommended_cars');
        $this->assertCount(1, $recommended);
        $this->assertSame('zenix', $recommended[0]['slug']);
        $this->assertSame(route('catalog.show', 'zenix', false), $recommended[0]['url']);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $body = $request->data();
            $input = $body['input'] ?? [];
            $lastStep = $input !== [] ? $input[count($input) - 1] : null;

            return $request->hasHeader('x-goog-api-key', 'fake-gemini-key')
                && $request->hasHeader('Api-Revision', '2026-05-20')
                && ($body['model'] ?? null) === 'gemini-3.5-flash-lite'
                && ($body['store'] ?? null) === false
                && str_contains((string) ($body['system_instruction'] ?? ''), 'Toyota Innova Zenix')
                && count($input) === 3
                && ($lastStep['type'] ?? null) === 'user_input';
        });
    }

    /**
     * Memastikan sistem otomatis fallback ke mesin lokal ketika Gemini API mengembalikan error HTTP.
     */
    public function test_otomatis_fallback_ke_mesin_lokal_ketika_gemini_api_error(): void
    {
        config(['services.gemini.api_key' => 'fake-gemini-key']);

        Http::fake([
            '*' => Http::response(['error' => 'Service Unavailable'], 500),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Fortuner', (string) $response->json('reply'));
        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('fortuner', $recommendedSlugs);
    }

    /**
     * Memastikan validasi input menolak pesan kosong dan format history yang tidak valid.
     */
    public function test_validasi_menolak_input_tidak_valid_pada_ai_chat(): void
    {
        $this->postJson('/ai-chat', [
            'message' => '',
            'history' => [
                ['role' => 'system', 'text' => 'Inject prompt'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['message', 'history.0.role']);
    }

    /**
     * Memastikan rate limiting (15 pesan/menit per IP) memblokir spam pada /ai-chat.
     */
    public function test_rate_limiting_memblokir_spam_pada_ai_chat(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->postJson('/ai-chat', [
                'message' => "Pertanyaan ke-{$i}",
            ])->assertStatus(200);
        }

        $this->postJson('/ai-chat', [
            'message' => 'Pertanyaan ke-16 harus diblokir',
        ])->assertStatus(429);
    }

    /**
     * Memastikan obrolan di luar topik rental mobil dan customer service ditolak dengan pesan standar.
     */
    public function test_obrolan_di_luar_konteks_rental_ditolak_dengan_pesan_standar(): void
    {
        $response = $this->postJson('/ai-chat', [
            'message' => 'bantu saya mengerjakan soal, ini soalnya 1+2+3+4+6+90+9-49+666',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath(
            'reply',
            'Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami.'
        );
        $response->assertJsonPath('status', 'diselesaikan_ai');
        $response->assertJsonPath('recommended_cars', []);
        $response->assertJsonPath('whatsapp_url', null);
        $response->assertJsonPath('suggested_replies', []);

        $mathResponse = $this->postJson('/ai-chat', [
            'message' => 'hitung 150000 + 250000',
        ]);

        $mathResponse->assertStatus(200);
        $mathResponse->assertJsonPath(
            'reply',
            'Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami.'
        );
        $mathResponse->assertJsonPath('suggested_replies', []);
    }

    /**
     * Memastikan Gemini Interactions API tool calling mendeteksi bentrok jadwal sewa pada tabel transaksi.
     */
    public function test_gemini_tool_calling_mendeteksi_bentrok_jadwal_sewa_per_tanggal(): void
    {
        config(['services.gemini.api_key' => 'fake-gemini-key']);

        $pelanggan = User::where('role', 'pelanggan')->firstOrFail();
        $fortuner = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $fortuner->id_mobil,
            'kode_booking' => 'MZS-TEST-CONFLICT',
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-12',
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 1700000.00,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push([
                    'id' => 'int_turn_1',
                    'steps' => [
                        [
                            'type' => 'thought',
                            'signature' => 'sig_test_1',
                            'summary' => 'Mengecek jadwal Fortuner untuk 2026-12-10 sampai 2026-12-12.',
                        ],
                        [
                            'type' => 'function_call',
                            'id' => 'call_avail_1',
                            'name' => 'check_car_availability',
                            'arguments' => [
                                'car_slug' => 'fortuner',
                                'start_date' => '2026-12-10',
                                'end_date' => '2026-12-12',
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'int_turn_2',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Mohon maaf, Toyota Fortuner sudah terpesan pada tanggal 2026-12-10 hingga 2026-12-12. Sebagai alternatif, Toyota Innova Zenix tersedia pada tanggal tersebut.',
                                        'recommended_slugs' => ['zenix'],
                                        'needs_whatsapp' => false,
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia untuk tanggal 2026-12-10 sampai 2026-12-12?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'diselesaikan_ai');
        $response->assertJsonPath(
            'reply',
            'Mohon maaf, Toyota Fortuner sudah terpesan pada tanggal 2026-12-10 hingga 2026-12-12. Sebagai alternatif, Toyota Innova Zenix tersedia pada tanggal tersebut.'
        );

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertSame(['zenix'], $recommendedSlugs);

        Http::assertSentCount(2);

        $recorded = Http::recorded();
        $firstBody = $recorded[0][0]->data();
        $secondBody = $recorded[1][0]->data();

        $this->assertSame('check_car_availability', $firstBody['tools'][0]['name'] ?? null);
        $this->assertStringContainsString(now()->format('Y-m-d'), (string) ($firstBody['system_instruction'] ?? ''));

        $secondInput = $secondBody['input'] ?? [];
        $thoughtStep = collect($secondInput)->firstWhere('type', 'thought');
        $functionCallStep = collect($secondInput)->firstWhere('type', 'function_call');
        $functionResultStep = collect($secondInput)->firstWhere('type', 'function_result');

        $this->assertSame('sig_test_1', $thoughtStep['signature'] ?? null);
        $this->assertSame('call_avail_1', $functionCallStep['id'] ?? null);
        $this->assertSame('call_avail_1', $functionResultStep['call_id'] ?? null);
        $this->assertSame('check_car_availability', $functionResultStep['name'] ?? null);

        $toolResultText = (string) ($functionResultStep['result'][0]['text'] ?? '');
        $this->assertStringNotContainsString('MZS-TEST-CONFLICT', $toolResultText);
        $this->assertStringNotContainsString($pelanggan->name, $toolResultText);

        $toolPayload = json_decode($toolResultText, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-10', $toolPayload['checked_start_date']);
        $this->assertSame('2026-12-12', $toolPayload['checked_end_date']);
        $this->assertSame('fortuner', $toolPayload['results'][0]['slug']);
        $this->assertFalse($toolPayload['results'][0]['available']);
        $this->assertSame('bentrok_jadwal', $toolPayload['results'][0]['reason']);
        $this->assertSame('2026-12-10', $toolPayload['results'][0]['conflicting_bookings'][0]['tanggal_mulai']);
        $this->assertSame('2026-12-12', $toolPayload['results'][0]['conflicting_bookings'][0]['tanggal_selesai']);
        $this->assertContains('zenix', collect($toolPayload['alternative_available_cars'])->pluck('slug')->all());
    }

    /**
     * Memastikan tool calling menormalisasi end_date minimal H+1 untuk query 1 tanggal serta mengabaikan booking yang dibatalkan.
     */
    public function test_gemini_tool_calling_menormalisasi_satu_tanggal_dan_mengabaikan_transaksi_dibatalkan(): void
    {
        config(['services.gemini.api_key' => 'fake-gemini-key']);

        $pelanggan = User::where('role', 'pelanggan')->firstOrFail();
        $fortuner = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $fortuner->id_mobil,
            'kode_booking' => 'MZS-TEST-SINGLE-DAY',
            'tanggal_mulai' => '2026-12-15',
            'tanggal_selesai' => '2026-12-17',
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 1700000.00,
            'status_pesanan' => 'menunggu_pembayaran',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $fortuner->id_mobil,
            'kode_booking' => 'MZS-TEST-CANCELLED',
            'tanggal_mulai' => '2026-12-25',
            'tanggal_selesai' => '2026-12-27',
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 1700000.00,
            'status_pesanan' => 'dibatalkan',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push([
                    'id' => 'int_single_1',
                    'steps' => [
                        [
                            'type' => 'function_call',
                            'id' => 'call_single_1',
                            'name' => 'check_car_availability',
                            'arguments' => [
                                'car_slug' => 'fortuner',
                                'start_date' => '2026-12-15',
                            ],
                        ],
                        [
                            'type' => 'function_call',
                            'id' => 'call_cancelled_2',
                            'name' => 'check_car_availability',
                            'arguments' => [
                                'car_slug' => 'fortuner',
                                'start_date' => '2026-12-25',
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'int_single_2',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Toyota Fortuner tidak tersedia pada 2026-12-15, namun tersedia pada 2026-12-25.',
                                        'recommended_slugs' => ['fortuner'],
                                        'needs_whatsapp' => false,
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Cek Fortuner tanggal 2026-12-15 dan 2026-12-25',
        ]);

        $response->assertStatus(200);
        Http::assertSentCount(2);

        $secondInput = Http::recorded()[1][0]->data()['input'] ?? [];
        $resultSteps = collect($secondInput)->where('type', 'function_result')->values();
        $this->assertCount(2, $resultSteps);

        $singlePayload = json_decode((string) $resultSteps[0]['result'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-15', $singlePayload['checked_start_date']);
        $this->assertSame('2026-12-16', $singlePayload['checked_end_date']);
        $this->assertFalse($singlePayload['results'][0]['available']);
        $this->assertSame('bentrok_jadwal', $singlePayload['results'][0]['reason']);

        $cancelledPayload = json_decode((string) $resultSteps[1]['result'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-25', $cancelledPayload['checked_start_date']);
        $this->assertSame('2026-12-26', $cancelledPayload['checked_end_date']);
        $this->assertTrue($cancelledPayload['results'][0]['available']);
        $this->assertSame('tersedia', $cancelledPayload['results'][0]['reason']);
    }

    /**
     * Memastikan fallback lokal mendeteksi bentrok jadwal sewa dan ketersediaan pada tanggal spesifik.
     */
    public function test_fallback_lokal_mendeteksi_bentrok_jadwal_sewa_pada_tanggal_spesifik(): void
    {
        config(['services.gemini.api_key' => '']);

        $pelanggan = User::where('role', 'pelanggan')->firstOrFail();
        $fortuner = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $fortuner->id_mobil,
            'kode_booking' => 'MZS-FALLBACK-BOOK',
            'tanggal_mulai' => '2026-12-20',
            'tanggal_selesai' => '2026-12-22',
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 1700000.00,
            'status_pesanan' => 'menunggu_pembayaran',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        // 1. Tanggal bentrok -> harus menginformasikan sudah terpesan & menyarankan alternatif
        $conflictResponse = $this->postJson('/ai-chat', [
            'message' => 'Apakah Fortuner tersedia tanggal 2026-12-20?',
        ]);

        $conflictResponse->assertStatus(200);
        $conflictReply = strtolower((string) $conflictResponse->json('reply'));
        $this->assertStringContainsString('sudah terpesan', $conflictReply);
        $this->assertStringContainsString('2026-12-20', $conflictReply);

        $conflictRecommendedSlugs = collect($conflictResponse->json('recommended_cars'))->pluck('slug')->all();
        $this->assertNotContains('fortuner', $conflictRecommendedSlugs);
        $this->assertNotEmpty($conflictRecommendedSlugs);

        // 2. Tanggal kosong -> harus menginformasikan tersedia
        $availableResponse = $this->postJson('/ai-chat', [
            'message' => 'Apakah Fortuner tersedia tanggal 2026-12-28?',
        ]);

        $availableResponse->assertStatus(200);
        $availableReply = strtolower((string) $availableResponse->json('reply'));
        $this->assertStringContainsString('tersedia untuk disewa', $availableReply);
        $this->assertStringContainsString('2026-12-28', $availableReply);

        $availableRecommendedSlugs = collect($availableResponse->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('fortuner', $availableRecommendedSlugs);
    }

    /**
     * Memastikan response Gemini mengembalikan suggested_replies yang disanitasi dan dibatasi maksimal 3 item.
     */
    public function test_gemini_mengembalikan_suggested_replies_dan_dibatasi_maksimal_tiga(): void
    {
        config([
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.fallback_models' => [],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_suggested_1',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Toyota Innova Zenix sangat cocok untuk perjalanan Anda.',
                                    'recommended_slugs' => ['zenix'],
                                    'needs_whatsapp' => false,
                                    'suggested_replies' => [
                                        '   ',
                                        'Buatkan   itinerary Dieng 2 hari',
                                        'Buatkan itinerary Dieng 2 hari',
                                        'Hitung estimasi kalau pakai sopir',
                                        'Cek ketersediaan akhir pekan ini',
                                        'Opsi keempat yang seharusnya dipotong',
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Mobil apa yang nyaman ke Dieng?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('suggested_replies', [
            'Buatkan itinerary Dieng 2 hari',
            'Hitung estimasi kalau pakai sopir',
            'Cek ketersediaan akhir pekan ini',
        ]);
    }

    /**
     * Memastikan Model Fallback otomatis beralih ke model cadangan ketika model utama terkena HTTP 429.
     */
    public function test_model_fallback_beralih_ke_model_cadangan_saat_model_utama_kena_429(): void
    {
        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Rate limit exceeded'], 429)
                ->push([
                    'id' => 'int_backup_ok',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Halo! Dari model cadangan, Toyota Avanza siap menemani perjalanan Anda.',
                                        'recommended_slugs' => ['avanza'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Hitung estimasi kalau pakai sopir', 'Cek ketersediaan besok'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi mobil keluarga yang irit?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('reply', 'Halo! Dari model cadangan, Toyota Avanza siap menemani perjalanan Anda.');
        $response->assertJsonPath('suggested_replies', ['Hitung estimasi kalau pakai sopir', 'Cek ketersediaan besok']);

        Http::assertSentCount(2);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan Model Fallback tidak mencoba ulang ke model cadangan saat terjadi error autentikasi HTTP 401.
     */
    public function test_model_fallback_tidak_mencoba_ulang_saat_error_autentikasi_401(): void
    {
        config([
            'services.gemini.api_key' => 'invalid-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(
                ['error' => 'Unauthorized'],
                401
            ),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Fortuner', (string) $response->json('reply'));
        Http::assertSentCount(1);
    }

    /**
     * Memastikan pra-hitung simulasi anggaran trip disisipkan ke system_instruction tanpa menambah request API.
     */
    public function test_simulasi_anggaran_trip_disisipkan_ke_system_instruction_tanpa_menambah_request(): void
    {
        config([
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.fallback_models' => [],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_dieng_1',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Untuk ke Dieng 2 hari dengan budget Rp1,6 juta, Toyota Innova Zenix (Rp1.300.000) dan Toyota Avanza (Rp700.000 lepas kunci / Rp1.100.000 + sopir) sangat pas.',
                                    'recommended_slugs' => ['zenix', 'avanza'],
                                    'needs_whatsapp' => false,
                                    'suggested_replies' => [
                                        'Buatkan itinerary Dieng 2 hari',
                                        'Hitung estimasi kalau pakai sopir',
                                        'Cek ketersediaan akhir pekan ini',
                                    ],
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Saya mau pergi ke Dieng selama 2 hari, budget saya 1,6 juta, mobil apa yang cocok?',
        ]);

        $response->assertStatus(200);
        Http::assertSentCount(1);

        $recorded = Http::recorded();
        $systemInstruction = (string) ($recorded[0][0]->data()['system_instruction'] ?? '');

        $this->assertStringContainsString('SIMULASI ANGGARAN OTOMATIS', $systemInstruction);
        $this->assertStringContainsString('Durasi: 2 hari', $systemInstruction);
        $this->assertStringContainsString('1.600.000', $systemInstruction);
        $this->assertStringContainsString('Toyota Innova Zenix', $systemInstruction);
        $this->assertStringContainsString('1.300.000', $systemInstruction);
        $this->assertStringContainsString('Toyota Avanza', $systemInstruction);
        $this->assertStringContainsString('700.000', $systemInstruction);
        $this->assertStringContainsString('Toyota Fortuner', $systemInstruction);
        $this->assertStringContainsString('1.700.000', $systemInstruction);
    }

    /**
     * Memastikan fallback lokal menangani rencana wisata, durasi, dan simulasi budget multi-hari dengan akurat.
     */
    public function test_fallback_lokal_menangani_rencana_wisata_durasi_dan_budget_multi_hari(): void
    {
        config(['services.gemini.api_key' => '']);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Saya mau pergi ke Dieng selama 2 hari, budget saya 1,6 juta, kira-kira mobil yang cocok apa ya?',
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');

        $this->assertStringNotContainsString(
            'Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami.',
            $reply
        );
        $this->assertStringContainsString('Zenix', $reply);
        $this->assertStringContainsString('Avanza', $reply);
        $this->assertStringContainsString('1.300.000', $reply);
        $this->assertStringContainsString('700.000', $reply);
        $this->assertStringNotContainsStringIgnoringCase('klaten', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('zenix', $recommendedSlugs);
        $this->assertContains('avanza', $recommendedSlugs);

        $suggestedReplies = $response->json('suggested_replies');
        $this->assertIsArray($suggestedReplies);
        $this->assertNotEmpty($suggestedReplies);
        $this->assertLessThanOrEqual(3, count($suggestedReplies));

        // Follow-up rekomendasi wisata Dieng tidak boleh ditolak sebagai off-topic
        $travelResponse = $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi tempat wisata di Dieng dong',
        ]);

        $travelResponse->assertStatus(200);
        $travelReply = (string) $travelResponse->json('reply');
        $this->assertStringNotContainsString(
            'Maaf, sebagai Maz Bot dari MAZSEH saya hanya dapat membantu Anda seputar informasi rental mobil kami.',
            $travelReply
        );
        $this->assertStringContainsString('Dieng', $travelReply);
        $this->assertStringContainsString('Sikunir', $travelReply);
        $this->assertNotEmpty($travelResponse->json('suggested_replies'));
    }

    /**
     * Memastikan validasi history menerima hingga 12 item dan meneruskan maksimal 10 pesan terakhir ke Gemini.
     */
    public function test_riwayat_percakapan_menerima_hingga_12_pesan_dan_mengirim_10_pesan_terakhir(): void
    {
        config([
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.fallback_models' => [],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_history_12',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Baik, saya masih ingat rencana perjalanan Anda.',
                                    'recommended_slugs' => [],
                                    'needs_whatsapp' => false,
                                    'suggested_replies' => ['Cek ketersediaan besok'],
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $history12 = [];
        for ($i = 1; $i <= 12; $i++) {
            $history12[] = [
                'role' => $i % 2 === 1 ? 'user' : 'model',
                'text' => "Pesan riwayat ke-{$i}",
            ];
        }

        $response = $this->postJson('/ai-chat', [
            'message' => 'Lanjutkan rekomendasi tadi ya',
            'history' => $history12,
        ]);

        $response->assertStatus(200);

        $recorded = Http::recorded();
        $sentInput = $recorded[0][0]->data()['input'] ?? [];
        // 10 history turns + 1 current user message = 11 steps
        $this->assertCount(11, $sentInput);
        $this->assertSame('Pesan riwayat ke-3', $sentInput[0]['content'][0]['text'] ?? null);

        // 13 history turns harus ditolak validasi 422
        $history13 = array_merge($history12, [['role' => 'user', 'text' => 'Pesan ke-13']]);
        $this->postJson('/ai-chat', [
            'message' => 'Tes kelebihan history',
            'history' => $history13,
        ])->assertStatus(422)->assertJsonValidationErrors(['history']);
    }

    /**
     * Memastikan fallback lokal menghitung total 5 orang ("ama temen 4 orang"), mengecualikan Agya untuk Bromo, dan tetap ringkas.
     */
    public function test_fallback_lokal_menghitung_total_penumpang_dan_mengecualikan_agya_untuk_5_orang_ke_bromo(): void
    {
        config(['services.gemini.api_key' => '']);

        $response = $this->postJson('/ai-chat', [
            'message' => 'gweh mau ke bromo nih, 2 hari ama temen temen gweh 4 orang, gweh ada budget 1,4 juta, enaknya pake mobil apa nyak?',
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');

        $this->assertStringContainsString('5 orang', $reply);
        $this->assertStringContainsString('Zenix', $reply);
        $this->assertStringContainsString('Avanza', $reply);
        $this->assertStringNotContainsString('Agya', $reply);
        $this->assertStringNotContainsStringIgnoringCase('berangkat berapa orang', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('zenix', $recommendedSlugs);
        $this->assertContains('avanza', $recommendedSlugs);
        $this->assertNotContains('agya', $recommendedSlugs);
    }

    /**
     * Memastikan fallback lokal membedakan kota asal ("dari Solo") dan menanggapi koreksi rute secara kontekstual.
     */
    public function test_fallback_lokal_membedakan_kota_asal_dari_solo_dan_menanggapi_koreksi_rute(): void
    {
        config(['services.gemini.api_key' => '']);

        $response = $this->postJson('/ai-chat', [
            'message' => 'nah, saya dari Solo, landai gundulmu',
            'history' => [
                ['role' => 'user', 'text' => 'saya mau ke pantai parangtritis 1 hari'],
                ['role' => 'model', 'text' => 'Rute ke Parangtritis relatif landai, cocok pakai Agya.'],
            ],
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');

        $this->assertStringNotContainsString('Tawangmangu', $reply);
        $this->assertStringNotContainsString('Grojogan Sewu', $reply);
        $this->assertStringContainsStringIgnoringCase('tanjakan', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('avanza', $recommendedSlugs);
        $this->assertNotEmpty($response->json('suggested_replies'));
    }

    /**
     * Memastikan request Gemini menyertakan generation_config.thinking_level dan panduan panjang ringkas serta pengetahuan rute lokal.
     */
    public function test_gemini_mengirim_thinking_level_dan_pengetahuan_rute_lokal(): void
    {
        config([
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.fallback_models' => [],
            'services.gemini.thinking_level' => 'low',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_thinking_low',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Untuk ke Parangtritis dari Solo lewat jalur perbukitan Imogiri, Toyota Avanza paling pas.',
                                    'recommended_slugs' => ['avanza'],
                                    'needs_whatsapp' => false,
                                    'suggested_replies' => ['Hitung estimasi pakai sopir'],
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Mau ke Parangtritis dari Solo 1 hari',
        ]);

        $response->assertStatus(200);

        $recorded = Http::recorded();
        $body = $recorded[0][0]->data();

        $this->assertSame('low', $body['generation_config']['thinking_level'] ?? null);
        $this->assertStringContainsString('45–85 kata', (string) ($body['system_instruction'] ?? ''));
        $this->assertStringContainsString('Imogiri', (string) ($body['system_instruction'] ?? ''));
    }

    /**
     * Memastikan Smart Model Cooldown melewati model utama yang baru terkena 503 pada request berikutnya.
     */
    public function test_model_cooldown_melewati_model_utama_yang_baru_kena_503_pada_request_berikutnya(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Service Unavailable'], 503)
                ->push([
                    'id' => 'int_cd_1',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Halo dari model cadangan pada chat pertama.',
                                        'recommended_slugs' => ['avanza'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Cek syarat sewa'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'int_cd_2',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Halo langsung dari model cadangan pada chat kedua.',
                                        'recommended_slugs' => ['zenix'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Cek ketersediaan besok'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $firstResponse = $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi mobil untuk keluarga',
        ]);
        $firstResponse->assertStatus(200);
        $firstResponse->assertJsonPath('reply', 'Halo dari model cadangan pada chat pertama.');

        $secondResponse = $this->postJson('/ai-chat', [
            'message' => 'Kalau yang lebih nyaman lagi?',
        ]);
        $secondResponse->assertStatus(200);
        $secondResponse->assertJsonPath('reply', 'Halo langsung dari model cadangan pada chat kedua.');

        Http::assertSentCount(3);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[2][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan Smart Model Cooldown tidak mengunci model ketika terjadi error autentikasi fatal HTTP 401.
     */
    public function test_model_cooldown_tidak_mengunci_model_saat_error_fatal_401(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Unauthorized'], 401)
                ->push([
                    'id' => 'int_after_401',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Model utama tetap dipanggil setelah 401.',
                                        'recommended_slugs' => [],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => [],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $firstResponse = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);
        $firstResponse->assertStatus(200);
        Http::assertSentCount(1);

        $secondResponse = $this->postJson('/ai-chat', [
            'message' => 'Halo Maz Bot',
        ]);
        $secondResponse->assertStatus(200);
        $secondResponse->assertJsonPath('reply', 'Model utama tetap dipanggil setelah 401.');
        Http::assertSentCount(2);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-primary', $recorded[1][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan Smart Model Cooldown nonaktif ketika cooldown_seconds bernilai 0.
     */
    public function test_model_cooldown_dapat_dinonaktifkan_saat_konfigurasi_nol(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 0,
        ]);

        $okPayload = static fn (string $reply): array => [
            'id' => 'int_cd_zero',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode([
                                'reply' => $reply,
                                'recommended_slugs' => [],
                                'needs_whatsapp' => false,
                                'suggested_replies' => [],
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Service Unavailable'], 503)
                ->push($okPayload('Sukses backup 1'), 200)
                ->push(['error' => 'Service Unavailable'], 503)
                ->push($okPayload('Sukses backup 2'), 200),
        ]);

        $this->postJson('/ai-chat', ['message' => 'Halo'])->assertStatus(200);
        $this->postJson('/ai-chat', ['message' => 'Halo lagi'])->assertStatus(200);

        Http::assertSentCount(4);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
        $this->assertSame('gemini-primary', $recorded[2][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[3][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan tool check_car_availability hanya dikirim saat pesan menyinggung tanggal atau ketersediaan.
     */
    public function test_tool_check_car_availability_hanya_dikirim_saat_pesan_menyinggung_tanggal_atau_ketersediaan(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.fallback_models' => [],
        ]);

        $okPayload = static fn (string $reply): array => [
            'id' => 'int_tool_gate',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode([
                                'reply' => $reply,
                                'recommended_slugs' => ['avanza'],
                                'needs_whatsapp' => false,
                                'suggested_replies' => [],
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push($okPayload('Spot wajib Bromo antara lain Penanjakan dan Kawah Bromo.'), 200)
                ->push($okPayload('Toyota Avanza tersedia untuk disewa besok.'), 200),
        ]);

        $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi tempat wisata di Bromo dong',
        ])->assertStatus(200);

        $this->postJson('/ai-chat', [
            'message' => 'Apakah Avanza tersedia besok?',
        ])->assertStatus(200);

        Http::assertSentCount(2);

        $recorded = Http::recorded();
        $firstBody = $recorded[0][0]->data();
        $secondBody = $recorded[1][0]->data();

        $this->assertArrayNotHasKey('tools', $firstBody);
        $this->assertStringNotContainsString('ATURAN PENGGUNAAN TOOL', (string) ($firstBody['system_instruction'] ?? ''));

        $this->assertArrayHasKey('tools', $secondBody);
        $this->assertSame('check_car_availability', $secondBody['tools'][0]['name'] ?? null);
        $this->assertStringContainsString('ATURAN PENGGUNAAN TOOL', (string) ($secondBody['system_instruction'] ?? ''));
    }

    /**
     * Memastikan fallback lokal menangani typo durasi ("2 haru") dan "lokasi saya di solo" tanpa membocorkan Klaten.
     */
    public function test_fallback_lokal_menangani_typo_durasi_dan_lokasi_asal_tanpa_menyebut_klaten(): void
    {
        config(['services.gemini.api_key' => '']);

        $response = $this->postJson('/ai-chat', [
            'message' => 'saya mau trip ke bromo, lokasi saya di solo, saya ke bromo dengan teman saya 3 orang, budget saya ada di 1,2 juta saya kesana 2 haru kira kira ada rekomendasi mobil nggak?',
        ]);

        $response->assertStatus(200);
        $reply = (string) $response->json('reply');

        $this->assertStringContainsString('Bromo', $reply);
        $this->assertStringContainsString('2 hari', $reply);
        $this->assertStringContainsString('4 orang', $reply);
        $this->assertStringContainsString('Avanza', $reply);
        $this->assertStringContainsString('700.000', $reply);
        $this->assertStringNotContainsStringIgnoringCase('klaten', $reply);
        $this->assertStringNotContainsString('Tawangmangu', $reply);

        $recommendedSlugs = collect($response->json('recommended_cars'))->pluck('slug')->all();
        $this->assertContains('avanza', $recommendedSlugs);
        $this->assertNotContains('agya', $recommendedSlugs);
    }

    /**
     * Memastikan model yang terkena HTTP 429 dilewati pada request berikutnya selama masa cooldown.
     */
    public function test_model_yang_terkena_429_dilewati_pada_request_berikutnya_selama_cooldown(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Rate limit exceeded'], 429, ['Retry-After' => '45'])
                ->push([
                    'id' => 'int_429_backup_1',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Toyota Innova Zenix siap untuk perjalanan keluarga Anda.',
                                        'recommended_slugs' => ['zenix'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Hitung opsi sopir'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'int_429_backup_2',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Langsung dari model cadangan tanpa memukul model utama yang cooldown.',
                                        'recommended_slugs' => ['avanza'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Cek ketersediaan besok'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $firstResponse = $this->postJson('/ai-chat', [
            'message' => 'Mobil apa yang nyaman untuk keluarga?',
        ]);
        $firstResponse->assertStatus(200);
        $firstResponse->assertJsonPath('reply', 'Toyota Innova Zenix siap untuk perjalanan keluarga Anda.');

        $secondResponse = $this->postJson('/ai-chat', [
            'message' => 'Ada pilihan yang lebih hemat?',
        ]);
        $secondResponse->assertStatus(200);
        $secondResponse->assertJsonPath('reply', 'Langsung dari model cadangan tanpa memukul model utama yang cooldown.');

        Http::assertSentCount(3);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[2][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan model fallback beralih saat 503 dan jatuh ke mesin lokal bila seluruh model gagal.
     */
    public function test_model_fallback_beralih_ke_model_cadangan_saat_503_dan_jatuh_ke_lokal_jika_semua_gagal(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Overloaded primary'], 503)
                ->push(['error' => 'Overloaded backup'], 503),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Fortuner', (string) $response->json('reply'));
        Http::assertSentCount(2);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan error autentikasi 401 langsung menghentikan loop tanpa mencoba beberapa model cadangan.
     */
    public function test_model_fallback_tidak_mencoba_model_cadangan_saat_error_autentikasi_401(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'invalid-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup-1', 'gemini-backup-2'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response(
                ['error' => 'Unauthorized'],
                401
            ),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Fortuner', (string) $response->json('reply'));
        Http::assertSentCount(1);
    }

    /**
     * Memastikan model cadangan memulai input steps bersih ketika model utama gagal di tengah tool calling.
     */
    public function test_model_fallback_memulai_input_steps_bersih_saat_gagal_di_tengah_tool_calling(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push([
                    'id' => 'int_primary_tool_1',
                    'steps' => [
                        [
                            'type' => 'thought',
                            'signature' => 'sig_primary_only',
                            'summary' => 'Memeriksa ketersediaan Toyota Fortuner.',
                        ],
                        [
                            'type' => 'function_call',
                            'id' => 'call_primary_1',
                            'name' => 'check_car_availability',
                            'arguments' => [
                                'car_slug' => 'fortuner',
                                'start_date' => '2026-12-20',
                            ],
                        ],
                    ],
                ], 200)
                ->push(['error' => 'Rate limit exceeded on iteration 2'], 429)
                ->push([
                    'id' => 'int_backup_clean_1',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Toyota Fortuner tersedia pada tanggal 2026-12-20.',
                                        'recommended_slugs' => ['fortuner'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => ['Hitung estimasi dengan sopir'],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia tanggal 2026-12-20?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('reply', 'Toyota Fortuner tersedia pada tanggal 2026-12-20.');
        Http::assertSentCount(3);

        $recorded = Http::recorded();
        $call1Body = $recorded[0][0]->data();
        $call2Body = $recorded[1][0]->data();
        $call3Body = $recorded[2][0]->data();

        $this->assertSame('gemini-primary', $call1Body['model'] ?? null);
        $this->assertSame('gemini-primary', $call2Body['model'] ?? null);
        $this->assertSame('gemini-backup', $call3Body['model'] ?? null);

        $call2StepTypes = collect($call2Body['input'] ?? [])->pluck('type')->all();
        $this->assertContains('thought', $call2StepTypes);
        $this->assertContains('function_call', $call2StepTypes);
        $this->assertContains('function_result', $call2StepTypes);

        $call3Input = $call3Body['input'] ?? [];
        $this->assertCount(1, $call3Input);
        $this->assertSame('user_input', $call3Input[0]['type'] ?? null);

        $call3StepTypes = collect($call3Input)->pluck('type')->all();
        $this->assertNotContains('thought', $call3StepTypes);
        $this->assertNotContains('function_call', $call3StepTypes);
        $this->assertNotContains('function_result', $call3StepTypes);
    }

    /**
     * Memastikan ketika semua model sedang cooldown sistem langsung memakai fallback lokal tanpa request HTTP.
     */
    public function test_semua_model_sedang_cooldown_langsung_menggunakan_fallback_lokal_tanpa_request_http(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        $router = app(GeminiModelRouter::class);
        $router->markUnavailable('gemini-primary');
        $router->markUnavailable('gemini-backup');

        Http::fake();

        $response = $this->postJson('/ai-chat', [
            'message' => 'Apakah Toyota Fortuner tersedia?',
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Fortuner', (string) $response->json('reply'));
        Http::assertNothingSent();
    }

    /**
     * Memastikan error sementara HTTP 500 beralih ke model cadangan tanpa menempatkan model utama ke dalam cooldown.
     */
    public function test_status_500_beralih_ke_model_cadangan_tanpa_memicu_cooldown(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        $okPayload = static fn (string $reply): array => [
            'id' => 'int_500_ok',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode([
                                'reply' => $reply,
                                'recommended_slugs' => ['avanza'],
                                'needs_whatsapp' => false,
                                'suggested_replies' => [],
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
                ->push(['error' => 'Internal Server Error'], 500)
                ->push($okPayload('Dijawab oleh backup setelah primary 500.'), 200)
                ->push($okPayload('Primary kembali dipanggil langsung karena 500 tidak memicu cooldown.'), 200),
        ]);

        $this->postJson('/ai-chat', ['message' => 'Halo Maz Bot'])
            ->assertStatus(200)
            ->assertJsonPath('reply', 'Dijawab oleh backup setelah primary 500.');

        $this->assertFalse(app(GeminiModelRouter::class)->isInCooldown('gemini-primary'));

        $this->postJson('/ai-chat', ['message' => 'Coba lagi ya'])
            ->assertStatus(200)
            ->assertJsonPath('reply', 'Primary kembali dipanggil langsung karena 500 tidak memicu cooldown.');

        Http::assertSentCount(3);

        $recorded = Http::recorded();
        $this->assertSame('gemini-primary', $recorded[0][0]->data()['model'] ?? null);
        $this->assertSame('gemini-backup', $recorded[1][0]->data()['model'] ?? null);
        $this->assertSame('gemini-primary', $recorded[2][0]->data()['model'] ?? null);
    }

    /**
     * Memastikan timeout/gangguan koneksi (ConnectionException) menempatkan model ke cooldown singkat dan beralih ke model cadangan.
     */
    public function test_timeout_koneksi_memicu_cooldown_singkat_dan_beralih_ke_model_cadangan(): void
    {
        Cache::flush();

        config([
            'services.gemini.api_key' => 'fake-key',
            'services.gemini.model' => 'gemini-primary',
            'services.gemini.fallback_models' => ['gemini-backup'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        $attemptedModels = [];

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => function (HttpClientRequest $request) use (&$attemptedModels) {
                $attemptedModels[] = $request->data()['model'] ?? null;

                if (count($attemptedModels) === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out after 8001 milliseconds');
                }

                return Http::response([
                    'id' => 'int_timeout_backup_'.count($attemptedModels),
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'reply' => 'Dijawab cepat oleh model cadangan setelah primary timeout.',
                                        'recommended_slugs' => ['avanza'],
                                        'needs_whatsapp' => false,
                                        'suggested_replies' => [],
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ], 200);
            },
        ]);

        $this->postJson('/ai-chat', ['message' => 'Halo Maz Bot'])
            ->assertStatus(200)
            ->assertJsonPath('reply', 'Dijawab cepat oleh model cadangan setelah primary timeout.');

        $this->assertTrue(app(GeminiModelRouter::class)->isInCooldown('gemini-primary'));
        $this->assertFalse(app(GeminiModelRouter::class)->isInCooldown('gemini-backup'));

        $this->postJson('/ai-chat', ['message' => 'Pertanyaan kedua'])
            ->assertStatus(200)
            ->assertJsonPath('reply', 'Dijawab cepat oleh model cadangan setelah primary timeout.');

        $this->assertSame(['gemini-primary', 'gemini-backup', 'gemini-backup'], $attemptedModels);
    }

    /**
     * Memastikan alokasi timeout dinamis tidak membiarkan satu model menghabiskan seluruh budget 20 detik saat model cadangan masih tersedia.
     */
    public function test_alokasi_timeout_dinamis_membagi_budget_antar_model_cadangan(): void
    {
        $service = new class(app(GeminiModelRouter::class)) extends AiChatbotService
        {
            public function exposedResolveAttemptTimeout(float $remainingSeconds, int $remainingModels): int
            {
                return $this->resolveAttemptTimeout($remainingSeconds, $remainingModels);
            }
        };

        // Meskipun GEMINI_TIMEOUT di env masih 20 detik, model pertama dibatasi 10 detik agar cadangan tetap kebagian waktu
        config(['services.gemini.timeout' => 20]);
        $this->assertSame(10, $service->exposedResolveAttemptTimeout(20.0, 3));
        $this->assertSame(6, $service->exposedResolveAttemptTimeout(10.0, 2));
        $this->assertSame(4, $service->exposedResolveAttemptTimeout(4.5, 1));

        // Dengan GEMINI_TIMEOUT=8 detik, tiap model mendapat maksimal 8 detik dan sisa waktu terbagi merata
        config(['services.gemini.timeout' => 8]);
        $this->assertSame(8, $service->exposedResolveAttemptTimeout(20.0, 3));
        $this->assertSame(8, $service->exposedResolveAttemptTimeout(17.0, 2));
        $this->assertSame(8, $service->exposedResolveAttemptTimeout(9.0, 1));
        $this->assertSame(5, $service->exposedResolveAttemptTimeout(5.4, 1));
    }

    /**
     * Memastikan quick prompt rekomendasi wisata & kuliner dan follow-up kuliner berbasis riwayat ditangani fallback lokal.
     */
    public function test_fallback_lokal_menangani_quick_prompt_wisata_dan_kuliner_serta_riwayat_tujuan(): void
    {
        config(['services.gemini.api_key' => '']);

        $initial = $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi wisata dan kuliner di tujuan saya',
        ]);

        $initial->assertStatus(200);
        $this->assertStringNotContainsString(
            'hanya dapat membantu Anda seputar informasi rental mobil kami',
            (string) $initial->json('reply')
        );
        $this->assertContains('Wisata & kuliner Jogja', $initial->json('suggested_replies'));

        $jogja = $this->postJson('/ai-chat', [
            'message' => 'Wisata & kuliner Jogja',
        ]);

        $jogja->assertStatus(200);
        $this->assertStringContainsString('Gudeg', (string) $jogja->json('reply'));

        $followUpCulinary = $this->postJson('/ai-chat', [
            'message' => 'kuliner khas di sana apa ya?',
            'history' => [
                ['role' => 'user', 'text' => 'Saya mau pergi ke Dieng 2 hari'],
                ['role' => 'model', 'text' => 'Untuk ke Dieng 2 hari, Toyota Innova Zenix atau Avanza sangat pas.'],
            ],
        ]);

        $followUpCulinary->assertStatus(200);
        $this->assertStringContainsString('Dieng', (string) $followUpCulinary->json('reply'));
        $this->assertStringContainsString('Mie Ongklok', (string) $followUpCulinary->json('reply'));
    }

    /**
     * Memastikan system instruction Gemini mengizinkan kuliner dan mendorong chip wisata & kuliner saat tujuan disebut.
     */
    public function test_gemini_system_instruction_mengizinkan_kuliner_dan_chip_wisata_tujuan(): void
    {
        config([
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.fallback_models' => [],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'int_kuliner_1',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'reply' => 'Untuk ke Dieng, Avanza atau Zenix sangat cocok. Mau sekalian cek wisata dan kulinernya?',
                                    'recommended_slugs' => ['avanza'],
                                    'needs_whatsapp' => false,
                                    'suggested_replies' => ['Wisata & kuliner Dieng', 'Cek ketersediaan besok'],
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/ai-chat', [
            'message' => 'Rekomendasi wisata dan kuliner di tujuan saya',
        ])->assertStatus(200);

        $recorded = Http::recorded();
        $systemInstruction = (string) ($recorded[0][0]->data()['system_instruction'] ?? '');
        $this->assertStringContainsString('kuliner khas', $systemInstruction);
        $this->assertStringContainsString('Wisata & kuliner', $systemInstruction);
    }
}
