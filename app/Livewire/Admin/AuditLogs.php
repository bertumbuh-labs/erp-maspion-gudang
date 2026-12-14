<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pengaturan → Log audit (docs 04 bagian 10): siapa mengubah apa dan kapan, untuk administrator.
 * Halaman ini hanya membaca; log audit tidak bisa diubah atau dihapus dari aplikasi.
 */
#[Layout('layouts.app')]
#[Title('Log audit')]
class AuditLogs extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    public string $userId = '';

    public string $action = '';

    public string $table = '';

    public string $recordId = '';

    public string $from = '';

    public string $to = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['userId', 'action', 'table', 'recordId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['userId', 'action', 'table', 'recordId', 'from', 'to']);
        $this->resetPage();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);

        return view('livewire.admin.audit-logs', [
            'logs' => $this->logQuery()->paginate(self::PER_PAGE),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'tables' => AuditLog::query()->distinct()->orderBy('table_name')->pluck('table_name'),
            'actionLabels' => self::ACTION_LABELS,
        ]);
    }

    /** @var array<string, string> */
    public const ACTION_LABELS = [
        'create' => 'Tambah',
        'update' => 'Ubah',
        'delete' => 'Hapus',
        'export' => 'Unduh',
        'impersonate_start' => 'Masuk sebagai user',
        'impersonate_stop' => 'Kembali ke akun sendiri',
        'lock_takeover' => 'Ambil alih kunci edit',
    ];

    /**
     * @return Builder<AuditLog>
     */
    private function logQuery(): Builder
    {
        return AuditLog::query()
            ->with(['user:id,name', 'impersonator:id,name'])
            ->when($this->userId !== '', fn (Builder $query) => $query->where('user_id', (int) $this->userId))
            ->when($this->action !== '', fn (Builder $query) => $query->where('action', $this->action))
            ->when($this->table !== '', fn (Builder $query) => $query->where('table_name', $this->table))
            ->when(ctype_digit($this->recordId), fn (Builder $query) => $query->where('record_id', (int) $this->recordId))
            ->when($this->validDate($this->from), fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($this->from)->startOfDay()))
            ->when($this->validDate($this->to), fn (Builder $query) => $query->where('created_at', '<=', Carbon::parse($this->to)->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }
}
