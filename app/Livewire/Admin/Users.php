<?php

namespace App\Livewire\Admin;

use App\Enums\Role;
use App\Models\User;
use App\Models\Warehouse;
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
            $this->createUser($validated);

            return;
        }

        $this->updateUser($validated);
    }

    public function resetPassword(int $id): void
    {
        $this->authorizeManage();

        $user = User::findOrFail($id);

        if ($user->is(auth()->user())) {
            $this->toastError('Gunakan menu Ganti password untuk akun Anda sendiri.');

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

        $user = User::findOrFail($id);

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

        $user = User::findOrFail($id);
        $user->forceFill(['is_active' => true])->save();

        $this->dispatch('toast', message: "{$user->name} diaktifkan.");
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

        return view('livewire.admin.users', [
            'users' => User::with(['roles', 'warehouse'])->orderBy('name')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
            'roles' => Role::cases(),
            'editingSelf' => $this->editingId !== null && $this->editingId === auth()->id(),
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
        $user = User::with('roles')->findOrFail($this->editingId);
        $currentRole = $user->role();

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

        $this->closeDialog();
        $this->dispatch('toast', message: 'User disimpan.');
    }

    private function deactivationBlockedReason(User $user): ?string
    {
        if ($user->is(auth()->user())) {
            return 'Anda tidak bisa menonaktifkan akun sendiri.';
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

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('user.manage'), 403);
    }
}
