<?php

namespace App\Livewire\Master;

use App\Models\Alloy;
use App\Models\Coating;
use App\Models\Division;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Master data')]
class Index extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('master.view'), 403);

        $entries = [
            ['Bahan baku', 'Spesifikasi bahan, berat per lembar, parameter stok', 'master.materials', Material::class],
            ['Produk', 'Produk jadi dan komposisi bahan (BOM)', 'master.products', Product::class],
            ['Supplier', 'Pemasok, mata uang, lead time, awalan kontrak', 'master.suppliers', Supplier::class],
            ['Gudang', 'Gudang fisik', 'master.warehouses', Warehouse::class],
            ['Divisi', 'Divisi pemakai bahan dan gudangnya', 'master.divisions', Division::class],
            ['Mesin', 'Mesin produksi per divisi', 'master.machines', Machine::class],
            ['Alloy', 'Jenis alloy dan density', 'master.alloys', Alloy::class],
            ['Temper', 'Kekerasan dan penulisan lainnya', 'master.tempers', Temper::class],
            ['Coating', 'Warna lapisan bahan (Violet, Hijau, dan seterusnya)', 'master.coatings', Coating::class],
            ['Kelompok produk', 'Pengelompokan produk jadi', 'master.categories', ProductCategory::class],
        ];

        return view('livewire.master.index', [
            'entries' => array_map(fn (array $entry) => [
                'title' => $entry[0],
                'description' => $entry[1],
                'route' => $entry[2],
                'count' => $entry[3]::query()->where('is_active', true)->count(),
            ], $entries),
        ]);
    }
}
