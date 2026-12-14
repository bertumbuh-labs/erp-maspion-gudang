<?php

namespace App\Models;

use App\Services\Impersonation;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Log audit yang hanya-tambah (docs 04 bagian 10). Trigger database menolak ubah dan hapus.
 */
#[Table('trx_audit_logs')]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Administrator yang sebenarnya, bila catatan dibuat saat masuk sebagai user lain.
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(string $action, Model $model, ?array $old = null, ?array $new = null): self
    {
        $impersonatorId = Impersonation::impersonatorId();

        return self::create([
            'user_id' => Auth::id(),
            ...($impersonatorId === null ? [] : ['impersonator_id' => $impersonatorId]),
            'action' => $action,
            'table_name' => $model->getTable(),
            'record_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip' => request()?->ip(),
        ]);
    }
}
