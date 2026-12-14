<?php

namespace App\Livewire\Concerns;

use App\Models\EditLock;
use App\Services\EditLocks;
use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Kunci edit untuk halaman yang mengedit satu record: dokumen transaksi atau dialog edit master.
 * Komponen memanggil acquireEditLock() saat mulai mengedit, mengirim denyut lewat keepEditLock()
 * (dipanggil wire:poll), dan releaseEditLock() saat selesai. Server memeriksa kunci pada setiap
 * simpan; tampilan yang dinonaktifkan hanya kemudahan, bukan pengaman.
 */
trait HoldsEditLock
{
    /** Token acak halaman ini. Rahasia pemegang kunci, tidak bisa diubah dari browser. */
    #[Locked]
    public string $editLockToken = '';

    /** Tabel dan id record yang sedang dikunci halaman ini, null bila tidak ada. */
    #[Locked]
    public ?string $editLockTable = null;

    #[Locked]
    public ?int $editLockId = null;

    protected function editLocks(): EditLocks
    {
        return app(EditLocks::class);
    }

    /**
     * Ambil kunci record. Mengembalikan null bila berhasil, atau kunci pemegang lain bila ditolak.
     */
    protected function acquireEditLock(Model $model): ?EditLock
    {
        if ($this->editLockToken === '') {
            $this->editLockToken = Str::random(40);
        }

        $blocker = $this->editLocks()->acquire($model, auth()->user(), $this->editLockToken);

        if ($blocker === null) {
            $this->editLockTable = $model->getTable();
            $this->editLockId = (int) $model->getKey();
        }

        return $blocker;
    }

    /**
     * Mulai mengedit record dari dialog. False (dengan pemberitahuan) bila sedang diedit orang lain.
     */
    protected function startEditing(Model $model): bool
    {
        $blocker = $this->acquireEditLock($model);

        if ($blocker === null) {
            return true;
        }

        $this->dispatch('toast', message: $this->blockedMessage($blocker), kind: 'error');

        return false;
    }

    protected function blockedMessage(EditLock $blocker): string
    {
        return "Sedang diedit oleh {$blocker->user->name} sejak {$blocker->acquired_at->format('H:i')}. Tunggu sampai selesai, atau hubungi dia. Administrator dan Super User bisa melepas kunci dari menu Kunci edit.";
    }

    /**
     * Pasangan [tabel, id] record yang kuncinya dipegang halaman ini, atau null.
     *
     * @return array{0: string, 1: int}|null
     */
    protected function lockedTarget(): ?array
    {
        return $this->editLockTable === null || $this->editLockId === null
            ? null
            : [$this->editLockTable, $this->editLockId];
    }

    protected function holdsEditLock(): bool
    {
        $target = $this->lockedTarget();

        return $target !== null && $this->editLocks()->holds($target, $this->editLockToken);
    }

    /**
     * Pastikan halaman ini masih memegang kunci, sekaligus memperpanjangnya. Dipanggil sebelum
     * menyimpan atau menghapus. Dilempar sebagai StockException supaya tampil sebagai toast.
     */
    protected function assertHoldsEditLock(): void
    {
        $target = $this->lockedTarget();

        if ($target !== null && $this->editLocks()->renew($target, $this->editLockToken)) {
            return;
        }

        $blocker = $target === null ? null : $this->editLocks()->blockerFor($target, $this->editLockToken);

        throw new StockException($blocker === null
            ? 'Kunci edit Anda sudah lepas karena halaman tidak aktif. Buka ulang halaman ini untuk mengedit lagi.'
            : "Sedang diedit oleh {$blocker->user->name}. Perubahan Anda tidak disimpan.");
    }

    /**
     * Tolak aksi pada record yang sedang diedit orang lain (misalnya nonaktifkan atau hapus dari daftar).
     */
    protected function assertNotLockedByOthers(Model $model): void
    {
        $blocker = $this->editLocks()->blockerFor($model, $this->editLockToken);

        if ($blocker !== null) {
            throw new StockException($this->blockedMessage($blocker));
        }
    }

    /**
     * Denyut dari wire:poll. Memperpanjang kunci; bila sudah lepas, memanggil editLockLost().
     */
    public function keepEditLock(): void
    {
        $target = $this->lockedTarget();

        if ($target === null) {
            $this->skipRender();

            return;
        }

        if ($this->editLocks()->renew($target, $this->editLockToken)) {
            $this->skipRender();

            return;
        }

        $this->editLockLost();
    }

    /**
     * Dipanggil saat kunci yang tadinya dipegang ternyata sudah lepas. Bawaan untuk komponen dialog:
     * dialog edit ditutup. Halaman dokumen menimpa keepEditLock() sendiri.
     */
    protected function editLockLost(): void
    {
        $this->editLockTable = null;
        $this->editLockId = null;
        $this->dispatch('toast', message: 'Kunci edit Anda sudah lepas karena halaman tidak aktif. Dialog ditutup, buka lagi untuk mengedit.', kind: 'error');

        if (method_exists($this, 'closeDialog')) {
            $this->closeDialog();
        }
    }

    /**
     * Untuk save() dialog edit: False (dengan pemberitahuan, dialog ditutup) bila kunci sudah bukan milik halaman ini.
     */
    protected function holdsEditLockOrClose(): bool
    {
        try {
            $this->assertHoldsEditLock();

            return true;
        } catch (StockException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), kind: 'error');
            $this->editLockTable = null;
            $this->editLockId = null;

            if (method_exists($this, 'closeDialog')) {
                $this->closeDialog();
            }

            return false;
        }
    }

    /**
     * Untuk aksi di daftar (nonaktifkan, hapus): True (dengan pemberitahuan) bila record sedang diedit orang lain.
     */
    protected function rejectIfLockedByOthers(Model $model): bool
    {
        $blocker = $this->editLocks()->blockerFor($model, $this->editLockToken);

        if ($blocker === null) {
            return false;
        }

        $this->dispatch('toast', message: $this->blockedMessage($blocker), kind: 'error');

        return true;
    }

    protected function releaseEditLock(): void
    {
        $target = $this->lockedTarget();

        if ($target !== null) {
            $this->editLocks()->release($target, $this->editLockToken);
        }

        $this->editLockTable = null;
        $this->editLockId = null;
    }
}
