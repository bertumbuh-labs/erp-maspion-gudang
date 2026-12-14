<?php

use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftOrderTool;
use App\Mcp\Tools\Tulis\UbahDraftOrderTool;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\McpLog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * update_purchase_order_draft (docs 06): memperbaiki draft order buatan Claude. Hanya draft yang belum
 * pernah disimpan manusia; perubahan bersifat patch dan selalu tercatat di audit.
 */
beforeEach(function () {
    $this->admin = administrator();
    $this->superUser = userWithRole(Role::SuperUser);

    $aa = Warehouse::factory()->create(['code' => 'AA']);
    $a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $aa->id]);
    $this->divisionA3 = Division::factory()->create(['code' => 'AIII', 'name' => 'Aluminium III', 'warehouse_id' => $a3->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->soft = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $this->wide = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.6, 'diameter_mm' => 500]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO', 'currency' => 'USD']);

    RateLimiter::clear('mcp-update-po:'.$this->admin->id);
    RateLimiter::clear('mcp-update-po:'.$this->superUser->id);
    RateLimiter::clear('mcp-create-po:'.$this->admin->id);

    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, [
        'supplier' => 'YOTO',
        'contract_no' => 'SLPT261001',
        'doc_date' => '2026-10-01',
        'etd_date' => '2026-11-15',
        'lines' => [
            ['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 20000, 'unit_price_per_ton' => 2450.5],
            ['division' => 'AIII', 'material' => '0,6 x 500', 'ordered_kg' => 10000, 'unit_price_per_ton' => 2500],
        ],
    ])->assertOk();

    $this->order = PurchaseOrder::sole();
});

function updatePoCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

function updatePo(object $test, array $arguments, ?User $user = null)
{
    return GudangServer::actingAs($user ?? $test->admin)->tool(UbahDraftOrderTool::class, ['doc_no' => $test->order->doc_no, ...$arguments]);
}

it('mengubah header saja dan membiarkan baris tidak tersentuh', function () {
    $lineIds = $this->order->lines()->orderBy('id')->pluck('id')->all();

    updatePo($this, ['contract_no' => 'SLPT261002', 'lc_no' => 'LC-9', 'etd_date' => '2026-12-01'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('status', 'draft')
            ->where('contract_no', 'SLPT261002')
            ->where('total_ordered_kg', 30000)
            ->has('changes', 3)
            ->etc());

    $order = $this->order->fresh();

    expect($order->contract_no)->toBe('SLPT261002')
        ->and($order->lc_no)->toBe('LC-9')
        ->and($order->etd_date->toDateString())->toBe('2026-12-01')
        ->and($order->isDraft())->toBeTrue()
        ->and($order->mcp_draft)->toBeTrue()
        ->and($order->doc_no)->toStartWith('DRAFT-')
        ->and($order->lines()->orderBy('id')->pluck('id')->all())->toBe($lineIds);
});

it('mengosongkan isian dengan string kosong dan mempertahankan penanda catatan', function () {
    updatePo($this, ['etd_date' => '', 'notes' => 'Menunggu konfirmasi harga'])->assertOk();

    $order = $this->order->fresh();

    expect($order->etd_date)->toBeNull()
        ->and($order->notes)->toContain('Menunggu konfirmasi harga')
        ->and($order->notes)->toContain('Draft dibuat lewat Claude');

    updatePo($this, ['notes' => 'Catatan baru'])->assertOk();

    expect(substr_count($this->order->fresh()->notes, 'Draft dibuat lewat Claude'))->toBe(1)
        ->and($this->order->fresh()->notes)->not->toContain('Menunggu konfirmasi');
});

it('mengubah baris tertentu lewat line_no dan tidak menyentuh baris lain', function () {
    $second = $this->order->lines()->where('line_no', 2)->sole();

    updatePo($this, ['update_lines' => [['line_no' => 1, 'ordered_kg' => 18500, 'unit_price_per_ton' => 2400]]])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('total_ordered_kg', 28500)
            ->where('lines.0.ordered_kg', 18500)
            ->where('lines.0.unit_price_per_ton', 2400)
            ->where('lines.0.division', 'AA-LOCAL')
            ->where('lines.1.ordered_kg', 10000)
            ->etc());

    $first = $this->order->lines()->where('line_no', 1)->sole();

    expect((float) $first->ordered_kg)->toBe(18500.0)
        ->and($first->material_id)->toBe($this->soft->id)
        ->and($second->fresh()->updated_at->equalTo($second->updated_at))->toBeTrue()
        ->and($this->order->lines()->count())->toBe(2);
});

it('mengganti bahan dan divisi sebuah baris', function () {
    updatePo($this, ['update_lines' => [['line_no' => 2, 'material' => '0,50 x 460', 'division' => 'AA-LOCAL']]])->assertOk();

    $line = $this->order->lines()->where('line_no', 2)->sole();

    expect($line->material_id)->toBe($this->soft->id)
        ->and($line->division_id)->toBe($this->divisionAa->id);
});

it('mengosongkan harga lewat null', function () {
    updatePo($this, ['update_lines' => [['line_no' => 1, 'unit_price_per_ton' => null]]])->assertOk();

    expect($this->order->lines()->where('line_no', 1)->sole()->unit_price_per_ton)->toBeNull();
});

it('menambah dan menghapus baris tanpa menggeser nomor baris lain', function () {
    updatePo($this, [
        'remove_line_nos' => [1],
        'add_lines' => [['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 5000, 'unit_price_per_ton' => 2300]],
    ])->assertOk()->assertStructuredContent(fn ($json) => $json
        ->where('total_ordered_kg', 15000)
        ->where('lines.0.line_no', 2)
        ->where('lines.1.line_no', 3)
        ->etc());

    expect($this->order->lines()->orderBy('line_no')->pluck('line_no')->all())->toBe([2, 3]);
});

it('mencatat perubahan lama dan baru di audit log', function () {
    updatePo($this, ['contract_no' => 'SLPT261002', 'update_lines' => [['line_no' => 1, 'ordered_kg' => 18500]]])->assertOk();

    $header = AuditLog::where('table_name', 'trx_purchase_orders')->where('record_id', $this->order->id)->where('action', 'update')->latest('id')->first();
    $line = AuditLog::where('table_name', 'trx_purchase_order_lines')->where('action', 'update')->latest('id')->first();

    expect($header->old_values['contract_no'])->toBe('SLPT261001')
        ->and($header->new_values['contract_no'])->toBe('SLPT261002')
        ->and($header->user_id)->toBe($this->admin->id)
        ->and((float) $line->new_values['ordered_kg'])->toBe(18500.0);
});

it('memberi peringatan yang sama seperti saat membuat', function () {
    updatePo($this, ['etd_date' => '2026-09-01', 'update_lines' => [['line_no' => 1, 'ordered_kg' => 50, 'unit_price_per_ton' => null]]])
        ->assertOk()
        ->assertSee(['ETD lebih awal', 'bukan ton', 'harga per ton belum diisi']);
});

it('menolak nomor kontrak yang sudah dipakai PO lain milik supplier yang sama', function () {
    PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'SLPT261099', 'doc_date' => '2026-10-02', 'currency' => 'USD']);

    updatePo($this, ['contract_no' => 'SLPT261099'])->assertHasErrors(['Kontrak SLPT261099 sudah ada']);

    expect($this->order->fresh()->contract_no)->toBe('SLPT261001');
});

it('menunjuk draft yang sudah ada saat membuat kontrak kembar, tanpa terpengaruh order_seq', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, [
        'supplier' => 'YOTO',
        'contract_no' => 'SLPT261001',
        'order_seq' => '2',
        'lines' => [['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 1000]],
    ])->assertHasErrors([$this->order->doc_no, 'update_purchase_order_draft', 'order_seq tidak membedakan kontrak']);
});

it('boleh memakai nomor kontrak miliknya sendiri', function () {
    updatePo($this, ['contract_no' => 'SLPT261001', 'lc_no' => 'LC-1'])->assertOk();
});

it('menolak permintaan tanpa perubahan', function () {
    updatePo($this, [])->assertHasErrors(['Tidak ada perubahan']);
});

it('menolak draft yang sudah difinalkan', function () {
    app(OrderDocuments::class)->post($this->order, $this->admin);

    updatePo($this, ['lc_no' => 'LC-9'])->assertHasErrors(['sudah Final']);

    expect($this->order->fresh()->lc_no)->toBeNull();
});

it('menolak nomor draft yang tidak ada', function () {
    GudangServer::actingAs($this->admin)->tool(UbahDraftOrderTool::class, ['doc_no' => 'DRAFT-TIDAKADA', 'lc_no' => 'X'])->assertHasErrors(['tidak ditemukan']);
});

it('menolak draft yang sudah disimpan manusia di ERP dan tidak menimpa koreksinya', function () {
    actingAs($this->admin);

    Livewire::test(PurchaseOrderForm::class, ['document' => $this->order->id])
        ->set('header.lc_no', 'LC-MANUAL')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->order->fresh()->mcp_draft)->toBeFalse();

    updatePo($this, ['lc_no' => 'LC-CLAUDE', 'update_lines' => [['line_no' => 1, 'ordered_kg' => 1]]])
        ->assertHasErrors(['sudah disimpan manusia di ERP']);

    expect($this->order->fresh()->lc_no)->toBe('LC-MANUAL')
        ->and((float) $this->order->lines()->where('line_no', 1)->sole()->ordered_kg)->toBe(20000.0);
});

it('menolak mengubah draft yang sedang dibuka manusia di ERP supaya editannya tidak tertimpa', function () {
    actingAs($this->superUser);
    Livewire::test(PurchaseOrderForm::class, ['document' => $this->order->id])->assertOk();

    updatePo($this, ['lc_no' => 'LC-CLAUDE'])->assertHasErrors(['sedang dibuka oleh '.$this->superUser->name]);

    expect($this->order->fresh()->lc_no)->toBeNull();
});

it('menolak draft yang dibuat manusia, bukan Claude', function () {
    $manual = PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'MANUAL-1', 'doc_date' => '2026-10-02', 'currency' => 'USD']);

    GudangServer::actingAs($this->admin)->tool(UbahDraftOrderTool::class, ['doc_no' => $manual->doc_no, 'lc_no' => 'X'])
        ->assertHasErrors(['bukan buatan Claude']);
});

it('menolak baris yang tidak bisa dipastikan dan tidak mengubah apa pun', function (array $arguments, string $message) {
    updatePo($this, ['contract_no' => 'SLPT261002', ...$arguments])->assertHasErrors([$message]);

    expect($this->order->fresh()->contract_no)->toBe('SLPT261001')
        ->and($this->order->lines()->count())->toBe(2);
})->with([
    'line_no tidak ada' => [['update_lines' => [['line_no' => 9, 'ordered_kg' => 1000]]], 'tidak punya baris dengan line_no 9'],
    'hapus baris tidak ada' => [['remove_line_nos' => [9]], 'tidak punya baris dengan line_no 9'],
    'ubah sekaligus hapus' => [['update_lines' => [['line_no' => 1, 'ordered_kg' => 1000]], 'remove_line_nos' => [1]], 'diubah sekaligus dihapus'],
    'baris dua kali' => [['update_lines' => [['line_no' => 1, 'ordered_kg' => 1000], ['line_no' => 1, 'ordered_kg' => 2000]]], 'muncul dua kali'],
    'hapus semua baris' => [['remove_line_nos' => [1, 2]], 'minimal satu baris'],
    'bahan tidak ada' => [['update_lines' => [['line_no' => 1, 'material' => '0,9 x 999']]], 'tidak ditemukan'],
    'divisi tidak ada' => [['update_lines' => [['line_no' => 1, 'division' => 'XYZ']]], "Divisi 'XYZ' tidak ada"],
    'jumlah nol' => [['update_lines' => [['line_no' => 1, 'ordered_kg' => 0]]], 'lebih dari 0'],
    'tanpa line_no' => [['update_lines' => [['ordered_kg' => 100]]], 'wajib menyebut line_no'],
    'baris baru tanpa bahan' => [['add_lines' => [['division' => 'AIII', 'ordered_kg' => 100]]], 'wajib punya bahan'],
    'harga negatif' => [['update_lines' => [['line_no' => 1, 'unit_price_per_ton' => -1]]], 'Harga per ton tidak boleh negatif'],
    'add_lines lebih dari 200' => [['add_lines' => array_fill(0, 201, ['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 1])], 'add_lines maksimal 200 baris per panggilan'],
    'total melebihi 200 dicek sebelum menulis' => [['add_lines' => array_fill(0, 199, ['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 1])], 'Draft ini sudah punya 2 baris; dengan 199 baris ditambah dan 0 dihapus jadi 201, melebihi batas 200'],
]);

it('menolak header yang tidak valid', function (array $arguments, string $message) {
    updatePo($this, $arguments)->assertHasErrors([$message]);
})->with([
    'kontrak dikosongkan' => [['contract_no' => ''], 'Nomor kontrak tidak boleh dikosongkan'],
    'mata uang salah' => [['currency' => 'EUR'], 'USD, CNY'],
    'format tanggal' => [['etd_date' => '15/11/2026'], 'YYYY-MM-DD'],
    'tanggal order dikosongkan' => [['doc_date' => ''], 'Tanggal order tidak boleh dikosongkan'],
]);

it('hanya terlihat dan bisa dipakai super user dan administrator', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');
    $arguments = ['doc_no' => $this->order->doc_no, 'lc_no' => 'X'];

    Passport::actingAs($user, ['mcp:use']);
    expect(collect(updatePoCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->not->toContain('update_purchase_order_draft');
    updatePoCall('tools/call', ['name' => 'update_purchase_order_draft', 'arguments' => $arguments])->assertStatus(400);

    expect($this->order->fresh()->lc_no)->toBeNull();

    foreach ([$this->superUser, $this->admin] as $allowed) {
        $allowed->givePermissionTo('mcp.use');
        Passport::actingAs($allowed, ['mcp:use']);

        expect(collect(updatePoCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->toContain('update_purchase_order_draft');
    }
});

it('mencatat panggilan di log MCP dengan seluruh isian', function () {
    $this->superUser->givePermissionTo('mcp.use');
    Passport::actingAs($this->superUser, ['mcp:use']);

    updatePoCall('tools/call', ['name' => 'update_purchase_order_draft', 'arguments' => ['doc_no' => $this->order->doc_no, 'lc_no' => 'LC-LOG']])->assertOk();

    $log = McpLog::where('tool', 'update_purchase_order_draft')->sole();

    expect($log->user_id)->toBe($this->superUser->id)
        ->and(json_encode($log->arguments))->toContain('LC-LOG');
});

it('super user boleh mengubah', function () {
    updatePo($this, ['lc_no' => 'LC-SU'], $this->superUser)->assertOk();

    expect($this->order->fresh()->lc_no)->toBe('LC-SU');
});

it('dibatasi 200 perubahan per jam', function () {
    for ($i = 0; $i < 200; $i++) {
        RateLimiter::hit('mcp-update-po:'.$this->admin->id, 3600);
    }

    updatePo($this, ['lc_no' => 'LC-201'])->assertHasErrors(['Batas 200 perubahan']);
});

it('ditandai sebagai tool tulis', function () {
    $definition = (new UbahDraftOrderTool)->toArray();

    expect($definition['annotations']['readOnlyHint'])->toBeFalse()
        ->and($definition['annotations']['destructiveHint'])->toBeFalse();
});
