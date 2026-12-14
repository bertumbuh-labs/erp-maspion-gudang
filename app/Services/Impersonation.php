<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Administrator masuk sebagai user lain untuk membantu atau memeriksa masalah.
 *
 * Sesi menyimpan id administrator asli. Selama itu berlaku, setiap catatan audit ikut menandai
 * administratornya (AuditLog::record), dan halaman memberi pita peringatan dengan tombol kembali.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    public static function isActive(): bool
    {
        return self::impersonatorId() !== null;
    }

    /**
     * Id administrator asli. Kosong di luar sesi web (konsol, antrean, MCP) dan saat tidak menyamar.
     */
    public static function impersonatorId(): ?int
    {
        $id = session()->get(self::SESSION_KEY);

        return $id === null ? null : (int) $id;
    }

    public function impersonator(): ?User
    {
        $id = self::impersonatorId();

        return $id === null ? null : User::find($id);
    }

    /**
     * Hanya administrator aktif, hanya satu tingkat, hanya ke akun aktif yang bukan administrator.
     */
    public function canImpersonate(User $actor, User $target): bool
    {
        return $this->blockedReason($actor, $target) === null;
    }

    public function blockedReason(User $actor, User $target): ?string
    {
        if (! $actor->isAdministrator() || ! $actor->is_active) {
            return 'Hanya administrator yang bisa masuk sebagai user lain.';
        }

        if (self::isActive()) {
            return 'Kembali ke akun Anda dulu sebelum masuk sebagai user lain.';
        }

        if ($actor->is($target)) {
            return 'Anda sudah memakai akun ini.';
        }

        if ($target->isAdministrator()) {
            return 'Akun administrator tidak bisa dimasuki.';
        }

        if (! $target->is_active) {
            return 'Akun yang dinonaktifkan tidak bisa dimasuki. Aktifkan dulu bila perlu.';
        }

        return null;
    }

    public function start(User $actor, User $target): void
    {
        AuditLog::record('impersonate_start', $target, null, ['administrator' => $actor->username, 'user' => $target->username]);

        Auth::login($target);
        session()->put(self::SESSION_KEY, $actor->getKey());
        session()->regenerate();
    }

    /**
     * Kembali ke akun administrator. Bila administratornya sudah tidak berhak, sesi diakhiri seluruhnya.
     *
     * @return bool true bila berhasil kembali, false bila sesi diakhiri
     */
    public function stop(): bool
    {
        $target = Auth::user();
        $administrator = $this->impersonator();

        session()->forget(self::SESSION_KEY);

        if ($administrator === null || ! $administrator->is_active || ! $administrator->isAdministrator()) {
            Auth::guard()->logout();
            session()->invalidate();
            session()->regenerateToken();

            return false;
        }

        Auth::login($administrator);
        session()->regenerate();

        if ($target !== null) {
            AuditLog::record('impersonate_stop', $target, null, ['administrator' => $administrator->username, 'user' => $target->username]);
        }

        return true;
    }
}
