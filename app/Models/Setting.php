<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan yang bisa diubah administrator (docs 04 bagian 10), bukan angka di kode.
 */
#[Table('app_settings', key: 'key', keyType: 'string', incrementing: false)]
class Setting extends Model
{
    protected $guarded = [];

    public static function value(string $key, string|int|float $default): string
    {
        return (string) (self::query()->whereKey($key)->value('value') ?? $default);
    }

    public static function number(string $key, float $default): float
    {
        return (float) self::value($key, $default);
    }
}
