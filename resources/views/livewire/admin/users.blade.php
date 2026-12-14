<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="type-page-title">Kelola user</h1>
        <div class="flex flex-wrap gap-2">
            <x-refresh-button />
            <x-button variant="primary" wire:click="create">
                <x-icon name="plus" />
                Tambah user
            </x-button>
        </div>
    </header>

    <x-panel>
        <x-table caption="Daftar user">
            <thead>
                <tr>
                    <th scope="col">Nama</th>
                    <th scope="col">Username</th>
                    <th scope="col">Level</th>
                    <th scope="col">Gudang</th>
                    <th scope="col">Status</th>
                    <th scope="col">Login terakhir</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr wire:key="user-{{ $user->id }}">
                        <td class="font-semibold">{{ $user->name }}</td>
                        <td>{{ $user->username }}</td>
                        <td>{{ $user->roleLabel() }}</td>
                        <td>{{ $user->warehouse?->code ?? 'Semua gudang' }}</td>
                        <td class="whitespace-nowrap">
                            @if ($user->is_active)
                                <x-status level="ok">Aktif</x-status>
                            @else
                                <x-status level="neutral">Nonaktif</x-status>
                            @endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ $user->last_login_at?->translatedFormat('j M Y, H.i') ?? 'Belum pernah' }}
                        </td>
                        <td>
                            <div class="flex flex-nowrap items-center justify-end gap-2">
                                @if ($canEditProfile($user))
                                    <x-icon-button icon="pencil" label="Edit {{ $user->name }}" wire:click="edit({{ $user->id }})" />
                                @else
                                    <span class="type-small">Hanya administrator</span>
                                @endif

                                @if ($canImpersonate($user))
                                    <x-icon-button icon="log-in" label="Masuk sebagai {{ $user->name }}" wire:click="impersonate({{ $user->id }})" confirm="Masuk sebagai {{ $user->name }}? Semua yang Anda kerjakan tercatat atas nama user ini, dengan nama Anda sebagai administratornya di log audit." confirm-title="Masuk sebagai user" confirm-label="Masuk" />
                                @endif

                                @if ($canManage($user) && ! $user->is(auth()->user()))
                                    <x-icon-button icon="key-round" label="Reset password {{ $user->name }}" wire:click="resetPassword({{ $user->id }})" confirm="Reset password {{ $user->name }}? Password lama tidak berlaku lagi." confirm-title="Reset password" confirm-label="Reset password" confirm-danger />

                                    @if ($user->is_active)
                                        <x-icon-button icon="user-x" label="Nonaktifkan {{ $user->name }}" wire:click="deactivate({{ $user->id }})" confirm="Nonaktifkan {{ $user->name }}? User ini langsung keluar dan tidak bisa login. Riwayat transaksinya tetap tersimpan." confirm-title="Nonaktifkan user" confirm-label="Nonaktifkan" confirm-danger />
                                    @else
                                        <x-icon-button icon="user-check" label="Aktifkan {{ $user->name }}" wire:click="activate({{ $user->id }})" />
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </x-panel>

    {{-- Tambah / edit user --}}
    <x-dialog :show="$showForm" :title="$editingId ? 'Edit user' : 'Tambah user'">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-required-note />

            <x-input label="Nama lengkap" name="name" required wire:model="name" autocomplete="off" autofocus :error="$errors->first('name')" />

            <x-input
                label="Username"
                name="username"
                required
                wire:model="username"
                autocomplete="off"
                autocapitalize="none"
                hint="Dipakai untuk login. Huruf kecil, angka, titik, garis bawah, atau strip."
                :error="$errors->first('username')"
            />

            <x-input label="Email (opsional)" name="email" type="email" wire:model="email" autocomplete="off" :error="$errors->first('email')" />

            <x-select label="Level" name="role" required wire:model="role" :disabled="$editingSelf" :error="$errors->first('role')">
                @foreach ($roles as $roleOption)
                    <option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>
                @endforeach
            </x-select>

            <x-select label="Gudang" name="warehouse_id" wire:model="warehouse_id" :disabled="$lockedWarehouse" :error="$errors->first('warehouse_id')">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </x-select>

            @unless ($editingId)
                <p class="type-small">Password sementara dibuat otomatis dan ditampilkan sekali setelah user disimpan.</p>
            @endunless

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan user</x-button>
            </div>
        </form>
    </x-dialog>

    {{-- Password sementara, tampil sekali --}}
    <x-dialog :show="$tempPassword !== null" title="Password sementara" close-action="dismissTempPassword">
        <p class="type-body">
            Berikan password ini kepada <strong>{{ $tempPasswordUser }}</strong>. Password ini tidak akan ditampilkan lagi.
            User wajib menggantinya saat login pertama.
        </p>
        <p class="mt-4 rounded-control border border-rule bg-ingot px-3 py-3 text-center type-section-title num select-all" aria-live="polite">{{ $tempPassword }}</p>
        <div class="mt-6 flex justify-end">
            <x-button variant="primary" wire:click="dismissTempPassword">Sudah saya catat</x-button>
        </div>
    </x-dialog>
</div>
