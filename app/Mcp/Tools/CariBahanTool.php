<?php

namespace App\Mcp\Tools;

use App\Support\MaterialParser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('find_material')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Mencari bahan baku (circle, sheet, coil) dari ukuran, kode, alloy, temper, atau bentuk. Cocok untuk "Ada bahan 0,5 x 460?" atau "Semua circle 3003 H14". Hanya menjawab apakah bahan terdaftar di ERP, bukan stoknya: untuk stok pakai check_stock.')]
class CariBahanTool extends GudangTool
{
    private const FORMS = ['circle', 'sheet', 'rectangle', 'coil', 'oval'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:60'],
            'alloy' => ['nullable', 'string', 'max:20'],
            'temper' => ['nullable', 'string', 'max:20'],
            'form' => ['nullable', 'string', 'in:'.implode(',', self::FORMS)],
        ], [
            'form.in' => "Bentuk ':input' tidak dikenal. Pilihan: ".implode(', ', self::FORMS).'.',
        ]);

        $query = filled($data['query'] ?? null) ? $data['query'] : null;
        $alloy = $this->normalized('alloy', $data['alloy'] ?? null, MaterialParser::alloy(...), '1100, 3003 (3S), 5052 (5S)');
        $temper = $this->normalized('temper', $data['temper'] ?? null, MaterialParser::temper(...), 'H0 (soft), H12 (1/4 hard), H14 (1/2 hard)');
        $form = filled($data['form'] ?? null) ? ($data['form'] === 'sheet' ? 'rectangle' : $data['form']) : null;

        if ($query === null && $alloy === null && $temper === null && $form === null) {
            return Response::error('Isi minimal satu: query (ukuran atau kode), alloy, temper, atau form.');
        }

        $materials = $this->database()->table('vw_materials')
            ->where('is_active', true)
            ->when($alloy, fn ($builder, string $value) => $builder->where('alloy', $value))
            ->when($temper, fn ($builder, string $value) => $builder->where('temper', $value))
            ->when($form, fn ($builder, string $value) => $builder->where('form', $value));

        if ($query !== null) {
            $matchedIds = MaterialParser::match(in_array($form, ['circle', 'coil', 'oval'], true) ? "{$query} {$form}" : $query)->pluck('id');
            $materials->whereIn('id', $matchedIds->all());
        }

        $page = $this->page($materials->orderBy('code')->get()->map(fn (object $material): array => [
            'code' => $material->code,
            'name' => $material->display_name,
            'form' => $material->form,
            'alloy' => $material->alloy,
            'temper' => $material->temper,
            'thickness_mm' => (float) $material->thickness_mm,
            'diameter_mm' => $material->diameter_mm === null ? null : (float) $material->diameter_mm,
            'width_mm' => $material->width_mm === null ? null : (float) $material->width_mm,
            'length_mm' => $material->length_mm === null ? null : (float) $material->length_mm,
            'weight_per_piece_kg' => $material->weight_per_piece_kg === null ? null : (float) $material->weight_per_piece_kg,
        ]));

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $page['total_rows'] === 0
                ? 'Tidak ada bahan terdaftar yang cocok.'
                : "Ada {$page['total_rows']} bahan yang cocok".($page['truncated'] ? ', ditampilkan '.self::MAX_ROWS.' pertama. Persempit dengan alloy, temper, atau bentuk.' : '.'),
            'total_rows' => $page['total_rows'],
            'truncated' => $page['truncated'],
            'materials' => $page['rows'],
        ]);
    }

    /**
     * @param  callable(string): ?string  $normalize
     *
     * @throws ValidationException
     */
    private function normalized(string $field, ?string $input, callable $normalize, string $choices): ?string
    {
        if (blank($input)) {
            return null;
        }

        return $normalize($input) ?? throw ValidationException::withMessages([
            $field => ucfirst($field)." '{$input}' tidak dikenal. Pilihan: {$choices}.",
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Ukuran atau kode, contoh "0,5 x 460", "0,90 x 950 soft", atau "BBC050-0460DL".'),
            'alloy' => $schema->string()->description('1100, 3003, atau 5052 (nama lama 3S dan 5S juga diterima).'),
            'temper' => $schema->string()->description('H0 (soft), H12 (1/4 hard), atau H14 (1/2 hard).'),
            'form' => $schema->string()->enum(self::FORMS)->description('Bentuk bahan. "sheet" sama dengan rectangle.'),
        ];
    }
}
