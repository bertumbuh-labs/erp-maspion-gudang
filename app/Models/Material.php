<?php

namespace App\Models;

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Models\Concerns\IsMasterData;
use App\Support\MaterialSpec;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bahan baku. Kode, nama tampilan, dan berat per lembar dibuat otomatis dari spesifikasi
 * saat disimpan (docs 03 bagian 4.5). Jenis cor (CC/DC) dan coating (warna) membedakan bahan: stoknya
 * dipisah. Bahan lama yang jenis cornya kosong tetap sah sampai jenisnya diketahui, dan bahan tanpa
 * warna memakai coating Plain.
 * Berat yang sudah tersimpan tidak berubah sendiri ketika density alloy diubah;
 * gunakan recalculateWeight() secara sengaja.
 */
#[Table('md_materials')]
#[Fillable([
    'form', 'cast_type', 'coating_id', 'alloy_id', 'temper_id', 'thickness_mm', 'diameter_mm', 'width_mm',
    'length_mm', 'weight_per_piece_kg', 'weight_override', 'legacy_codes', 'is_active', 'notes',
])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory, IsMasterData;

    /** Kolom yang membentuk spesifikasi unik bahan. */
    public const SPEC_COLUMNS = [
        'form', 'cast_type', 'coating_id', 'alloy_id', 'temper_id', 'thickness_mm', 'diameter_mm', 'width_mm', 'length_mm',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $material): void {
            $material->applyGeneratedFields();
        });
    }

    protected function casts(): array
    {
        return [
            'form' => MaterialForm::class,
            'cast_type' => CastType::class,
            'thickness_mm' => 'decimal:2',
            'diameter_mm' => 'decimal:1',
            'width_mm' => 'decimal:1',
            'length_mm' => 'decimal:1',
            'weight_per_piece_kg' => 'decimal:4',
            'weight_override' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected function usageRelations(): array
    {
        return ['components', 'stockParams', 'purchaseOrderLines', 'receiptLines', 'issueLines', 'transferLines', 'adjustmentLines', 'ledgerEntries'];
    }

    public function alloy(): BelongsTo
    {
        return $this->belongsTo(Alloy::class);
    }

    public function coating(): BelongsTo
    {
        return $this->belongsTo(Coating::class);
    }

    public function temper(): BelongsTo
    {
        return $this->belongsTo(Temper::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class);
    }

    public function stockParams(): HasMany
    {
        return $this->hasMany(MaterialStockParam::class);
    }

    /**
     * Kode tanpa akhiran jenis cor (-CC/-DC), untuk tampilan di samping nama yang sudah memuat jenis cor.
     * Akhiran coating (misalnya -VIOLET) tetap ada: "1100-H0-0.70x315-CC-VIOLET" menjadi "1100-H0-0.70x315-VIOLET".
     */
    protected function codeWithoutCastType(): Attribute
    {
        return Attribute::get(function (): string {
            if (! $this->cast_type) {
                return $this->code;
            }

            return preg_replace('/-'.$this->cast_type->value.'(?=-|$)/', '', $this->code, 1) ?? $this->code;
        });
    }

    /**
     * Isi kode, nama tampilan, dan berat dari spesifikasi.
     */
    public function applyGeneratedFields(): void
    {
        $this->weight_override ??= false;
        $this->coating_id ??= Coating::plainId();

        $coating = Coating::withTrashed()->findOrFail($this->coating_id);
        $alloy = Alloy::withTrashed()->findOrFail($this->alloy_id);
        $temper = Temper::withTrashed()->findOrFail($this->temper_id);
        $form = $this->form;

        $diameter = $this->nullableFloat('diameter_mm');
        $width = $this->nullableFloat('width_mm');
        $length = $this->nullableFloat('length_mm');
        $thickness = (float) $this->thickness_mm;

        $this->code = MaterialSpec::code($form, $alloy->code, $temper->code, $thickness, $diameter, $width, $length, $this->cast_type, $coating);
        $this->display_name = MaterialSpec::displayName($form, $alloy->code, $temper->code, $thickness, $diameter, $width, $length, $this->cast_type, $coating);

        $specChanged = ! $this->exists || $this->isDirty([...self::SPEC_COLUMNS, 'weight_override']);

        if (! $this->weight_override && $specChanged) {
            $this->weight_per_piece_kg = MaterialSpec::weightPerPiece(
                $form, (float) $alloy->density, $thickness, $diameter, $width, $length,
            );
        }
    }

    /**
     * Hitung ulang berat dari density alloy sekarang. Hanya dipanggil sengaja oleh administrator.
     * Bahan dengan berat manual tidak disentuh. Mengembalikan jumlah bahan yang diperbarui.
     */
    public static function recalculateWeights(Alloy $alloy): int
    {
        $updated = 0;

        static::query()
            ->where('alloy_id', $alloy->id)
            ->where('weight_override', false)
            ->whereIn('form', [MaterialForm::Circle->value, MaterialForm::Rectangle->value, MaterialForm::Oval->value])
            ->each(function (self $material) use ($alloy, &$updated): void {
                $weight = MaterialSpec::weightPerPiece(
                    $material->form,
                    (float) $alloy->density,
                    (float) $material->thickness_mm,
                    $material->nullableFloat('diameter_mm'),
                    $material->nullableFloat('width_mm'),
                    $material->nullableFloat('length_mm'),
                );

                if ($weight !== null && (float) $material->weight_per_piece_kg !== $weight) {
                    $previous = $material->weight_per_piece_kg;
                    $material->forceFill(['weight_per_piece_kg' => $weight])->saveQuietly();
                    AuditLog::record('update', $material, ['weight_per_piece_kg' => $previous], ['weight_per_piece_kg' => $weight]);
                    $updated++;
                }
            });

        return $updated;
    }

    /**
     * Bahan lain dengan spesifikasi yang sama persis, bila ada.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function findDuplicate(array $spec, ?int $ignoreId = null): ?self
    {
        return static::matchingSpec($spec, self::SPEC_COLUMNS, $ignoreId)->first();
    }

    /**
     * Bahan dengan bentuk, paduan, temper, dan ukuran yang sama, apa pun jenis cornya. Untuk impor
     * dan pencarian yang tidak tahu jenis cor. Coating yang tidak disebut dianggap Plain. Bila ada versi CC dan DC, yang pertama yang diambil.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function findBySize(array $spec): ?self
    {
        $columns = array_values(array_diff(self::SPEC_COLUMNS, ['cast_type']));

        return static::matchingSpec($spec, $columns)->orderBy('id')->first();
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<string>  $columns
     * @return Builder<self>
     */
    private static function matchingSpec(array $spec, array $columns, ?int $ignoreId = null): Builder
    {
        $query = static::query()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId));

        foreach ($columns as $column) {
            $value = $spec[$column] ?? ($column === 'coating_id' ? Coating::plain()->id : null);
            $value = $value instanceof \BackedEnum ? $value->value : $value;

            $value === null || $value === ''
                ? $query->whereNull($column)
                : $query->where($column, $value);
        }

        return $query;
    }

    /**
     * Bahan lama dengan ukuran dan paduan yang sama tetapi jenis cornya masih kosong. Bahan itu
     * kemungkinan barang yang sama, jadi jenis cornya sebaiknya diisi di sana, bukan dibuat bahan baru.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function findUntypedTwin(array $spec, ?int $ignoreId = null): ?self
    {
        if (blank($spec['cast_type'] ?? null)) {
            return null;
        }

        return static::findDuplicate([...$spec, 'cast_type' => null], $ignoreId);
    }

    private function nullableFloat(string $attribute): ?float
    {
        $value = $this->{$attribute};

        return $value === null || $value === '' ? null : (float) $value;
    }

    public function purchaseOrderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class);
    }

    public function issueLines(): HasMany
    {
        return $this->hasMany(IssueLine::class);
    }

    public function transferLines(): HasMany
    {
        return $this->hasMany(TransferLine::class);
    }

    public function adjustmentLines(): HasMany
    {
        return $this->hasMany(AdjustmentLine::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(StockLedgerEntry::class);
    }
}
