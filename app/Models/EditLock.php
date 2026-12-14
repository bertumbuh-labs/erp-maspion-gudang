<?php

namespace App\Models;

use App\Services\EditLocks;
use Database\Factories\EditLockFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Siapa yang sedang mengedit satu record. `lockable_type` berisi nama tabel record-nya.
 * Kunci dianggap hidup selama pemegangnya masih mengirim denyut (heartbeat_at).
 */
#[Table('trx_edit_locks')]
#[Unguarded]
class EditLock extends Model
{
    /** @use HasFactory<EditLockFactory> */
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['acquired_at' => 'datetime', 'heartbeat_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pemegang masih aktif bila denyut terakhirnya belum lewat batas.
     */
    public function isFresh(): bool
    {
        return $this->heartbeat_at->greaterThan(now()->subSeconds(EditLocks::TTL_SECONDS));
    }
}
