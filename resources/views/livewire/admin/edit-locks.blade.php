<div class="flex flex-col gap-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Kunci edit</h1>
            <p class="mt-1 type-body">Dokumen dan data master yang sedang dibuka untuk diedit. Selama satu orang memegang kunci, user lain hanya bisa melihat. Kunci lepas sendiri saat halaman ditutup atau {{ $ttl / 60 }} menit setelah halamannya berhenti merespons. Lepaskan paksa hanya bila pemegangnya sudah tidak mengedit (misalnya pulang dengan tab masih terbuka). Perubahan yang belum disimpan pemegang akan hilang, dan pelepasan paksa dicatat di log audit.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel wire:poll.15s>
        <x-table caption="Kunci edit aktif">
            <thead>
                <tr>
                    <th scope="col">Jenis</th>
                    <th scope="col">Data</th>
                    <th scope="col">Dipegang oleh</th>
                    <th scope="col">Sejak</th>
                    <th scope="col">Terakhir aktif</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php($lock = $row['lock'])
                    <tr wire:key="lock-{{ $lock->id }}">
                        <td>{{ $row['type'] }}</td>
                        <td class="font-mono">{{ $row['label'] }}</td>
                        <td>{{ $lock->user->name }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $lock->acquired_at->translatedFormat('j M Y, H.i') }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $lock->heartbeat_at->diffForHumans() }}</td>
                        <td>
                            <x-status :level="$lock->isFresh() ? 'watch' : 'neutral'">{{ $lock->isFresh() ? 'Sedang diedit' : 'Kedaluwarsa' }}</x-status>
                        </td>
                        <td class="text-right">
                            <x-button
                                wire:click="release({{ $lock->id }})"
                                variant="danger"
                                confirm="{{ $lock->user->name }} akan kehilangan perubahan yang belum disimpan pada {{ $row['type'] }} {{ $row['label'] }}."
                                confirm-title="Lepaskan kunci edit?"
                                confirm-label="Ya, lepaskan"
                            >
                                Lepaskan
                            </x-button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-6 text-center">Tidak ada dokumen atau data yang sedang diedit.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>
    </x-panel>
</div>
