<?php

namespace App\Models;

use App\Enums\LoginStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

#[Table('trx_login_logs')]
#[Fillable(['user_id', 'username_input', 'status', 'ip', 'user_agent'])]
class LoginLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => LoginStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(LoginStatus $status, string $usernameInput, ?User $user, Request $request): self
    {
        return self::create([
            'user_id' => $user?->getKey(),
            'username_input' => mb_substr($usernameInput, 0, 40),
            'status' => $status,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
