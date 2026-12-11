<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\McpLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Passport\Passport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pengaturan → Akses Claude (docs 06 bagian 3 dan 7): siapa yang boleh memakai konektor Claude,
 * sesi yang sedang tersambung, dan log panggilan tool.
 */
#[Layout('layouts.app')]
#[Title('Akses Claude')]
class ClaudeAccess extends Component
{
    use WithPagination;

    private const PERMISSION = 'mcp.use';

    private const LOG_PER_PAGE = 20;

    public string $logUser = '';

    public string $logStatus = '';

    public function grant(int $id): void
    {
        $this->authorizeManage();

        $user = User::findOrFail($id);

        if (! $user->is_active) {
            $this->toastError("{$user->name} nonaktif. Aktifkan dulu di Kelola user.");

            return;
        }

        if ($user->can(self::PERMISSION)) {
            $this->toastError("{$user->name} sudah punya akses Claude.");

            return;
        }

        $user->givePermissionTo(self::PERMISSION);
        AuditLog::record('update', $user, ['akses_claude' => false], ['akses_claude' => true]);

        $this->dispatch('toast', message: "{$user->name} sekarang bisa memakai Claude.");
    }

    /**
     * Mencabut izin dan memutus semua sesi Claude user itu sekaligus.
     */
    public function revokeAccess(int $id): void
    {
        $this->authorizeManage();

        $user = User::findOrFail($id);

        if ($user->hasMcpAccessViaRole()) {
            $this->toastError("Akses {$user->name} berasal dari levelnya (administrator), jadi tidak bisa dicabut di sini. Putuskan sesinya saja.");

            return;
        }

        $user->revokePermissionTo(self::PERMISSION);
        AuditLog::record('update', $user, ['akses_claude' => true], ['akses_claude' => false]);
        $revoked = $this->revokeSessionsOf($user);

        $this->dispatch('toast', message: "Akses Claude {$user->name} dicabut ({$revoked} sesi diputus).");
    }

    /**
     * Memutus sesi Claude yang aktif tanpa mengubah izin: user harus menyambungkan ulang dan login lagi.
     */
    public function revokeSessions(int $id): void
    {
        $this->authorizeManage();

        $user = User::findOrFail($id);
        $revoked = $this->revokeSessionsOf($user);

        $this->dispatch('toast', message: $revoked === 0
            ? "{$user->name} tidak punya sesi Claude yang aktif."
            : "{$revoked} sesi Claude {$user->name} diputus.");
    }

    public function updatedLogUser(): void
    {
        $this->resetPage();
    }

    public function updatedLogStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $this->authorizeManage();

        $users = User::with(['roles.permissions', 'permissions'])->orderBy('name')->get();

        return view('livewire.admin.claude-access', [
            'users' => $users,
            'sessions' => $this->activeSessions(),
            'usage' => $this->usageByUser(),
            'logs' => $this->logQuery()->paginate(self::LOG_PER_PAGE),
            'statuses' => [
                McpLog::STATUS_OK => 'Berhasil',
                McpLog::STATUS_ERROR => 'Gagal',
                McpLog::STATUS_DENIED => 'Ditolak',
            ],
        ]);
    }

    /**
     * @return Collection<int, object{user_id: int, total: int, since: string}>
     */
    private function activeSessions()
    {
        return Passport::token()->newQuery()
            ->where('revoked', false)
            ->where('expires_at', '>', now())
            ->selectRaw('user_id, COUNT(*) AS total, MIN(created_at) AS since')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');
    }

    /**
     * @return Collection<int, object{user_id: int, calls_30d: int, last_call_at: string}>
     */
    private function usageByUser()
    {
        return McpLog::query()
            ->whereNotNull('user_id')
            ->where('status', McpLog::STATUS_OK)
            ->selectRaw('user_id, COUNT(*) FILTER (WHERE created_at >= ?) AS calls_30d, MAX(created_at) AS last_call_at', [now()->subDays(30)])
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');
    }

    /**
     * @return Builder<McpLog>
     */
    private function logQuery(): Builder
    {
        return McpLog::query()
            ->with('user:id,name')
            ->when($this->logUser !== '', fn (Builder $query) => $query->where('user_id', (int) $this->logUser))
            ->when($this->logStatus !== '', fn (Builder $query) => $query->where('status', $this->logStatus))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function revokeSessionsOf(User $user): int
    {
        $tokens = $user->tokens()->where('revoked', false)->get();

        $tokens->each->revoke();

        return $tokens->count();
    }

    private function toastError(string $message): void
    {
        $this->dispatch('toast', message: $message, kind: 'error');
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('mcp.manage'), 403);
    }
}
