<?php

namespace App\Models;

use Database\Factories\McpLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan setiap panggilan tool dari Claude (docs 06 bagian 7).
 */
#[Table('trx_mcp_logs')]
#[Fillable(['user_id', 'tool', 'arguments', 'result_rows', 'status', 'duration_ms'])]
class McpLog extends Model
{
    /** @use HasFactory<McpLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const STATUS_OK = 'ok';

    public const STATUS_ERROR = 'error';

    public const STATUS_DENIED = 'denied';

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
