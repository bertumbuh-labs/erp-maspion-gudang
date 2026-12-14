<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\EditLock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kunci edit per record (dokumen atau master): satu orang mengedit, yang lain hanya melihat.
 *
 * Pemegang kunci diidentifikasi oleh token acak per halaman yang terbuka. Selama halamannya terbuka,
 * denyut tiap 30 detik memperpanjang kunci. Bila denyut berhenti lebih dari TTL_SECONDS (tab mati,
 * koneksi putus), orang lain boleh mengambil alih. Tab yang masih terbuka tanpa aktivitas tetap
 * memegang kunci, sesuai aturan: pelepasan manual lewat Administrator atau Super User.
 *
 * User yang sama boleh mengambil kunci miliknya sendiri dari halaman lain (misalnya setelah memuat
 * ulang), supaya tidak terkunci oleh dirinya sendiri.
 */
class EditLocks
{
    /** Detik tanpa denyut sebelum kunci boleh diambil orang lain. */
    public const TTL_SECONDS = 120;

    /**
     * Ambil kunci untuk record. Mengembalikan null bila berhasil, atau kunci pemegang lain bila ditolak.
     */
    public function acquire(Model $model, User $user, string $token): ?EditLock
    {
        return DB::transaction(function () use ($model, $user, $token): ?EditLock {
            $now = now();
            $key = $this->key($model);

            EditLock::query()->insertOrIgnore([
                ...$key, 'user_id' => $user->getKey(), 'token' => $token, 'acquired_at' => $now, 'heartbeat_at' => $now,
            ]);

            $lock = EditLock::query()->where($key)->lockForUpdate()->firstOrFail();

            if ($lock->token === $token) {
                $lock->update(['heartbeat_at' => $now]);

                return null;
            }

            if ($lock->user_id === $user->getKey() || ! $lock->isFresh()) {
                $lock->update(['user_id' => $user->getKey(), 'token' => $token, 'acquired_at' => $now, 'heartbeat_at' => $now]);

                return null;
            }

            return $lock->load('user');
        });
    }

    /**
     * Perpanjang kunci. False bila kunci sudah bukan milik token ini (diambil orang lain atau dilepas).
     */
    public function renew(Model|array $model, string $token): bool
    {
        return EditLock::query()->where($this->key($model))->where('token', $token)->update(['heartbeat_at' => now()]) === 1;
    }

    /**
     * Apakah token ini masih pemegang kunci. Hanya membaca, tidak memperpanjang.
     */
    public function holds(Model|array $model, string $token): bool
    {
        return $token !== '' && EditLock::query()->where($this->key($model))->where('token', $token)->exists();
    }

    /**
     * Pemegang kunci yang masih aktif selain token ini, atau null bila record bebas.
     */
    public function blockerFor(Model|array $model, string $token = ''): ?EditLock
    {
        $lock = EditLock::query()->with('user')->where($this->key($model))->first();

        return $lock !== null && $lock->token !== $token && $lock->isFresh() ? $lock : null;
    }

    public function release(Model|array $model, string $token): void
    {
        EditLock::query()->where($this->key($model))->where('token', $token)->delete();
    }

    /**
     * Lepas semua kunci milik halaman ini, dipanggil browser saat halaman ditutup.
     */
    public function releaseAllForToken(string $token, User $user): void
    {
        if ($token !== '') {
            EditLock::query()->where('token', $token)->where('user_id', $user->getKey())->delete();
        }
    }

    /**
     * Administrator dan Super User boleh mengambil alih atau melepas kunci orang lain.
     */
    public static function canManage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperUser->value, Role::Administrator->value]);
    }

    /**
     * Ambil alih kunci dari pemegangnya. Dicatat di log audit.
     */
    public function takeOver(Model $model, User $user, string $token): void
    {
        abort_unless(self::canManage($user), 403);

        DB::transaction(function () use ($model, $user, $token): void {
            $key = $this->key($model);
            $now = now();

            EditLock::query()->insertOrIgnore([
                ...$key, 'user_id' => $user->getKey(), 'token' => $token, 'acquired_at' => $now, 'heartbeat_at' => $now,
            ]);

            $lock = EditLock::query()->where($key)->lockForUpdate()->firstOrFail();

            if ($lock->token !== $token) {
                $this->recordTakeOver($lock, $user);
                $lock->update(['user_id' => $user->getKey(), 'token' => $token, 'acquired_at' => $now, 'heartbeat_at' => $now]);
            }
        });
    }

    /**
     * Lepas kunci tanpa mengambilnya. Dicatat di log audit.
     */
    public function forceRelease(EditLock $lock, User $user): void
    {
        abort_unless(self::canManage($user), 403);

        $this->recordTakeOver($lock, $user);
        $lock->delete();
    }

    /**
     * Kunci aktif untuk daftar record satu tabel, dikunci per id (untuk penanda di daftar).
     *
     * @param  list<int>  $ids
     * @return Collection<int, EditLock>
     */
    public function activeFor(string $table, array $ids): Collection
    {
        return EditLock::query()->with('user')
            ->where('lockable_type', $table)->whereIn('lockable_id', $ids)
            ->where('heartbeat_at', '>', now()->subSeconds(self::TTL_SECONDS))
            ->get()->keyBy('lockable_id');
    }

    private function recordTakeOver(EditLock $lock, User $by): void
    {
        AuditLog::record('lock_takeover', $lock, [
            'record' => $lock->lockable_type.'#'.$lock->lockable_id, 'holder_user_id' => $lock->user_id,
        ], ['by_user_id' => $by->getKey()]);
    }

    /**
     * Kunci unik sebuah record: nama tabel dan id, dari model atau dari pasangan [tabel, id].
     *
     * @param  Model|array{0: string, 1: int}  $target
     * @return array{lockable_type: string, lockable_id: int}
     */
    private function key(Model|array $target): array
    {
        return $target instanceof Model
            ? ['lockable_type' => $target->getTable(), 'lockable_id' => (int) $target->getKey()]
            : ['lockable_type' => $target[0], 'lockable_id' => (int) $target[1]];
    }
}
