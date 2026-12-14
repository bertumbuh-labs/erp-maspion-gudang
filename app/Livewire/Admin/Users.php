<?php

namespace App\Livewire\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Impersonation;
use App\Services\UserAccounts;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Kelola user')]
class Users extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $role = 'user';

    public ?int $warehouse_id = null;

    /** Password sementara. Ditampilkan sekali lalu dihapus, tidak disimpan di mana pun. */
    public ?string $tempPassword = null;

    public ?string $tempPasswordUser = null;

    public function create(): void
    {
        $this->authorizeManage();

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();

        $user = User::with('roles')->findOrFail($id);

        if (! $this->accounts()->canEditProfile(auth()->user(), $user)) {
            $this->toastError('Anda tidak berwenang mengubah akun ini.');

            return;
        }

        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->username = (string) $user->username;
        $this->email = (string) $user->email;
        $this->role = $user->role()?->value ?? Role::User->value;
        $this->warehouse_id = $user->warehouse_id;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->username = Str::lower(trim($this->username));
        $this->email = trim($this->email);
        $this->warehouse_id = $this->warehouse_id ?: null;

        $validated = $this->validate(UserAccounts::rules($this->editingId), UserAccounts::messages());

        $validated['email'] = $validated['email'] === '' ? null : $validated['email'];

        if ($this->editingId === null) {
            $allowed = array_map(fn (Role $role): string => $role->value, $this->accounts()->assignableRoles(auth()->user()));

            if (! in_array($validated['role'], $allowed, true)) {
                $this->addError('role', 'Anda hanya boleh membuat user dengan level User.');

                return;
            }

            $this->createUser($validated);

            return;
        }

        $this->updateUser($validated);
    }

    public function resetPassword(int $id): void
    {
        $this->authorizeManage();

        $user = User::with('roles')->findOrFail($id);

        if ($user->is(auth()->user())) {
            $this->toastError('Gunakan menu Ganti password untuk akun Anda sendiri.');

            return;
        }

        if (! $this->accounts()->canManage(auth()->user(), $user)) {
            $this->toastError('Anda tidak berwenang mereset password akun ini.');

            return;
        }

        $temporary = app(UserAccounts::class)->makeTemporaryPassword();

        $user->forceFill(['password' => $temporary, 'must_change_password' => true])->save();

        $this->tempPassword = $temporary;
        $this->tempPasswordUser = $user->name;
    }

    /**
     * Dipanggil setelah pengguna menyetujui dialog konfirmasi di browser.
     */
    public function deactivate(int $id): void
    {
        $this->authorizeManage();

        $user = User::with('roles')->findOrFail($id);

        if ($reason = $this->deactivationBlockedReason($user)) {
            $this->toastError($reason);

            return;
        }

        $user->forceFill(['is_active' => false])->save();

        $this->dispatch('toast', message: "{$user->name} dinonaktifkan.");
    }

    public function activate(int $id): void
    {
        $this->authorizeManage();

        $user = User::with('roles')->findOrFail($id);

        if (! $this->accounts()->canManage(auth()->user(), $user)) {
            $this->toastError('Anda tidak berwenang mengaktifkan akun ini.');

            return;
        }

        $user->forceFill(['is_active' => true])->save();

        $this->dispatch('toast', message: "{$user->name} diaktifkan.");
    }

    /**
     * Masuk sebagai user lain (hanya administrator). Aturan dan pencatatan audit ada di Impersonation.
     */
    public function impersonate(int $id): void
    {
        $this->authorizeManage();

        $target = User::with('roles')->findOrFail($id);
        $impersonation = app(Impersonation::class);

        if ($reason = $impersonation->blockedReason(auth()->user(), $target)) {
            $this->toastError($reason);

            return;
        }

        $impersonation->start(auth()->user(), $target);

        $this->redirectRoute('dashboard');
    }

    public function closeDialog(): void
    {
        $this->showForm = false;
        $this->resetValidation();
    }

    public function dismissTempPassword(): void
    {
        $this->tempPassword = null;
        $this->tempPasswordUser = null;
    }

    public function render()
    {
        $this->authorizeManage();

        $actor = auth()->user();
        $editingSelf = $this->editingId !== null && $this->editingId === $actor->id;
        $roles = $this->accounts()->assignableRoles($actor);

        if ($editingSelf && ! in_array($actor->role(), $roles, true)) {
            $roles = array_values(array_filter([$actor->role()]));
        }

        return view('livewire.admin.users', [
            'users' => User::with(['roles', 'warehouse'])->orderBy('name')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
            'roles' => $roles,
            'editingSelf' => $editingSelf,
            'lockedWarehouse' => $editingSelf && ! $actor->isAdministrator(),
            'canManage' => fn (User $target): bool => $this->accounts()->canManage($actor, $target),
            'canEditProfile' => fn (User $target): bool => $this->accounts()->canEditProfile($actor, $target),
            'canImpersonate' => fn (User $target): bool => app(Impersonation::class)->canImpersonate($actor, $target),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createUser(array $data): void
    {
        ['user' => $user, 'password' => $temporary] = app(UserAccounts::class)->create($data);

        $this->closeDialog();
        $this->tempPassword = $temporary;
        $this->tempPasswordUser = $user->name;
        $this->dispatch('toast', message: 'User disimpan.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateUser(array $data): void
    {
        $actor = auth()->user();
        $user = User::with('roles')->findOrFail($this->editingId);
        $currentRole = $user->role();

        if (! $this->accounts()->canEditProfile($actor, $user)) {
            $this->toastError('Anda tidak berwenang mengubah akun ini.');

            return;
        }

        if (! $actor->isAdministrator()) {
            if ($data['role'] !== $currentRole?->value) {
                $this->addError('role', 'Hanya administrator yang bisa mengubah level user.');

                return;
            }

            // Super user tidak boleh melonggarkan batas gudang akunnya sendiri.
            if ($user->is($actor)) {
                $data['warehouse_id'] = $user->warehouse_id;
            }
        }

        if ($currentRole !== null && $data['role'] !== $currentRole->value) {
            if ($user->is(auth()->user())) {
                $this->addError('role', 'Anda tidak bisa menurunkan level akun sendiri.');

                return;
            }

            if ($currentRole === Role::Administrator && $user->is_active && $this->activeAdministratorCount() <= 1) {
                $this->addError('role', 'Harus ada minimal satu administrator aktif.');

                return;
            }
        }

        $user->update([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'warehouse_id' => $data['warehouse_id'],
        ]);
        $user->syncRoles([$data['role']]);

        if ($currentRole?->value !== $data['role']) {
            AuditLog::record('update', $user, ['role' => $currentRole?->value], ['role' => $data['role']]);
        }

        $this->closeDialog();
        $this->dispatch('toast', message: 'User disimpan.');
    }

    private function deactivationBlockedReason(User $user): ?string
    {
        if ($user->is(auth()->user())) {
            return 'Anda tidak bisa menonaktifkan akun sendiri.';
        }

        if (! $this->accounts()->canManage(auth()->user(), $user)) {
            return 'Anda tidak berwenang menonaktifkan akun ini.';
        }

        if ($user->isAdministrator() && $user->is_active && $this->activeAdministratorCount() <= 1) {
            return 'Harus ada minimal satu administrator aktif.';
        }

        return null;
    }

    private function activeAdministratorCount(): int
    {
        return User::role(Role::Administrator->value)->where('is_active', true)->count();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'username', 'email', 'role', 'warehouse_id']);
        $this->resetValidation();
    }

    private function toastError(string $message): void
    {
        $this->dispatch('toast', message: $message, kind: 'error');
    }

    private function accounts(): UserAccounts
    {
        return app(UserAccounts::class);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('user.manage'), 403);
    }
}
