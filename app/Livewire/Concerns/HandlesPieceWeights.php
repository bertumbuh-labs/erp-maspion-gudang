<?php

namespace App\Livewire\Concerns;

use App\Enums\WeightUnit;
use App\Models\Material;
use Closure;

/**
 * Isian berat dalam lembar untuk form dokumen. Database tetap menyimpan kg; saat user memilih
 * satuan lembar, isian berat di baris yang bahannya punya berat per lembar diisi dalam lembar
 * (bilangan bulat) dan diubah ke kg saat disimpan. Baris tanpa bahan atau bahan tanpa rumus
 * (misalnya coil) tetap diisi dalam kg.
 *
 * Bila isian lembar tidak diubah dari yang ditampilkan, berat kg aslinya dipertahankan, jadi
 * hanya membuka dan menyimpan dokumen tidak menggeser berat hasil timbang.
 *
 * Dipakai bersama HandlesWeightUnit oleh DocumentForm.
 */
trait HandlesPieceWeights
{
    /** @var array<int, ?float> */
    protected array $perPieceCache = [];

    /** @var array<int, array<string, array{kg: string, perPiece: ?float}>> */
    protected array $weightSnapshots = [];

    /** @var array<string, array{kg: string, perPiece: ?float}> */
    protected array $headerWeightSnapshot = [];

    /** @param  array<string, mixed>  $field */
    abstract protected function isWeightField(array $field): bool;

    /** @return list<array<string, mixed>> */
    abstract protected function headerFields(): array;

    /** @return list<array<string, mixed>> */
    abstract protected function lineFields(): array;

    /**
     * Nama isian bahan yang menentukan berat per lembar bagi isian berat ini, atau null bila
     * isian itu tidak terkait satu bahan.
     *
     * @param  array<string, mixed>  $field
     */
    protected function pieceMaterialKey(array $field, bool $inLine): ?string
    {
        return $inLine ? 'material_id' : null;
    }

    protected function perPieceKg(?int $materialId): ?float
    {
        if ($materialId === null || $materialId <= 0) {
            return null;
        }

        if (! array_key_exists($materialId, $this->perPieceCache)) {
            $weight = (float) Material::query()->whereKey($materialId)->value('weight_per_piece_kg');
            $this->perPieceCache[$materialId] = $weight > 0 ? $weight : null;
        }

        return $this->perPieceCache[$materialId];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     */
    protected function rowPerPieceKg(array $field, array $values, bool $inLine): ?float
    {
        $key = $this->pieceMaterialKey($field, $inLine);

        return $key === null || blank($values[$key] ?? null) || ! is_numeric($values[$key])
            ? null
            : $this->perPieceKg((int) $values[$key]);
    }

    /**
     * Satuan isian yang berlaku di baris (atau header) ini: lembar hanya bila bahannya punya
     * berat per lembar, selain itu kg.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     */
    protected function effectiveUnit(WeightUnit $mode, array $field, array $values, bool $inLine): WeightUnit
    {
        if (! $mode->isPieces()) {
            return $mode;
        }

        return $this->rowPerPieceKg($field, $values, $inLine) === null ? WeightUnit::Kg : WeightUnit::Pieces;
    }

    /**
     * Isian berat menjadi kg (teks polos). Isian lembar yang tidak diubah mengembalikan kg aslinya.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     */
    protected function inputToKgFor(string $input, WeightUnit $mode, array $field, array $values, bool $inLine): string
    {
        $input = trim($input);
        $unit = $this->effectiveUnit($mode, $field, $values, $inLine);

        if (! $unit->isPieces()) {
            return $unit->inputToKg($input);
        }

        if (! is_numeric($input)) {
            return $input;
        }

        $perPiece = (float) $this->rowPerPieceKg($field, $values, $inLine);
        $original = $values['_orig'][$field['name']] ?? null;

        if (
            is_array($original)
            && (string) ($original['in'] ?? '') === $input
            && is_numeric($original['kg'] ?? null)
            && abs((float) $original['kg'] - (float) $input * $perPiece) <= $perPiece / 2 + 0.001
        ) {
            return (string) $original['kg'];
        }

        return $this->plainKg(WeightUnit::kgFromPieces((float) $input, $perPiece));
    }

    /**
     * Berat kg (teks) menjadi isian di satuan pilihan. `$original` terisi bila hasilnya lembar.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     * @param  array{kg: string, in: string}|null  $original
     */
    protected function inputFromKgFor(string $kg, WeightUnit $mode, array $field, array $values, bool $inLine, ?array &$original = null): string
    {
        $original = null;
        $unit = $this->effectiveUnit($mode, $field, $values, $inLine);

        if (! $unit->isPieces()) {
            return $unit->inputFromKg($kg);
        }

        if (! is_numeric($kg)) {
            return $kg;
        }

        $pieces = (string) WeightUnit::piecesFromKg((float) $kg, $this->rowPerPieceKg($field, $values, $inLine));
        $original = ['kg' => $kg, 'in' => $pieces];

        return $pieces;
    }

    /**
     * Berat kg dari satu isian berat di header atau baris, memakai satuan pilihan user.
     *
     * @param  array<string, mixed>  $values
     */
    protected function weightKgOf(array $values, string $name, bool $inLine): float
    {
        $value = $values[$name] ?? null;

        if (! is_numeric($value)) {
            return 0.0;
        }

        $field = collect($inLine ? $this->lineFields() : $this->headerFields())->firstWhere('name', $name) ?? ['name' => $name];

        return (float) $this->inputToKgFor((string) $value, $this->unit(), $field, $values, $inLine);
    }

    /**
     * Pindahkan semua isian berat satu header atau baris dari satuan lama ke satuan baru tanpa
     * mengubah beratnya. `$kgOverrides` memakai kg yang sudah dihitung lebih dulu (saat bahan berganti).
     *
     * @param  array<string, mixed>  $values
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, string>  $kgOverrides
     * @return array<string, mixed>
     */
    protected function convertWeightValues(array $values, array $fields, bool $inLine, WeightUnit $from, WeightUnit $to, array $kgOverrides = []): array
    {
        foreach ($fields as $field) {
            $name = $field['name'];

            if (! $this->isWeightField($field) || ! is_string($values[$name] ?? null)) {
                continue;
            }

            if (! $from->isPieces() && ! $to->isPieces() && $kgOverrides === []) {
                $values[$name] = $from->convertInputTo($to, $values[$name]);

                continue;
            }

            $kg = $kgOverrides[$name] ?? $this->inputToKgFor($values[$name], $from, $field, $values, $inLine);

            if (! is_numeric($kg)) {
                continue;
            }

            $values[$name] = $this->inputFromKgFor($kg, $to, $field, $values, $inLine, $original);

            if ($original === null) {
                unset($values['_orig'][$name]);
            } else {
                $values['_orig'][$name] = $original;
            }

            if (isset($values['_orig']) && $values['_orig'] === []) {
                unset($values['_orig']);
            }
        }

        return $values;
    }

    /**
     * Rekam berat kg baris sebelum diubah, supaya bisa dihitung ulang bila bahan baris berganti.
     */
    public function updatingLines(mixed $value, ?string $key = null): void
    {
        if (! $this->unit()->isPieces()) {
            return;
        }

        [$index] = array_pad(explode('.', (string) $key, 2), 2, null);

        if (! ctype_digit((string) $index) || ! isset($this->lines[(int) $index])) {
            return;
        }

        $line = $this->lines[(int) $index];
        $snapshot = [];

        foreach ($this->lineFields() as $field) {
            if ($this->isWeightField($field) && is_string($line[$field['name']] ?? null) && trim($line[$field['name']]) !== '') {
                $kg = $this->inputToKgFor($line[$field['name']], $this->unit(), $field, $line, true);

                if (is_numeric($kg)) {
                    $snapshot[$field['name']] = ['kg' => $kg, 'perPiece' => $this->rowPerPieceKg($field, $line, true)];
                }
            }
        }

        $this->weightSnapshots[(int) $index] = $snapshot;
    }

    /** Rekam berat kg header sebelum diubah, untuk isian berat yang terkait bahan di header. */
    public function updatingHeader(mixed $value, ?string $key = null): void
    {
        $this->headerWeightSnapshot = [];

        if (! $this->unit()->isPieces()) {
            return;
        }

        foreach ($this->headerFields() as $field) {
            if ($this->isWeightField($field) && is_string($this->header[$field['name']] ?? null) && trim($this->header[$field['name']]) !== '') {
                $kg = $this->inputToKgFor($this->header[$field['name']], $this->unit(), $field, $this->header, false);

                if (is_numeric($kg)) {
                    $this->headerWeightSnapshot[$field['name']] = ['kg' => $kg, 'perPiece' => $this->rowPerPieceKg($field, $this->header, false)];
                }
            }
        }
    }

    protected function refreshHeaderWeightsAfterMaterialChange(): void
    {
        $snapshot = $this->headerWeightSnapshot;
        $this->headerWeightSnapshot = [];
        $overrides = [];

        foreach ($this->headerFields() as $field) {
            $name = $field['name'];

            if (isset($snapshot[$name]) && $snapshot[$name]['perPiece'] !== $this->rowPerPieceKg($field, $this->header, false)) {
                $overrides[$name] = $snapshot[$name]['kg'];
            }
        }

        if ($overrides !== []) {
            $this->header = $this->convertWeightValues($this->header, $this->headerFields(), false, $this->unit(), $this->unit(), $overrides);
        }
    }

    /**
     * Bila bahan baris berganti, isian berat tetap mewakili berat yang sama di satuan baru
     * (kg bila bahan baru tanpa rumus, lembar bila punya).
     */
    protected function refreshWeightsAfterMaterialChange(int $index): void
    {
        $snapshot = $this->weightSnapshots[$index] ?? [];
        unset($this->weightSnapshots[$index]);

        if ($snapshot === [] || ! isset($this->lines[$index])) {
            return;
        }

        $line = $this->lines[$index];
        $overrides = [];

        foreach ($this->lineFields() as $field) {
            $name = $field['name'];

            if (isset($snapshot[$name]) && $snapshot[$name]['perPiece'] !== $this->rowPerPieceKg($field, $line, true)) {
                $overrides[$name] = $snapshot[$name]['kg'];
            }
        }

        if ($overrides !== []) {
            $this->lines[$index] = $this->convertWeightValues($line, $this->lineFields(), true, $this->unit(), $this->unit(), $overrides);
            $this->clearStalePieces($index);
        }
    }

    /**
     * Kolom Lembar tersembunyi saat satuan lembar dipilih. Bila bahan baru tanpa rumus, jumlah lembar
     * dari bahan lama dikosongkan supaya tidak ikut tersimpan.
     */
    private function clearStalePieces(int $index): void
    {
        $line = $this->lines[$index];

        if (! array_key_exists('pieces', $line)) {
            return;
        }

        foreach ($this->lineFields() as $field) {
            if ($this->isWeightField($field) && $this->effectiveUnit($this->unit(), $field, $line, true)->isPieces()) {
                return;
            }
        }

        $this->lines[$index]['pieces'] = '';
    }

    /**
     * Aturan tambahan: isian berat dalam lembar harus bilangan bulat.
     *
     * @param  array<string, mixed>  $field
     */
    protected function wholePiecesRule(array $field): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field): void {
            $inLine = str_starts_with($attribute, 'lines.');
            $values = $inLine ? ($this->lines[(int) explode('.', $attribute)[1]] ?? []) : $this->header;

            if (
                $this->effectiveUnit($this->unit(), $field, $values, $inLine)->isPieces()
                && is_numeric($value)
                && (float) $value !== floor((float) $value)
            ) {
                $fail('Jumlah lembar harus bilangan bulat.');
            }
        };
    }

    /**
     * Atribut tambahan isian berat per baris: langkah dan satuan yang tampil di bawah kolom.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    protected function pieceRowAttributes(array $field, array $values, bool $inLine): array
    {
        if (! $this->unit()->isPieces() || ! $this->isWeightField($field)) {
            return [];
        }

        if ($this->effectiveUnit($this->unit(), $field, $values, $inLine)->isPieces()) {
            return ['step' => '1', 'suffix' => 'lembar'];
        }

        $key = $this->pieceMaterialKey($field, $inLine);
        $hasMaterial = $key !== null && filled($values[$key] ?? null);

        return $hasMaterial
            ? ['suffix' => 'kg. Bahan ini belum punya rumus lembar, isi dalam kg.', 'suffixWarning' => true]
            : ['suffix' => 'kg'];
    }

    private function plainKg(float $kg): string
    {
        $text = number_format(round($kg, 3), 3, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }
}
