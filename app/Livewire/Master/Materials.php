<?php

namespace App\Livewire\Master;

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Enums\MovementClass;
use App\Livewire\Concerns\HoldsEditLock;
use App\Models\Alloy;
use App\Models\Coating;
use App\Models\Material;
use App\Models\Temper;
use App\Models\Warehouse;
use App\Support\MaterialSpec;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Bahan baku')]
class Materials extends Component
{
    use HoldsEditLock;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    #[Url]
    public string $formFilter = '';

    #[Url]
    public string $alloyFilter = '';

    #[Url]
    public string $temperFilter = '';

    #[Url]
    public string $coatingFilter = '';

    #[Url]
    public string $thicknessFilter = '';

    #[Url]
    public string $warehouseFilter = '';

    #[Url]
    public string $classFilter = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $form = 'circle';

    public string $cast_type = '';

    public ?int $coating_id = null;

    public ?int $alloy_id = null;

    public ?int $temper_id = null;

    public string $thickness_mm = '';

    public string $diameter_mm = '';

    public string $width_mm = '';

    public string $length_mm = '';

    public bool $weight_override = false;

    public string $weight_per_piece_kg = '';

    public string $legacy_codes = '';

    public string $notes = '';

    public function create(): void
    {
        $this->authorizeAbility('master.create');

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAbility('master.update');

        $material = Material::findOrFail($id);

        $this->releaseEditLock();

        if (! $this->startEditing($material)) {
            return;
        }

        $this->resetForm();
        $this->editingId = $material->id;
        $this->form = $material->form->value;
        $this->cast_type = $material->cast_type?->value ?? '';
        $this->coating_id = $material->coating_id;
        $this->alloy_id = $material->alloy_id;
        $this->temper_id = $material->temper_id;
        $this->thickness_mm = (string) $material->thickness_mm;
        $this->diameter_mm = $this->plain($material->diameter_mm);
        $this->width_mm = $this->plain($material->width_mm);
        $this->length_mm = $this->plain($material->length_mm);
        $this->weight_override = $material->weight_override;
        $this->weight_per_piece_kg = $material->weight_override ? (string) $material->weight_per_piece_kg : '';
        $this->legacy_codes = (string) $material->legacy_codes;
        $this->notes = (string) $material->notes;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeAbility($this->editingId ? 'master.update' : 'master.create');

        if ($this->editingId && ! $this->holdsEditLockOrClose()) {
            return;
        }

        $formType = MaterialForm::from($this->form);

        $validated = $this->validate([
            'form' => ['required', 'in:'.implode(',', array_column(MaterialForm::cases(), 'value'))],
            'cast_type' => [$this->mustChooseCastType() ? 'required' : 'nullable', 'in:CC,DC'],
            'coating_id' => ['required', Rule::exists('md_coatings', 'id')->whereNull('deleted_at')],
            'alloy_id' => ['required', 'exists:md_alloys,id'],
            'temper_id' => ['required', 'exists:md_tempers,id'],
            'thickness_mm' => ['required', 'numeric', 'gt:0', 'max:999.99'],
            'diameter_mm' => [$formType->usesDiameter() ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:99999'],
            'width_mm' => [$formType->usesWidth() ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:99999'],
            'length_mm' => [$formType->usesLength() ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:99999'],
            'weight_per_piece_kg' => [$this->weight_override ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:999999'],
            'legacy_codes' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'cast_type' => 'jenis cor', 'coating_id' => 'coating', 'thickness_mm' => 'tebal', 'diameter_mm' => 'diameter', 'width_mm' => 'lebar',
            'length_mm' => 'panjang', 'weight_per_piece_kg' => 'berat per lembar', 'legacy_codes' => 'kode lama gudang',
        ]);

        $data = [
            'form' => $formType,
            'cast_type' => ($validated['cast_type'] ?? '') === '' ? null : CastType::from($validated['cast_type']),
            'coating_id' => (int) $validated['coating_id'],
            'alloy_id' => (int) $validated['alloy_id'],
            'temper_id' => (int) $validated['temper_id'],
            'thickness_mm' => $validated['thickness_mm'],
            'diameter_mm' => $formType->usesDiameter() ? $validated['diameter_mm'] : null,
            'width_mm' => $formType->usesWidth() ? $validated['width_mm'] : null,
            'length_mm' => $formType->usesLength() ? $validated['length_mm'] : null,
            'weight_override' => $this->weight_override,
            'legacy_codes' => ($validated['legacy_codes'] ?? '') === '' ? null : $validated['legacy_codes'],
            'notes' => ($validated['notes'] ?? '') === '' ? null : $validated['notes'],
        ];

        if ($this->weight_override) {
            $data['weight_per_piece_kg'] = $validated['weight_per_piece_kg'];
        }

        if ($duplicate = Material::findDuplicate($data, $this->editingId)) {
            $this->addError('duplicate', "Bahan ini sudah ada: {$duplicate->display_name} ({$duplicate->code}).");

            return;
        }

        if ($twin = Material::findUntypedTwin($data, $this->editingId)) {
            $this->addError('duplicate', "Sudah ada bahan yang sama tanpa jenis cor: {$twin->display_name} ({$twin->code}). Isi jenis cornya di bahan itu, jangan buat bahan baru.");

            return;
        }

        if ($this->editingId) {
            Material::findOrFail($this->editingId)->update($data);
        } else {
            Material::create($data);
        }

        $this->closeDialog();
        $this->dispatch('toast', message: 'Bahan disimpan.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeAbility('master.update');

        $material = Material::findOrFail($id);

        if ($this->rejectIfLockedByOthers($material)) {
            return;
        }

        $material->update(['is_active' => ! $material->is_active]);

        $this->dispatch('toast', message: $material->is_active ? 'Diaktifkan.' : 'Dinonaktifkan.');
    }

    /**
     * Dipanggil setelah pengguna menyetujui dialog konfirmasi di browser.
     */
    public function delete(int $id): void
    {
        $this->authorizeAbility('master.delete');

        $material = Material::findOrFail($id);

        if ($this->rejectIfLockedByOthers($material)) {
            return;
        }

        if ($material->isInUse()) {
            $this->dispatch('toast', message: 'Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja.', kind: 'error');

            return;
        }

        $material->delete();
        $this->dispatch('toast', message: 'Bahan dihapus.');
    }

    public function closeDialog(): void
    {
        $this->releaseEditLock();
        $this->showForm = false;
        $this->resetValidation();
    }

    public function export(): StreamedResponse
    {
        $this->authorizeAbility('master.view');

        $rows = $this->materials();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode', 'Nama', 'Bentuk', 'Jenis cor', 'Coating', 'Alloy', 'Temper', 'Kode lama gudang', 'Tebal (mm)', 'Diameter (mm)', 'Lebar (mm)', 'Panjang (mm)', 'Berat per lembar (kg)', 'Aktif'], ';');

            foreach ($rows as $material) {
                fputcsv($out, [
                    $material->code, $material->display_name, $material->form->label(), $material->cast_type?->value,
                    $material->coating->name, $material->alloy->code, $material->temper->code, $material->legacy_codes, $material->thickness_mm,
                    $material->diameter_mm, $material->width_mm, $material->length_mm,
                    $material->weight_per_piece_kg, $material->is_active ? 'ya' : 'tidak',
                ], ';');
            }

            fclose($out);
        }, 'bahan-baku-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Jenis cor wajib dipilih untuk bahan baru. Bahan lama yang jenis cornya masih kosong
     * boleh tetap kosong sampai jenisnya diketahui.
     */
    private function mustChooseCastType(): bool
    {
        if (! $this->editingId) {
            return true;
        }

        return Material::whereKey($this->editingId)->whereNotNull('cast_type')->exists();
    }

    /**
     * Pratinjau kode, nama, dan berat sebelum disimpan.
     *
     * @return array{code: string, name: string, weight: ?float}|null
     */
    #[Computed]
    public function preview(): ?array
    {
        $formType = MaterialForm::tryFrom($this->form);
        $alloy = $this->alloy_id ? Alloy::find($this->alloy_id) : null;
        $temper = $this->temper_id ? Temper::find($this->temper_id) : null;
        $coating = $this->coating_id ? Coating::find($this->coating_id) : null;

        if (! $formType || ! $alloy || ! $temper || ! is_numeric($this->thickness_mm) || (float) $this->thickness_mm <= 0) {
            return null;
        }

        $thickness = (float) $this->thickness_mm;
        $diameter = is_numeric($this->diameter_mm) && $formType->usesDiameter() ? (float) $this->diameter_mm : null;
        $width = is_numeric($this->width_mm) && $formType->usesWidth() ? (float) $this->width_mm : null;
        $length = is_numeric($this->length_mm) && $formType->usesLength() ? (float) $this->length_mm : null;

        if (($formType->usesDiameter() && $diameter === null)
            || ($formType->usesWidth() && $width === null)
            || ($formType->usesLength() && $length === null)) {
            return null;
        }

        return [
            'code' => MaterialSpec::code($formType, $alloy->code, $temper->code, $thickness, $diameter, $width, $length, CastType::tryFrom($this->cast_type), $coating),
            'name' => MaterialSpec::displayName($formType, $alloy->code, $temper->code, $thickness, $diameter, $width, $length, CastType::tryFrom($this->cast_type), $coating),
            'weight' => MaterialSpec::weightPerPiece($formType, (float) $alloy->density, $thickness, $diameter, $width, $length),
        ];
    }

    public function render()
    {
        $this->authorizeAbility('master.view');

        return view('livewire.master.materials', [
            'materials' => $this->materials(),
            'forms' => MaterialForm::cases(),
            'casts' => CastType::cases(),
            'castTypeRequired' => $this->mustChooseCastType(),
            'coatings' => Coating::active()->orderByDesc('is_plain')->orderBy('name')->get(),
            'alloys' => Alloy::active()->orderBy('code')->get(),
            'tempers' => Temper::active()->orderBy('code')->get(),
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
            'classes' => MovementClass::cases(),
            'formType' => MaterialForm::tryFrom($this->form) ?? MaterialForm::Circle,
        ]);
    }

    /**
     * @return Collection<int, Material>
     */
    private function materials()
    {
        return Material::query()
            ->with(['alloy', 'temper', 'coating'])
            ->when($this->status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when(trim($this->search) !== '', function (Builder $q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn (Builder $inner) => $inner->where('code', 'ilike', $term)
                    ->orWhere('display_name', 'ilike', $term)
                    ->orWhere('legacy_codes', 'ilike', $term));
            })
            ->when($this->formFilter !== '', fn (Builder $q) => $q->where('form', $this->formFilter))
            ->when($this->alloyFilter !== '', fn (Builder $q) => $q->where('alloy_id', $this->alloyFilter))
            ->when($this->temperFilter !== '', fn (Builder $q) => $q->where('temper_id', $this->temperFilter))
            ->when($this->coatingFilter !== '', fn (Builder $q) => $q->where('coating_id', $this->coatingFilter))
            ->when(is_numeric($this->thicknessFilter), fn (Builder $q) => $q->where('thickness_mm', $this->thicknessFilter))
            ->when($this->warehouseFilter !== '' || $this->classFilter !== '', function (Builder $q) {
                $q->whereHas('stockParams', function (Builder $params) {
                    $params->when($this->warehouseFilter !== '', fn (Builder $p) => $p->where('warehouse_id', $this->warehouseFilter))
                        ->when($this->classFilter !== '', fn (Builder $p) => $p->where('movement_class', $this->classFilter));
                });
            })
            ->orderBy('form')->orderBy('alloy_id')->orderBy('thickness_mm')->orderBy('diameter_mm')->orderBy('width_mm')
            ->get();
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'form', 'cast_type', 'coating_id', 'alloy_id', 'temper_id', 'thickness_mm', 'diameter_mm',
            'width_mm', 'length_mm', 'weight_override', 'weight_per_piece_kg', 'legacy_codes', 'notes',
        ]);
        $this->coating_id = Coating::plainId();
        $this->resetValidation();
    }

    private function plain(mixed $value): string
    {
        return $value === null ? '' : rtrim(rtrim((string) $value, '0'), '.');
    }

    private function authorizeAbility(string $ability): void
    {
        abort_unless(auth()->user()?->can($ability), 403);
    }
}
