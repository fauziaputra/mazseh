<?php

namespace Tests\Unit;

use App\Services\GeminiModelRouter;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GeminiModelRouterTest extends TestCase
{
    protected GeminiModelRouter $router;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.fallback_models' => [],
            'services.gemini.cooldown_seconds' => 60,
            'services.gemini.max_model_attempts' => 3,
        ]);

        $this->router = new GeminiModelRouter;
    }

    /**
     * Memastikan urutan model utama dan cadangan tersusun tanpa duplikat, mengabaikan string kosong, dan dibatasi max_model_attempts.
     */
    public function test_menyusun_urutan_model_utama_dan_cadangan_tanpa_duplikat(): void
    {
        config([
            'services.gemini.model' => 'gemini-a',
            'services.gemini.fallback_models' => ['gemini-b', 'gemini-a', ' ', 'gemini-c', 'gemini-d'],
            'services.gemini.max_model_attempts' => 3,
        ]);

        $this->assertSame(
            ['gemini-a', 'gemini-b', 'gemini-c'],
            $this->router->getConfiguredModels()
        );
    }

    /**
     * Memastikan konfigurasi fallback_models berupa string dipisahkan koma dapat diurai dengan benar.
     */
    public function test_mendukung_konfigurasi_fallback_models_berupa_string_koma(): void
    {
        config([
            'services.gemini.fallback_models' => 'gemini-b, gemini-c',
        ]);

        $this->assertSame(
            ['gemini-3.5-flash-lite', 'gemini-b', 'gemini-c'],
            $this->router->getConfiguredModels()
        );
    }

    /**
     * Memastikan model utama yang kosong otomatis menggunakan default gemini-3.5-flash-lite.
     */
    public function test_model_utama_kosong_kembali_ke_default_gemini_3_5_flash_lite(): void
    {
        config([
            'services.gemini.model' => '   ',
            'services.gemini.fallback_models' => ['gemini-b'],
        ]);

        $this->assertSame(
            ['gemini-3.5-flash-lite', 'gemini-b'],
            $this->router->getConfiguredModels()
        );
    }

    /**
     * Memastikan model yang ditandai tidak tersedia dilewati selama cooldown dan pulih kembali setelah clearCooldown.
     */
    public function test_cooldown_melewatkan_model_yang_sedang_tidak_tersedia_dan_pulih_setelah_clear(): void
    {
        config([
            'services.gemini.model' => 'gemini-a',
            'services.gemini.fallback_models' => ['gemini-b'],
            'services.gemini.cooldown_seconds' => 60,
        ]);

        $this->router->markUnavailable('gemini-a');

        $this->assertTrue($this->router->isInCooldown('gemini-a'));
        $this->assertFalse($this->router->isInCooldown('gemini-b'));
        $this->assertSame(['gemini-b'], $this->router->getAvailableModels());

        $this->router->clearCooldown('gemini-a');

        $this->assertFalse($this->router->isInCooldown('gemini-a'));
        $this->assertSame(['gemini-a', 'gemini-b'], $this->router->getAvailableModels());
    }

    /**
     * Memastikan cooldown nonaktif sepenuhnya ketika cooldown_seconds bernilai 0.
     */
    public function test_cooldown_nonaktif_ketika_cooldown_seconds_bernilai_nol(): void
    {
        config([
            'services.gemini.cooldown_seconds' => 0,
        ]);

        $this->router->markUnavailable('gemini-a');

        $this->assertFalse($this->router->isInCooldown('gemini-a'));
    }

    /**
     * Memastikan nilai Retry-After di-clamp pada rentang minimum 15 detik hingga maksimum 300 detik.
     */
    public function test_retry_after_di_clamp_pada_rentang_15_hingga_300_detik(): void
    {
        $this->freezeTime();

        $this->router->markUnavailable('gemini-short', 5);
        $this->router->markUnavailable('gemini-long', 900);

        $this->travel(14)->seconds();
        $this->assertTrue($this->router->isInCooldown('gemini-short'));

        $this->travel(2)->seconds();
        $this->assertFalse($this->router->isInCooldown('gemini-short'));
        $this->assertTrue($this->router->isInCooldown('gemini-long'));

        $this->travel(283)->seconds();
        $this->assertTrue($this->router->isInCooldown('gemini-long'));

        $this->travel(2)->seconds();
        $this->assertFalse($this->router->isInCooldown('gemini-long'));
    }

    /**
     * Memastikan parser header Retry-After hanya menerima angka detik yang valid.
     */
    public function test_parsing_header_retry_after_hanya_menerima_angka_valid(): void
    {
        $this->assertSame(45, $this->router->parseRetryAfterHeader('45'));
        $this->assertSame(120, $this->router->parseRetryAfterHeader(' 120 '));
        $this->assertNull($this->router->parseRetryAfterHeader(''));
        $this->assertNull($this->router->parseRetryAfterHeader('Wed, 21 Oct 2026 07:28:00 GMT'));
        $this->assertNull($this->router->parseRetryAfterHeader(null));
    }

    /**
     * Memastikan klasifikasi status HTTP retryable, cooldown, dan fatal sesuai spesifikasi.
     */
    public function test_klasifikasi_status_http_retryable_cooldown_dan_fatal(): void
    {
        foreach ([404, 408, 429, 500, 502, 503, 504] as $retryableStatus) {
            $this->assertTrue(
                $this->router->isRetryableStatus($retryableStatus),
                "Status {$retryableStatus} harus retryable."
            );
        }

        foreach ([400, 401, 403] as $fatalStatus) {
            $this->assertFalse(
                $this->router->isRetryableStatus($fatalStatus),
                "Status {$fatalStatus} harus fatal (tidak retryable)."
            );
        }

        foreach ([404, 429, 503] as $cooldownStatus) {
            $this->assertTrue(
                $this->router->shouldCooldownStatus($cooldownStatus),
                "Status {$cooldownStatus} harus memicu cooldown."
            );
        }

        foreach ([400, 401, 403, 408, 500, 502, 504] as $nonCooldownStatus) {
            $this->assertFalse(
                $this->router->shouldCooldownStatus($nonCooldownStatus),
                "Status {$nonCooldownStatus} tidak boleh memicu cooldown."
            );
        }
    }
}
