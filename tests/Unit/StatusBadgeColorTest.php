<?php

namespace Tests\Unit;

use App\Models\LogActivity;
use App\Models\Transaksi;
use PHPUnit\Framework\TestCase;

class StatusBadgeColorTest extends TestCase
{
    /**
     * Setiap status pesanan harus punya warna badge sendiri agar tidak tertukar saat dibaca sekilas.
     */
    public function test_each_order_status_has_its_own_badge_color(): void
    {
        $colors = array_map(
            fn (string $status): string => (new Transaksi(['status_pesanan' => $status]))->status_badge_class,
            ['menunggu_pembayaran', 'dikonfirmasi', 'sedang_disewa', 'selesai', 'dibatalkan'],
        );

        $this->assertSame($colors, array_values(array_unique($colors)));
    }

    /**
     * Setiap jenis aksi audit harus punya warna badge sendiri.
     */
    public function test_each_audit_action_has_its_own_badge_color(): void
    {
        $colors = array_map(
            fn (string $action): string => (new LogActivity(['jenis_aksi' => $action]))->action_badge_class,
            ['INSERT', 'UPDATE', 'DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT'],
        );

        $this->assertSame($colors, array_values(array_unique($colors)));
    }
}
