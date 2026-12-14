<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\WeightUnit;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'username', 'email', 'password', 'warehouse_id',
    'is_active', 'must_change_password',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Permission dan role hanya ada di guard web. Tanpa ini, request token OAuth (guard api)
     * mencari permission di guard api dan selalu gagal.
     */
    protected string $guard_name = 'web';

    /**
     * Preferensi tampilan dan penanda login bukan perubahan akun, jadi tidak masuk log audit.
     *
     * @return list<string>
     */
    protected function auditIgnoredAttributes(): array
    {
        return ['remember_token', 'weight_unit', 'last_login_at', 'last_login_ip'];
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'weight_unit' => WeightUnit::class,
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Pesan chat yang disimpan user ini (pribadi, tidak terlihat user lain).
     */
    public function savedChatMessages(): BelongsToMany
    {
        return $this->belongsToMany(ChatMessage::class, 'chat_saved_messages', 'user_id', 'chat_message_id');
    }

    public function role(): ?Role
    {
        $name = $this->roles->first()?->name;

        return $name === null ? null : Role::tryFrom($name);
    }

    /**
     * True bila izin `mcp.use` datang dari level user (administrator), bukan diberi per orang.
     */
    public function hasMcpAccessViaRole(): bool
    {
        return $this->getPermissionsViaRoles()->contains('name', 'mcp.use');
    }

    public function roleLabel(): string
    {
        return $this->role()?->label() ?? '-';
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(Role::Administrator->value);
    }
}
