<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat setiap perubahan model ke trx_audit_logs (docs 04 bagian 2).
 *
 * Atribut yang disembunyikan model ($hidden, misalnya password) tidak pernah ditulis nilainya;
 * log hanya menandai bahwa atribut itu berubah. Model bisa mengabaikan atribut lewat auditIgnoredAttributes().
 */
trait Audited
{
    public const AUDIT_MASK = '[disembunyikan]';

    protected static bool $auditPaused = false;

    public static function bootAudited(): void
    {
        static::created(function (Model $model): void {
            if (! static::$auditPaused) {
                AuditLog::record('create', $model, null, static::auditValues($model, $model->getAttributes()));
            }
        });

        static::updated(function (Model $model): void {
            if (static::$auditPaused) {
                return;
            }

            $changes = collect($model->getChanges())
                ->except(['updated_at', ...$model->auditIgnoredAttributes()])
                ->all();

            if ($changes === []) {
                return;
            }

            AuditLog::record(
                'update',
                $model,
                static::auditValues($model, array_intersect_key($model->getRawOriginal(), $changes)),
                static::auditValues($model, $changes),
            );
        });

        static::deleted(function (Model $model): void {
            if (! static::$auditPaused) {
                AuditLog::record('delete', $model, static::auditValues($model, $model->getRawOriginal()), null);
            }
        });
    }

    /**
     * Jalankan tanpa pencatatan otomatis, untuk alur yang menulis catatan audit sendiri yang lebih lengkap.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = static::$auditPaused;
        static::$auditPaused = true;

        try {
            return $callback();
        } finally {
            static::$auditPaused = $previous;
        }
    }

    /**
     * @return list<string>
     */
    protected function auditIgnoredAttributes(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected static function auditValues(Model $model, array $values): array
    {
        foreach ($model->getHidden() as $attribute) {
            if (array_key_exists($attribute, $values)) {
                $values[$attribute] = self::AUDIT_MASK;
            }
        }

        return $values;
    }
}
