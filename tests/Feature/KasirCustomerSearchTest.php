<?php

namespace Tests\Feature;

use App\Http\Controllers\Kasir\TransaksiController;
use App\Models\DocumentPelanggan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class KasirCustomerSearchTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Hanya staf (kasir dan admin) yang boleh mengakses endpoint pencarian pelanggan walk-in.
     */
    public function test_only_staff_can_access_customer_search_endpoint(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get(route('kasir.pelanggan.search', ['q' => 'bu']))
            ->assertRedirect(route('login'));

        $this->actingAs($customer)
            ->getJson(route('kasir.pelanggan.search', ['q' => 'bu']))
            ->assertForbidden();

        foreach ([$kasir, $admin] as $staff) {
            $this->actingAs($staff)
                ->getJson(route('kasir.pelanggan.search', ['q' => 'zz']))
                ->assertOk()
                ->assertJsonStructure(['data', 'min_length']);
        }
    }

    /**
     * Query kosong atau kurang dari panjang minimal mengembalikan array kosong tanpa membocorkan data.
     */
    public function test_search_returns_empty_for_short_or_blank_queries(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $token = Str::lower(Str::random(6));

        User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'A'.$token.' Pelanggan',
        ]);

        foreach (['', ' ', 'a'] as $query) {
            $this->actingAs($kasir)
                ->getJson(route('kasir.pelanggan.search', ['q' => $query]))
                ->assertOk()
                ->assertExactJson([
                    'data' => [],
                    'min_length' => TransaksiController::MIN_CUSTOMER_SEARCH_LENGTH,
                ]);
        }

        $this->actingAs($kasir)
            ->getJson(route('kasir.pelanggan.search', ['q' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);
    }

    /**
     * Pencarian menemukan pelanggan aktif berdasarkan nama, email, telepon, atau SIM beserta status dokumen.
     */
    public function test_search_matches_name_email_phone_and_sim_for_active_customers(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $tag = Str::lower(Str::random(6));
        $digits = (string) random_int(100000, 999999);

        $target = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Nadia '.$tag,
            'email' => "nadia.{$tag}@mazseh.test",
            'phone' => '081399'.$digits,
            'sim_number' => 'SIM-A-'.strtoupper($tag),
        ]);

        DocumentPelanggan::create([
            'user_id' => $target->id,
            'status_verifikasi' => 'disetujui',
        ]);

        foreach ([$tag, "nadia.{$tag}@", '081399'.$digits, 'SIM-A-'.strtoupper($tag)] as $keyword) {
            $this->actingAs($kasir)
                ->getJson(route('kasir.pelanggan.search', ['q' => $keyword]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $target->id)
                ->assertJsonPath('data.0.name', $target->name)
                ->assertJsonPath('data.0.email', $target->email)
                ->assertJsonPath('data.0.phone', $target->phone)
                ->assertJsonPath('data.0.sim_number', $target->sim_number)
                ->assertJsonPath('data.0.doc_status', 'disetujui')
                ->assertJsonPath('data.0.doc_label', 'Disetujui')
                ->assertJsonPath('data.0.doc_badge_class', 'green');
        }
    }

    /**
     * Pencarian tidak mengembalikan akun staf maupun pelanggan nonaktif.
     */
    public function test_search_excludes_staff_and_deactivated_customers(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $tag = 'excl'.Str::lower(Str::random(6));

        $activeCustomer = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Aktif '.$tag,
        ]);

        User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Nonaktif '.$tag,
            'deactivated_at' => now(),
            'deactivation_reason' => 'admin',
        ]);

        User::factory()->create([
            'role' => 'kasir',
            'name' => 'Staf Kasir '.$tag,
        ]);

        User::factory()->create([
            'role' => 'admin',
            'name' => 'Staf Admin '.$tag,
        ]);

        $this->actingAs($kasir)
            ->getJson(route('kasir.pelanggan.search', ['q' => $tag]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeCustomer->id);
    }

    /**
     * Karakter wildcard LIKE (% dan _) di-escape agar tidak membocorkan seluruh data pelanggan.
     */
    public function test_search_escapes_like_wildcards(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $tag = Str::lower(Str::random(6));

        $underscoreCustomer = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Biasa '.$tag,
            'email' => "uji_{$tag}@mazseh.test",
        ]);

        User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Lain '.$tag,
            'email' => "ujix{$tag}@mazseh.test",
        ]);

        $this->actingAs($kasir)
            ->getJson(route('kasir.pelanggan.search', ['q' => '%%']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($kasir)
            ->getJson(route('kasir.pelanggan.search', ['q' => "uji_{$tag}"]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $underscoreCustomer->id);
    }

    /**
     * Jumlah hasil pencarian dibatasi agar respons tetap ringan saat pelanggan sangat banyak.
     */
    public function test_search_limits_maximum_results(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $tag = 'bulk'.Str::lower(Str::random(5));

        User::factory()->count(TransaksiController::MAX_CUSTOMER_SEARCH_RESULTS + 5)->create([
            'role' => 'pelanggan',
            'name' => 'Pelanggan '.$tag,
        ]);

        $this->actingAs($kasir)
            ->getJson(route('kasir.pelanggan.search', ['q' => $tag]))
            ->assertOk()
            ->assertJsonCount(TransaksiController::MAX_CUSTOMER_SEARCH_RESULTS, 'data');
    }

    /**
     * Halaman create walk-in tidak lagi memuat seluruh pelanggan ke DOM dan memulihkan pilihan lama yang valid.
     */
    public function test_walkin_create_does_not_dump_all_customers_and_restores_old_selection(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $tag = Str::lower(Str::random(6));

        $unselected = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'HiddenUser '.$tag,
            'email' => "hidden.{$tag}@mazseh.test",
            'sim_number' => 'SIM-HIDE-'.$tag,
        ]);

        $selected = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'SelectedUser '.$tag,
            'email' => "selected.{$tag}@mazseh.test",
        ]);

        $this->actingAs($kasir)
            ->get(route('kasir.transaksi.create'))
            ->assertOk()
            ->assertDontSee($unselected->email)
            ->assertDontSee($unselected->sim_number)
            ->assertSee('id="customer_search"', false);

        $this->actingAs($kasir)
            ->withSession(['_old_input' => ['user_id' => (string) $selected->id]])
            ->get(route('kasir.transaksi.create'))
            ->assertOk()
            ->assertSee($selected->name)
            ->assertSee($selected->email)
            ->assertDontSee($unselected->email);

        $this->actingAs($kasir)
            ->withSession(['_old_input' => ['user_id' => (string) $kasir->id]])
            ->get(route('kasir.transaksi.create'))
            ->assertOk()
            ->assertViewHas('selectedCustomer', null);
    }
}
