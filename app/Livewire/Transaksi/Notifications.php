<?php

namespace App\Livewire\Transaksi;

use App\Models\AppNotification;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Notifikasi di dalam aplikasi (docs 04 bagian 10), untuk user itu sendiri atau levelnya.
 */
#[Layout('layouts.app')]
class Notifications extends Component
{
    use WithPagination;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('dashboard.view'), 403);
    }

    public function markRead(int $id): void
    {
        $this->visibleToUser()->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function markAllRead(): void
    {
        $count = $this->visibleToUser()->whereNull('read_at')->update(['read_at' => now()]);

        $this->dispatch('toast', message: $count > 0 ? 'Semua notifikasi ditandai sudah dibaca.' : 'Tidak ada notifikasi baru.');
    }

    public function render()
    {
        return view('livewire.transaksi.notifications', [
            'notifications' => $this->visibleToUser()->orderByRaw('read_at IS NOT NULL')->orderByDesc('created_at')->paginate(20),
        ])->title('Notifikasi');
    }

    /**
     * @return Builder<AppNotification>
     */
    private function visibleToUser(): Builder
    {
        $user = auth()->user();

        return AppNotification::query()->where(fn (Builder $query) => $query
            ->where('user_id', $user->id)
            ->orWhereIn('role', $user->getRoleNames()->all()));
    }
}
