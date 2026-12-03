<?php

namespace App\Enums;

/**
 * Level user (docs 01 bagian 2). Nilai enum = nama role di Spatie.
 */
enum Role: string
{
    case User = 'user';
    case SuperUser = 'super_user';
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::User => 'User',
            self::SuperUser => 'Super User',
            self::Administrator => 'Administrator',
        };
    }

    /**
     * Permission untuk level ini (matriks hak akses).
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        $base = [
            'dashboard.view',
            'master.view', 'master.create', 'master.update',
            'trx.view', 'trx.create', 'trx.update', 'trx.post',
        ];

        $supervisor = [...$base, 'master.delete', 'trx.void', 'period.close', 'adjustment.post', 'po.close', 'mcp.sql', 'mcp.write'];

        return match ($this) {
            self::User => $base,
            self::SuperUser => $supervisor,
            self::Administrator => [
                ...$supervisor,
                'period.reopen', 'user.manage', 'audit.view', 'settings.manage',
                'mcp.use', 'mcp.manage',
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return self::Administrator->permissions();
    }
}
