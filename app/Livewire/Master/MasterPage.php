<?php

namespace App\Livewire\Master;

use App\Livewire\Concerns\HoldsEditLock;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman master data bergaya daftar + dialog tambah/edit (docs 03 bagian 5).
 * Setiap master cukup mendefinisikan model, kolom daftar, dan field form.
 *
 * Field form: name, label, type (text|number|select|textarea|tags|checkboxes), rules, options, hint,
 * uppercase, step. Field `virtual` bukan kolom model: nilainya dibaca lewat virtualValue() dan
 * disimpan lewat afterSave(). Nilai form disimpan di array `$form`.
 */
abstract class MasterPage extends Component
{
    use HoldsEditLock;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function pageTitle(): string;

    /** Kata benda tunggal untuk tombol dan pesan, misalnya "gudang". */
    abstract protected function singular(): string;

    /**
     * @return list<array{name: string, label: string, type?: string, rules?: list<mixed>, options?: array<int|string, string>, hint?: string, uppercase?: bool, step?: string}>
     */
    abstract protected function fields(): array;

    /**
     * @return list<array{label: string, value: Closure(Model): mixed, numeric?: bool}>
     */
    abstract protected function columns(): array;

    /** @return list<string> */
    protected function searchColumns(): array
    {
        return ['code', 'name'];
    }

    /**
     * Kondisi pencarian tambahan (misalnya lewat relasi), digabung dengan OR bersama kolom pencarian.
     *
     * @param  Builder<Model>  $query
     */
    protected function extendSearch(Builder $query, string $term): void {}

    /** @return list<string> */
    protected function relations(): array
    {
        return [];
    }

    protected function orderColumn(): string
    {
        return 'code';
    }

    /** Nama view tambahan untuk tombol aksi per baris, bila ada. */
    protected function rowActionsView(): ?string
    {
        return null;
    }

    /**
     * Ubah isi form sebelum divalidasi dan disimpan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareForSave(array $data): array
    {
        return $data;
    }

    /**
     * Nilai awal field virtual saat dialog edit dibuka.
     *
     * @param  array<string, mixed>  $field
     */
    protected function virtualValue(Model $model, array $field): mixed
    {
        return [];
    }

    /**
     * Simpan field virtual setelah model tersimpan.
     *
     * @param  array<string, mixed>  $virtual
     */
    protected function afterSave(Model $model, array $virtual): void {}

    public function create(): void
    {
        $this->authorizeAbility('master.create');

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAbility('master.update');

        $model = $this->newQuery()->findOrFail($id);

        $this->releaseEditLock();

        if (! $this->startEditing($model)) {
            return;
        }

        $this->resetForm();
        $this->editingId = $model->getKey();

        foreach ($this->fields() as $field) {
            if (! empty($field['virtual'])) {
                $this->form[$field['name']] = $this->virtualValue($model, $field);

                continue;
            }

            $value = $model->{$field['name']};
            $value = $value instanceof \BackedEnum ? $value->value : $value;

            $this->form[$field['name']] = ($field['type'] ?? 'text') === 'tags'
                ? implode(', ', (array) $value)
                : ($value === null ? '' : (string) $value);
        }

        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeAbility($this->editingId ? 'master.update' : 'master.create');

        if ($this->editingId && ! $this->holdsEditLockOrClose()) {
            return;
        }

        $this->normalizeForm();

        $rules = [];
        $attributes = [];

        foreach ($this->fields() as $field) {
            $rules["form.{$field['name']}"] = $field['rules'] ?? ['nullable'];
            $attributes["form.{$field['name']}"] = strtolower($field['label']);
        }

        $this->validate($rules, [], $attributes);

        $data = [];
        $virtual = [];

        foreach ($this->fields() as $field) {
            $value = $this->form[$field['name']] ?? null;

            if (! empty($field['virtual'])) {
                $virtual[$field['name']] = array_values((array) $value);

                continue;
            }

            $data[$field['name']] = match ($field['type'] ?? 'text') {
                'tags' => collect(explode(',', (string) $value))->map(fn ($tag) => trim($tag))->filter()->values()->all(),
                default => $value === '' ? null : $value,
            };
        }

        $data = $this->prepareForSave($data);

        if ($this->editingId) {
            $model = $this->newQuery()->findOrFail($this->editingId);
            $model->update($data);
        } else {
            $model = $this->modelClass()::create($data);
        }

        $this->afterSave($model, $virtual);

        $this->closeDialog();
        $this->dispatch('toast', message: ucfirst($this->singular()).' disimpan.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeAbility('master.update');

        $model = $this->newQuery()->findOrFail($id);

        if ($this->rejectIfLockedByOthers($model)) {
            return;
        }

        $model->update(['is_active' => ! $model->is_active]);

        $this->dispatch('toast', message: $model->is_active ? 'Diaktifkan.' : 'Dinonaktifkan.');
    }

    /**
     * Dipanggil setelah pengguna menyetujui dialog konfirmasi di browser.
     * Master yang sudah dipakai tidak boleh dihapus, hanya dinonaktifkan.
     */
    public function delete(int $id): void
    {
        $this->authorizeAbility('master.delete');

        $model = $this->newQuery()->findOrFail($id);

        if ($this->rejectIfLockedByOthers($model)) {
            return;
        }

        if ($model->isInUse()) {
            $this->dispatch('toast', message: 'Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja.', kind: 'error');

            return;
        }

        $model->delete();
        $this->dispatch('toast', message: ucfirst($this->singular()).' dihapus.');
    }

    public function closeDialog(): void
    {
        $this->releaseEditLock();
        $this->showForm = false;
        $this->resetValidation();
    }

    /**
     * Unduh daftar sebagai CSV, bisa dibuka langsung di Excel.
     */
    public function export(): StreamedResponse
    {
        $this->authorizeAbility('master.view');

        $columns = $this->columns();
        $rows = $this->listQuery()->get();

        return response()->streamDownload(function () use ($columns, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($columns, 'label'), ';');

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($column) => strip_tags((string) $column['value']($row)), $columns), ';');
            }

            fclose($out);
        }, str($this->pageTitle())->slug()->append('-'.now()->format('Ymd').'.csv')->toString(), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render()
    {
        $this->authorizeAbility('master.view');

        return view('livewire.master.page', [
            'title' => $this->pageTitle(),
            'singular' => $this->singular(),
            'fields' => $this->resolvedFields(),
            'columns' => $this->columns(),
            'rows' => $this->listQuery()->get(),
            'rowActionsView' => $this->rowActionsView(),
        ])->title($this->pageTitle());
    }

    /**
     * @return Builder<Model>
     */
    protected function newQuery(): Builder
    {
        return $this->modelClass()::query();
    }

    /**
     * @return Builder<Model>
     */
    protected function listQuery(): Builder
    {
        return $this->newQuery()
            ->with($this->relations())
            ->when($this->status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when(trim($this->search) !== '', function (Builder $query) {
                $term = '%'.trim($this->search).'%';

                $query->where(function (Builder $inner) use ($term) {
                    foreach ($this->searchColumns() as $column) {
                        $inner->orWhere($column, 'ilike', $term);
                    }

                    $this->extendSearch($inner, trim($this->search));
                });
            })
            ->orderBy($this->orderColumn());
    }

    /**
     * Aturan unik kode yang mengabaikan baris terhapus dan baris yang sedang diedit.
     *
     * @return list<mixed>
     */
    protected function uniqueCodeRules(int $max, string $column = 'code'): array
    {
        $table = (new ($this->modelClass()))->getTable();

        return [
            'required', 'string', "max:{$max}",
            Rule::unique($table, $column)->ignore($this->editingId)->whereNull('deleted_at'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolvedFields(): array
    {
        return $this->fields();
    }

    protected function resetForm(): void
    {
        $this->reset(['editingId', 'form']);

        foreach ($this->fields() as $field) {
            $this->form[$field['name']] = $field['default'] ?? (($field['type'] ?? 'text') === 'checkboxes' ? [] : '');
        }

        $this->resetValidation();
    }

    private function normalizeForm(): void
    {
        foreach ($this->fields() as $field) {
            $value = $this->form[$field['name']] ?? '';

            if (is_string($value)) {
                $value = trim($value);

                if (! empty($field['uppercase'])) {
                    $value = mb_strtoupper($value);
                }

                $this->form[$field['name']] = $value;
            }
        }
    }

    private function authorizeAbility(string $ability): void
    {
        abort_unless(auth()->user()?->can($ability), 403);
    }
}
