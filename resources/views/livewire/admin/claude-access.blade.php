<div class="flex flex-col gap-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Akses Claude</h1>
            <p class="mt-1 type-body">Claude hanya bisa membaca data ERP, tidak bisa mengubahnya. Akses diberikan per orang.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel title="Siapa yang bisa memakai Claude">
        <x-table caption="Akses Claude per user">
            <thead>
                <tr>
                    <th scope="col">Nama</th>
                    <th scope="col">Level</th>
                    <th scope="col">Akses Claude</th>
                    <th scope="col">Sesi aktif</th>
                    <th scope="col" class="text-right">Panggilan 30 hari</th>
                    <th scope="col">Terakhir dipakai</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    @php
                        $hasAccess = $user->is_active && $user->can('mcp.use');
                        $viaRole = $user->hasMcpAccessViaRole();
                        $session = $sessions->get($user->id);
                        $used = $usage->get($user->id);
                    @endphp
                    <tr wire:key="claude-user-{{ $user->id }}">
                        <td class="font-semibold">{{ $user->name }}</td>
                        <td>{{ $user->roleLabel() }}</td>
                        <td>
                            @if (! $user->is_active)
                                <x-status level="neutral">User nonaktif</x-status>
                            @elseif ($hasAccess)
                                <x-status level="ok">{{ $viaRole ? 'Otomatis' : 'Diberi akses' }}</x-status>
                            @else
                                <x-status level="neutral">Tidak ada</x-status>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($session)
                                {{ $session->total }} sesi, sejak {{ \Illuminate\Support\Carbon::parse($session->since)->translatedFormat('j M Y') }}
                            @else
                                Tidak tersambung
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ $used ? number_format((int) $used->calls_30d, 0, ',', '.') : '0' }}</td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ $used ? \Illuminate\Support\Carbon::parse($used->last_call_at)->translatedFormat('j M Y, H.i') : 'Belum pernah' }}
                        </td>
                        <td>
                            <div class="flex flex-nowrap items-center justify-end gap-2">
                                @if ($session)
                                    <x-icon-button icon="x" label="Putuskan sesi {{ $user->name }}" wire:click="revokeSessions({{ $user->id }})" confirm="Putuskan {{ $session->total }} sesi Claude milik {{ $user->name }}? Claude-nya langsung tidak bisa membaca data dan harus disambungkan serta login ulang." confirm-title="Putuskan sesi" confirm-label="Putuskan sesi" confirm-danger />
                                @endif

                                @if ($user->is_active && ! $viaRole)
                                    @if ($hasAccess)
                                        <x-icon-button icon="user-x" label="Cabut akses {{ $user->name }}" wire:click="revokeAccess({{ $user->id }})" confirm="Cabut akses Claude {{ $user->name }}? Semua sesinya ikut diputus." confirm-title="Cabut akses" confirm-label="Cabut akses" confirm-danger />
                                    @else
                                        <x-icon-button icon="user-check" label="Beri akses {{ $user->name }}" wire:click="grant({{ $user->id }})" />
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
        <p class="mt-4 type-small">Administrator selalu punya akses Claude lewat levelnya. Panggilan 30 hari hanya menghitung yang berhasil.</p>
    </x-panel>

    <x-panel title="Log panggilan">
        <x-slot:actions>
            <x-select label="User" name="logUser" wire:model.live="logUser" hide-label>
                <option value="">Semua user</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </x-select>
            <x-select label="Status" name="logStatus" wire:model.live="logStatus" hide-label>
                <option value="">Semua status</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select>
        </x-slot:actions>

        <x-table caption="Log panggilan tool Claude">
            <thead>
                <tr>
                    <th scope="col">Waktu</th>
                    <th scope="col">User</th>
                    <th scope="col">Tool</th>
                    <th scope="col">Isi pertanyaan</th>
                    <th scope="col" class="text-right">Baris</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Durasi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr wire:key="mcp-log-{{ $log->id }}">
                        <td class="whitespace-nowrap tabular-nums">{{ $log->created_at->translatedFormat('j M Y, H.i.s') }}</td>
                        <td>{{ $log->user?->name ?? '-' }}</td>
                        <td class="whitespace-nowrap font-mono">{{ $log->tool }}</td>
                        <td class="max-w-sm break-words">{{ $log->arguments ? \Illuminate\Support\Str::limit(json_encode($log->arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 120) : '-' }}</td>
                        <td class="text-right tabular-nums">{{ $log->result_rows ?? '-' }}</td>
                        <td>
                            @if ($log->status === 'ok')
                                <x-status level="ok">Berhasil</x-status>
                            @elseif ($log->status === 'denied')
                                <x-status level="critical">Ditolak</x-status>
                            @else
                                <x-status level="watch">Gagal</x-status>
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ number_format($log->duration_ms, 0, ',', '.') }} ms</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-6 text-center">Belum ada panggilan dari Claude.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>

        <div class="mt-4">{{ $logs->links() }}</div>
    </x-panel>
</div>
