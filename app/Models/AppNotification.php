<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Notifikasi di dalam aplikasi (docs 04 bagian 10), ditujukan ke satu user atau satu role.
 */
#[Table('trx_notifications')]
#[Unguarded]
class AppNotification extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }
}
