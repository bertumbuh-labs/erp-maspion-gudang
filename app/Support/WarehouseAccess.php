<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/**
 * Akses per gudang (docs 04 bagian 2). User dengan gudang hanya menulis di gudangnya,
 * tetapi bisa melihat semua. User tanpa gudang, super user, dan administrator menulis di semua gudang.
 */
final class WarehouseAccess
{
    /** Terikat satu gudang dan bukan super user atau administrator. */
    public static function isRestricted(User $user): bool
    {
        return $user->warehouse_id !== null
            && ! $user->hasAnyRole([Role::SuperUser->value, Role::Administrator->value]);
    }

    public static function canWrite(User $user, ?int $warehouseId): bool
    {
        if ($warehouseId === null || $user->warehouse_id === null) {
            return true;
        }

        if ($user->hasAnyRole([Role::SuperUser->value, Role::Administrator->value])) {
            return true;
        }

        return $user->warehouse_id === $warehouseId;
    }

    public static function assertCanWrite(User $user, ?int $warehouseId): void
    {
        if (! self::canWrite($user, $warehouseId)) {
            throw new StockException('Anda hanya bisa mengubah dokumen di gudang Anda sendiri.');
        }
    }
}
