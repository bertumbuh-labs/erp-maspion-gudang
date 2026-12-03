<?php

namespace App\Mcp\Tools;

use App\Models\ProductAlias;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('bom')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Resep bahan (BOM): bahan apa saja yang dipakai satu produk ("Dandang Ekonomi 36 pakai circle apa?"), atau sebaliknya produk apa saja yang memakai satu bahan ("0,90 x 950 dipakai produk apa?"). Produk bisa dicari dengan nama baku, nama lama ("EKO 36"), atau kode barang jadi ("DEKOB36"). BOM bisa beda per divisi; tanpa division, semua divisi ditampilkan. Isi product atau material, salah satu.')]
class BomTool extends GudangTool
{
    /** Nama komponen di database menjadi istilah lapangan. */
    private const COMPONENT_LABELS = [
        'body' => 'body',
        'lid' => 'tutup',
        'strainer' => 'sarangan',
        'base' => 'pantat',
        'handle' => 'pegangan',
        'middle' => 'tengahan',
        'bottom' => 'bawahan',
        'tray' => 'lepek',
        'spout' => 'mulut teko',
        'other' => 'lainnya',
    ];

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'product' => ['nullable', 'string', 'max:60', 'required_without:material'],
            'material' => ['nullable', 'string', 'max:60', 'required_without:product'],
            'division' => ['nullable', 'string', 'max:40'],
        ], [
            'product.required_without' => 'Isi product (nama atau kode produk) atau material (ukuran atau kode bahan).',
            'material.required_without' => 'Isi product (nama atau kode produk) atau material (ukuran atau kode bahan).',
        ]);

        $division = filled($data['division'] ?? null)
            ? $this->resolveCode('vw_divisions', 'division', 'Divisi', $data['division'])
            : null;

        if (filled($data['product'] ?? null)) {
            return $this->byProduct($data['product'], $division);
        }

        return $this->byMaterial($data['material']);
    }

    private function byProduct(string $text, ?string $division): Response|ResponseFactory
    {
        $aliasedProductIds = $this->database()->table('vw_product_aliases')
            ->where(function ($query) use ($text): void {
                $query->where('alias_norm', 'like', '%'.addcslashes(ProductAlias::normalize($text), '%_\\').'%')
                    ->orWhere('sales_code', 'ilike', '%'.addcslashes(trim($text), '%_\\').'%');
            })
            ->pluck('product_id');

        $lines = $this->database()->table('vw_products_bom')
            ->where(function ($query) use ($text, $aliasedProductIds): void {
                $query->where(function ($words) use ($text): void {
                    foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                        $term = '%'.addcslashes($word, '%_\\').'%';

                        $words->where(fn ($any) => $any->where('product_name', 'ilike', $term)
                            ->orWhere('product_code', 'ilike', $term)
                            ->orWhere('category', 'ilike', $term));
                    }
                })->orWhereIn('product_id', $aliasedProductIds);
            })
            ->when($division, fn ($query, string $code) => $query->where('division', $code))
            ->orderBy('product_code')
            ->orderBy('division')
            ->orderBy('component')
            ->get();

        $products = $lines->groupBy('product_id')->map(fn (Collection $productLines): array => [
            'product_code' => $productLines->first()->product_code,
            'product' => $productLines->first()->product_name,
            'category' => $productLines->first()->category,
            'name_status' => $productLines->first()->name_status,
            'boms' => $productLines->groupBy('division')->map(fn (Collection $components, string $code): array => [
                'division' => $code,
                'components' => $components->map(fn (object $line): array => [
                    'component' => self::COMPONENT_LABELS[$line->component] ?? $line->component,
                    'material' => $line->material_name,
                    'material_code' => $line->material_code,
                    'pieces_per_unit' => (float) $line->pieces_per_unit,
                    'weight_per_piece_kg' => $line->weight_per_piece_kg === null ? null : (float) $line->weight_per_piece_kg,
                    'kg_per_unit' => $line->kg_per_unit === null ? null : (float) $line->kg_per_unit,
                    'scrap_pct' => $line->scrap_pct === null ? null : (float) $line->scrap_pct,
                ])->values()->all(),
            ])->values()->all(),
        ])->values();

        $page = $this->page($products);

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $products->isEmpty()
                ? "Tidak ada produk bernama \"{$text}\" di ERP."
                : "{$products->count()} produk cocok dengan \"{$text}\". BOM bisa berbeda per divisi, lihat tiap entri boms.",
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'products' => $page['rows'],
        ]);
    }

    private function byMaterial(string $text): Response|ResponseFactory
    {
        $material = $this->resolveMaterial($text);

        if ($this->isAnswer($material)) {
            return $material;
        }

        $uses = $this->database()->table('vw_material_usage_map')
            ->where('material_id', $material->id)
            ->orderBy('division')
            ->orderBy('product_name')
            ->get()
            ->map(fn (object $use): array => [
                'product_code' => $use->product_code,
                'product' => $use->product_name,
                'division' => $use->division,
                'component' => self::COMPONENT_LABELS[$use->component] ?? $use->component,
                'pieces_per_unit' => (float) $use->pieces_per_unit,
            ]);

        $page = $this->page($uses);

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'material' => $material->display_name,
            'material_code' => $material->code,
            'summary' => $uses->isEmpty()
                ? "Bahan {$material->display_name} belum dipakai produk mana pun di BOM."
                : "Bahan {$material->display_name} dipakai di {$uses->count()} produk.",
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'used_by' => $page['rows'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'product' => $schema->string()->description('Nama baku, nama lama, atau kode barang jadi, contoh "DANDANG EKONOMI 36", "EKO 36", atau "DEKOB36".'),
            'material' => $schema->string()->description('Ukuran atau kode bahan, contoh "0,90 x 950".'),
            'division' => $schema->string()->description('Batasi ke satu divisi: AA-LOCAL, AA-YAPAN, AIII, A3-MIKADO, BLG. Kosongkan untuk semua divisi.'),
        ];
    }
}
