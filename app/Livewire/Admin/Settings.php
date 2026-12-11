<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pengaturan → Pengaturan umum: identitas di kop dokumen, tampilan kolom order, dan angka perhitungan
 * (tabel `app_settings`, daftar kunci di `Setting::CATALOG`). Hanya administrator. Setiap perubahan masuk log audit.
 */
#[Layout('layouts.app')]
#[Title('Pengaturan')]
class Settings extends Component
{
    /** @var array<string, string|bool> nilai isian per kunci pengaturan */
    public array $values = [];

    public function mount(): void
    {
        $this->authorizeManage();
        $this->load();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $rules = [];

        foreach ($this->definitions() as $key => $definition) {
            $rules['values.'.$key] = $definition['rules'];
        }

        $this->validate($rules, [], array_map(fn (array $definition): string => mb_strtolower($definition['label']), $this->labelsByAttribute()));

        $changes = DB::transaction(function (): array {
            $old = [];
            $new = [];

            foreach ($this->definitions() as $key => $definition) {
                $stored = Setting::value($key, $definition['default']);
                $submitted = $this->normalize($definition['type'], $this->values[$key] ?? '');

                if ($submitted === $stored) {
                    continue;
                }

                Setting::put($key, $submitted, auth()->id());
                $old[$key] = $stored;
                $new[$key] = $submitted;
            }

            if ($new !== []) {
                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'update',
                    'table_name' => 'app_settings',
                    'record_id' => null,
                    'old_values' => $old,
                    'new_values' => $new,
                    'ip' => request()->ip(),
                ]);
            }

            return $new;
        });

        $this->load();
        $this->dispatch('toast', message: $changes === [] ? 'Tidak ada perubahan.' : count($changes).' pengaturan disimpan.', kind: $changes === [] ? 'info' : 'success');
    }

    public function render()
    {
        $this->authorizeManage();

        return view('livewire.admin.settings', ['catalog' => Setting::CATALOG]);
    }

    private function load(): void
    {
        $this->values = [];

        foreach ($this->definitions() as $key => $definition) {
            $value = Setting::value($key, $definition['default']);
            $this->values[$key] = $definition['type'] === 'boolean' ? $value === '1' : $value;
        }
    }

    /** Angka disimpan tanpa nol di belakang (1.50 menjadi 1.5), boolean sebagai 1 atau 0. */
    private function normalize(string $type, string|bool $value): string
    {
        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'number' => (string) (float) $value,
            default => trim((string) $value),
        };
    }

    /** @return array<string, array{label: string, type: string, hint: string, rules: list<string>, default: string}> */
    private function definitions(): array
    {
        return array_merge(...array_values(Setting::CATALOG));
    }

    /** @return array<string, array{label: string}> */
    private function labelsByAttribute(): array
    {
        $labels = [];

        foreach ($this->definitions() as $key => $definition) {
            $labels['values.'.$key] = $definition;
        }

        return $labels;
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);
    }
}
