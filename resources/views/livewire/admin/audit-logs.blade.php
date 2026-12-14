@php
    $format = function (mixed $value): string {
        return match (true) {
            $value === null => '-',
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    };
@endphp

<div class="flex flex-col gap-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Log audit</h1>
            <p class="mt-1 type-body">Catatan siapa menambah, mengubah, menghapus, dan mengunduh data. Log ini hanya bisa dibaca, tidak bisa diubah atau dihapus. Password tidak pernah ditulis di sini.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
            <x-select label="User" name="userId" wire:model.live="userId">
                <option value="">Semua user</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </x-select>
            <x-select label="Aksi" name="action" wire:model.live="action">
                <option value="">Semua aksi</option>
                @foreach ($actions as $value)
                    <option value="{{ $value }}">{{ $actionLabels[$value] ?? $value }}</option>
                @endforeach
            </x-select>
            <x-select label="Tabel" name="table" wire:model.live="table">
                <option value="">Semua tabel</option>
                @foreach ($tables as $value)
                    <option value="{{ $value }}">{{ $value }}</option>
                @endforeach
            </x-select>
            <x-input label="ID data" name="recordId" type="number" native min="1" wire:model.live.debounce.500ms="recordId" />
            <x-input label="Dari tanggal" name="from" type="date" wire:model.live="from" />
            <x-input label="Sampai tanggal" name="to" type="date" wire:model.live="to" />
        </div>
        <div class="mt-4">
            <x-button type="button" variant="secondary" wire:click="resetFilters">Atur ulang filter</x-button>
        </div>
    </x-panel>

    <x-panel title="Riwayat perubahan">
        <x-table caption="Log audit">
            <thead>
                <tr>
                    <th scope="col">Waktu</th>
                    <th scope="col">User</th>
                    <th scope="col">Aksi</th>
                    <th scope="col">Tabel</th>
                    <th scope="col" class="text-right">ID</th>
                    <th scope="col">IP</th>
                    <th scope="col"><span class="sr-only">Rincian</span></th>
                </tr>
            </thead>
            @forelse ($logs as $log)
                @php
                    $fields = collect(array_keys(($log->old_values ?? []) + ($log->new_values ?? [])));
                @endphp
                <tbody wire:key="audit-{{ $log->id }}" x-data="{ open: false }">
                    <tr>
                        <td class="whitespace-nowrap tabular-nums">{{ $log->created_at->translatedFormat('j M Y, H.i.s') }}</td>
                        <td>
                            {{ $log->user?->name ?? 'Sistem' }}
                            @if ($log->impersonator)
                                <span class="type-small block">oleh administrator {{ $log->impersonator->name }}</span>
                            @endif
                        </td>
                        <td>
                            <x-status :level="match ($log->action) { 'delete' => 'critical', 'update' => 'watch', 'create' => 'ok', default => 'neutral' }">{{ $actionLabels[$log->action] ?? $log->action }}</x-status>
                        </td>
                        <td class="whitespace-nowrap font-mono">{{ $log->table_name }}</td>
                        <td class="text-right tabular-nums">{{ $log->record_id ?? '-' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $log->ip ?? '-' }}</td>
                        <td class="text-right">
                            @if ($fields->isNotEmpty())
                                <button type="button" class="type-body font-semibold text-anodize" x-on:click="open = ! open" x-bind:aria-expanded="open">
                                    <span x-show="! open">Lihat isi</span>
                                    <span x-show="open" x-cloak>Tutup</span>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @if ($fields->isNotEmpty())
                        <tr x-show="open" x-cloak>
                            <td colspan="7" class="bg-ingot">
                                <dl class="grid gap-x-6 gap-y-1 py-2 sm:grid-cols-[max-content_1fr_1fr]">
                                    <dt class="type-small font-semibold">Kolom</dt>
                                    <dd class="type-small font-semibold">Sebelum</dd>
                                    <dd class="type-small font-semibold">Sesudah</dd>
                                    @foreach ($fields as $field)
                                        <dt class="font-mono type-small">{{ $field }}</dt>
                                        <dd class="break-words type-body">{{ $format($log->old_values[$field] ?? null) }}</dd>
                                        <dd class="break-words type-body font-semibold">{{ $format($log->new_values[$field] ?? null) }}</dd>
                                    @endforeach
                                </dl>
                            </td>
                        </tr>
                    @endif
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="7" class="py-6 text-center">Tidak ada catatan yang cocok dengan filter ini.</td>
                    </tr>
                </tbody>
            @endforelse
        </x-table>

        <div class="mt-4">{{ $logs->links() }}</div>
    </x-panel>
</div>
