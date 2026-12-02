<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat setiap perubahan model ke trx_audit_logs (docs 04 bagian 2).
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn (Model $model) => AuditLog::record('create', $model, null, $model->getAttributes()));

        static::updated(function (Model $model): void {
            $changes = collect($model->getChanges())->except('updated_at')->all();

            if ($changes === []) {
                return;
            }

            AuditLog::record('update', $model, array_intersect_key($model->getRawOriginal(), $changes), $changes);
        });

        static::deleted(fn (Model $model) => AuditLog::record('delete', $model, $model->getRawOriginal(), null));
    }
}
