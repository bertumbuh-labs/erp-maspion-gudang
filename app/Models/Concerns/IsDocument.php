<?php

namespace App\Models\Concerns;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Perilaku bersama header dokumen transaksi (docs 04 bagian 2): status, nomor sementara,
 * penanda author, dan audit. Nomor final dibuat oleh DocumentNumbers saat finalisasi.
 *
 * @property DocumentStatus $status
 */
trait IsDocument
{
    use Audited, TracksAuthor;

    public static function bootIsDocument(): void
    {
        static::creating(function ($model): void {
            $model->status ??= DocumentStatus::Draft;
            $model->doc_no ??= 'DRAFT-'.Str::upper(Str::random(8));
        });
    }

    abstract public static function documentType(): DocumentType;

    /** Kolom gudang yang menentukan hak akses, bila dokumen terikat gudang. */
    public function accessWarehouseId(): ?int
    {
        return $this->warehouse_id ?? null;
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === DocumentStatus::Posted;
    }

    public function isVoid(): bool
    {
        return $this->status === DocumentStatus::Void;
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithStatus(Builder $query, DocumentStatus $status): Builder
    {
        return $query->where($this->qualifyColumn('status'), $status->value);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePosted(Builder $query): Builder
    {
        return $this->scopeWithStatus($query, DocumentStatus::Posted);
    }
}
