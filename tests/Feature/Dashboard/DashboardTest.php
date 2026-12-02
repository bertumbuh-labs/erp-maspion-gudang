<?php

use App\Enums\Role;
use App\Livewire\Dashboard;
use App\Livewire\Dashboard\ActionItems;
use App\Livewire\Dashboard\Arrivals;
use App\Livewire\Dashboard\ContractBalances;
use App\Livewire\Dashboard\MonthlyUsage;
use App\Livewire\Dashboard\StockEndurance;
use App\Models\User;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('menampilkan dashboard untuk semua level', function (Role $role) {
    actingAs(userWithRole($role));

    get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Daya tahan stok')
        ->assertSee('Perlu tindakan')
        ->assertSee('Kedatangan 30 hari')
        ->assertSee('Pemakaian bulan ini')
        ->assertSee('Sisa order per kontrak');
})->with([Role::User, Role::SuperUser, Role::Administrator]);

it('menolak user tanpa role untuk dashboard', function () {
    actingAs(User::factory()->create());

    get('/dashboard')->assertForbidden();
});

it('memuat tiap bagian dashboard belakangan dengan kerangka sederhana (lazy)', function () {
    actingAs(userWithRole(Role::User));

    get('/dashboard')
        ->assertOk()
        ->assertSee('Memuat Daya tahan stok…')
        ->assertSee('Memuat Sisa order per kontrak…')
        ->assertDontSee('spinner');
});

it('menampilkan halaman kosong dengan arahan bila data contoh mati', function () {
    config(['erp.dashboard_sample_data' => false]);
    actingAs(userWithRole(Role::User));

    Livewire::test(StockEndurance::class)->assertSee('Belum ada data stok.');
    Livewire::test(ActionItems::class)->assertSee('Tidak ada ukuran yang perlu ditindaklanjuti hari ini.');
    Livewire::test(Arrivals::class)->assertSee('Belum ada kiriman yang dijadwalkan tiba dalam 30 hari.');
    Livewire::test(MonthlyUsage::class)->assertSee('Belum ada pemakaian bulan ini. Catat pemakaian pertama.');
    Livewire::test(ContractBalances::class)->assertSee('Belum ada order yang berjalan. Catat order pertama.');
});

it('tidak menampilkan data palsu ketika DASHBOARD_SAMPLE_DATA mati', function () {
    config(['erp.dashboard_sample_data' => false]);
    actingAs(userWithRole(Role::User));

    Livewire::test(StockEndurance::class)->assertDontSee('SLPT')->assertDontSee('Order sekarang');
    Livewire::test(ContractBalances::class)->assertDontSee('SLPT');
});

describe('dengan data contoh', function () {
    beforeEach(function () {
        config(['erp.dashboard_sample_data' => true]);
        actingAs(userWithRole(Role::User));
    });

    it('menampilkan daya tahan stok dengan status berupa teks', function () {
        Livewire::test(StockEndurance::class)
            ->assertSee(['7,0', '4,5', '3,2'])
            ->assertSee(['Aman', 'Order sekarang', 'Mulai order ±']);
    });

    it('menampilkan gudang milik user lebih dulu', function () {
        $warehouse = Warehouse::create(['code' => 'BLG', 'name' => 'Gudang BLG']);
        actingAs(userWithRole(Role::User, ['warehouse_id' => $warehouse->id]));

        Livewire::test(StockEndurance::class)->assertSeeInOrder(['BLG', 'AA', 'A3']);
    });

    it('menyaring per gudang', function () {
        Livewire::test(StockEndurance::class, ['warehouse' => 'AA'])
            ->assertSee('AA')
            ->assertDontSee('BLG');
    });

    it('membatasi Perlu tindakan sampai 8 baris dan kritis lebih dulu', function () {
        Livewire::test(ActionItems::class)
            ->assertSee('Perlu tindakan (10)')
            ->assertSee('Menampilkan 8 dari 10 ukuran.')
            ->assertSeeInOrder(['Stok minus', 'Di bawah buffer', 'Mendekati titik order ulang'])
            ->assertSee('−1,2 t');
    });

    it('mengelompokkan kedatangan per tanggal dengan format Indonesia', function () {
        Livewire::test(Arrivals::class)
            ->assertSee('SLPT260915-3 · YOTO · AA')
            ->assertSee('25,4 t');
    });

    it('menulis ringkasan pemakaian dalam satu kalimat', function () {
        Livewire::test(MonthlyUsage::class)
            ->assertSee('AA memakai 282,9 t bulan ini, 11% di bawah rata-rata.');
    });

    it('menjumlahkan sisa order per supplier', function () {
        Livewire::test(ContractBalances::class)
            ->assertSee('Sisa order YOTO')
            ->assertSee('Sisa order HUAFON')
            ->assertSee('300,0 t')
            ->assertSee('235,5 t');
    });

    it('mengurutkan sisa order per kolom', function () {
        Livewire::test(ContractBalances::class)
            ->assertSet('sortBy', 'remaining_t')
            ->call('sort', 'contract')
            ->assertSet('sortBy', 'contract')
            ->assertSet('sortDir', 'asc')
            ->call('sort', 'contract')
            ->assertSet('sortDir', 'desc')
            ->call('sort', 'kolom-palsu')
            ->assertSet('sortBy', 'contract');
    });
});

it('mengabaikan pilihan gudang yang tidak dikenal', function () {
    actingAs(userWithRole(Role::User));

    Livewire::test(Dashboard::class)
        ->set('warehouse', 'XX')
        ->assertSet('warehouse', 'all');
});
