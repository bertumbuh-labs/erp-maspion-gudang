<?php

use App\Enums\Role;
use App\Enums\WeightUnit;
use App\Livewire\Transaksi\IssueForm;
use App\Livewire\Transaksi\IssueIndex;
use App\Livewire\Transaksi\StockOverview;
use App\Livewire\WeightUnitSwitch;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Material;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $alloy = Alloy::factory()->create(['density' => 2.7]);

    // Sheet 2 x 1000 x 2000 mm = 10,8 kg per lembar.
    $this->sheet = Material::factory()->rectangle()->create(['alloy_id' => $alloy->id, 'thickness_mm' => 2, 'width_mm' => 1000, 'length_mm' => 2000]);
    $this->otherSheet = Material::factory()->rectangle()->create(['alloy_id' => $alloy->id, 'thickness_mm' => 3, 'width_mm' => 1000, 'length_mm' => 2000]);
    $this->coil = Material::factory()->coil()->create();

    $this->user = userWithRole(Role::User, ['weight_unit' => WeightUnit::Pieces]);
    $this->superUser = userWithRole(Role::SuperUser);

    $this->issueForm = fn () => Livewire::test(IssueForm::class)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.warehouse_id', (string) $this->aa->id)
        ->set('header.division_id', (string) $this->division->id);
});

it('menghitung berat per lembar sheet 2 x 1000 x 2000 sebesar 10,8 kg', function () {
    expect((float) $this->sheet->weight_per_piece_kg)->toBe(10.8);
});

it('menyimpan pemakaian yang diisi dalam lembar sebagai kg dan mengisi kolom lembar', function () {
    actingAs($this->user);

    ($this->issueForm)()
        ->set('lines.0.material_id', $this->sheet->id)
        ->set('lines.0.issued_kg', '93')
        ->assertSet('lines.0.pieces', '93')
        ->call('save')
        ->assertHasNoErrors();

    $line = Issue::firstOrFail()->lines()->first();

    expect((float) $line->issued_kg)->toBe(1004.4)
        ->and($line->pieces)->toBe(93);
});

it('menolak jumlah lembar yang bukan bilangan bulat', function () {
    actingAs($this->user);

    ($this->issueForm)()
        ->set('lines.0.material_id', $this->sheet->id)
        ->set('lines.0.issued_kg', '92.5')
        ->call('save')
        ->assertHasErrors(['lines.0.issued_kg']);

    expect(Issue::count())->toBe(0);
});

it('tetap menerima kg desimal untuk bahan tanpa rumus berat per lembar', function () {
    actingAs($this->user);

    ($this->issueForm)()
        ->set('lines.0.material_id', $this->coil->id)
        ->set('lines.0.issued_kg', '250.5')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) Issue::firstOrFail()->lines()->first()->issued_kg)->toBe(250.5);
});

it('menampilkan dokumen tersimpan dalam lembar dan mempertahankan berat aslinya bila tidak diubah', function () {
    $issue = draftIssue($this->aa, $this->division, $this->sheet, 1000);
    actingAs($this->user);

    Livewire::test(IssueForm::class, ['document' => $issue->id])
        ->assertSet('lines.0.issued_kg', '93')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $issue->lines()->first()->issued_kg)->toBe(1000.0);
});

it('menghitung ulang berat dari lembar bila isian lembar diubah', function () {
    $issue = draftIssue($this->aa, $this->division, $this->sheet, 1000);
    actingAs($this->user);

    Livewire::test(IssueForm::class, ['document' => $issue->id])
        ->set('lines.0.issued_kg', '90')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $issue->lines()->first()->issued_kg)->toBe(972.0);
});

it('memindahkan isian antara kg dan lembar tanpa mengubah beratnya saat user berganti satuan', function () {
    actingAs($this->user);
    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();

    $page = ($this->issueForm)()
        ->set('lines.0.material_id', $this->sheet->id)
        ->set('lines.0.issued_kg', '1000');

    $this->user->forceFill(['weight_unit' => WeightUnit::Pieces])->save();
    $page->call('weightUnitChanged')->assertSet('lines.0.issued_kg', '93');

    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();
    $page->call('weightUnitChanged')->assertSet('lines.0.issued_kg', '1000');
});

it('mengubah isian baris sesuai bahan baru: kg untuk bahan tanpa rumus, lembar untuk yang punya', function () {
    actingAs($this->user);

    $page = ($this->issueForm)()
        ->set('lines.0.material_id', $this->sheet->id)
        ->set('lines.0.issued_kg', '10')
        ->set('lines.0.material_id', $this->coil->id)
        ->assertSet('lines.0.issued_kg', '108')
        ->set('lines.0.material_id', $this->otherSheet->id)
        ->assertSet('lines.0.issued_kg', '7');

    expect((float) $this->otherSheet->weight_per_piece_kg)->toBe(16.2);
    $page->assertHasNoErrors();
});

it('menampilkan stok per baris dalam lembar bila bahannya punya rumus, bahan lain tetap kg', function () {
    stockPoster()->post(draftReceipt($this->aa, $this->sheet, 1080), $this->superUser);
    stockPoster()->post(draftReceipt($this->aa, $this->coil, 500), $this->superUser);

    actingAs($this->user);

    Livewire::test(StockOverview::class)
        ->assertSee('Stok good (lembar)')
        ->assertSeeText('100')
        ->assertSeeText('500 kg')
        ->assertDontSeeText('1.080');

    expect(stockOf($this->aa, $this->sheet))->toBe(1080.0);
});

it('membiarkan total dokumen dalam kg saat satuan lembar dipilih', function () {
    draftIssue($this->aa, $this->division, $this->sheet, 1080);

    actingAs($this->user);

    Livewire::test(IssueIndex::class)
        ->assertSee('Total (kg)')
        ->assertSeeText('1.080');
});

it('menyimpan pilihan lembar dari menu samping', function () {
    actingAs($this->user);
    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();

    Livewire::test(WeightUnitSwitch::class)
        ->assertSee('lembar')
        ->call('choose', 'pcs')
        ->assertDispatched('weight-unit-changed');

    expect($this->user->fresh()->weight_unit)->toBe(WeightUnit::Pieces);
});

it('menyembunyikan kolom Lembar terpisah saat satuan lembar dipilih supaya tidak ada dua isian lembar', function () {
    actingAs($this->user);

    ($this->issueForm)()->assertSee('Berat dipakai (lembar)')->assertDontSee('>Lembar<', false);

    $this->user->forceFill(['weight_unit' => WeightUnit::Kg])->save();

    Livewire::test(IssueForm::class)->assertSee('Berat dipakai (kg)')->assertSee('>Lembar<', false);
});

it('mengosongkan jumlah lembar bila bahan baris diganti ke bahan tanpa rumus', function () {
    actingAs($this->user);

    ($this->issueForm)()
        ->set('lines.0.material_id', $this->sheet->id)
        ->set('lines.0.issued_kg', '10')
        ->assertSet('lines.0.pieces', '10')
        ->set('lines.0.material_id', $this->coil->id)
        ->assertSet('lines.0.pieces', '');
});

it('menampilkan kontrol zoom tampilan di sidebar', function () {
    actingAs($this->user);

    get('/stok')->assertOk()->assertSee('Perkecil tampilan')->assertSee('Perbesar tampilan');
});

it('memberi peringatan di baris bila bahannya belum punya rumus lembar', function () {
    actingAs($this->user);

    ($this->issueForm)()
        ->assertDontSee('belum punya rumus lembar')
        ->set('lines.0.material_id', $this->coil->id)
        ->assertSee('Bahan ini belum punya rumus lembar, isi dalam kg.')
        ->set('lines.0.material_id', $this->sheet->id)
        ->assertDontSee('belum punya rumus lembar');
});
