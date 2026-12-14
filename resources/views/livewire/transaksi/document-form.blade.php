@php
    $isNew = $documentId === null;
    $isDraft = $status === 'draft';
    $isPosted = $status === 'posted';
    $isVoid = $status === 'void';
    $statusEnum = \App\Enums\DocumentStatus::from($status);
    $stockNote = $isStockDocument
        ? 'Perubahan dokumen final membuat jurnal pembalik di buku stok, lalu menulis ulang gerakannya.'
        : 'Perubahan dokumen final langsung tersimpan.';
@endphp

<div>
    @if ($editLockPollSeconds !== null)
        <x-edit-lock-guard :token="$editLockToken" :interval="$editLockPollSeconds" />
    @endif

    @if ($editLockBlocker || $lockLost)
        <div role="status" class="sticky top-0 z-20 mb-6 flex flex-wrap items-start justify-between gap-3 rounded-control border border-watch bg-watch-soft p-4">
            <p class="flex items-start gap-2 type-body">
                <x-icon name="lock" class="mt-1 shrink-0 text-watch" />
                <span>
                    @if ($lockLost)
                        <strong>Kunci edit Anda sudah lepas</strong>@if ($editLockBlocker), dan kini dokumen ini diedit oleh {{ $editLockBlocker->user->name }} sejak {{ $editLockBlocker->acquired_at->format('H:i') }}@endif.
                        Perubahan yang belum disimpan tidak bisa disimpan. Muat ulang halaman untuk mengedit lagi.
                    @else
                        <strong>Sedang dibuka oleh {{ $editLockBlocker->user->name }}</strong> sejak {{ $editLockBlocker->acquired_at->format('H:i') }}.
                        Anda hanya bisa melihat. Halaman ini otomatis bisa diedit begitu {{ $editLockBlocker->user->name }} selesai.
                    @endif
                </span>
            </p>
            @if ($canTakeOverEditLock && $editLockBlocker && ! $lockLost)
                <x-button
                    wire:click="takeOverEditLock"
                    confirm="{{ $editLockBlocker->user->name }} akan kehilangan perubahan yang belum disimpan. Ambil alih hanya bila dia sudah tidak mengedit dokumen ini."
                    confirm-title="Ambil alih dokumen ini?"
                    confirm-label="Ya, ambil alih"
                    confirm-danger
                >
                    Ambil alih
                </x-button>
            @endif
        </div>
    @endif

    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="type-small"><a href="{{ route($prefix.'.index') }}" class="text-anodize underline">{{ $title }}</a></p>
            <h1 class="type-page-title">{{ $isNew ? 'Dokumen baru' : $document?->doc_no }}</h1>
            @if ($document)
                <p class="type-small mt-1">
                    @if ($isPosted && $document->poster)
                        Difinalkan oleh {{ $document->poster->name }}, {{ $document->posted_at?->format('d-m-Y H:i') }}
                    @elseif ($isVoid)
                        Dibatalkan oleh {{ $document->voider?->name ?? '—' }}, {{ $document->voided_at?->format('d-m-Y H:i') }}. Alasan: {{ $document->void_reason }}
                    @endif
                    @if ($document->negative_override_reason)
                        · Difinalkan minus. Alasan: {{ $document->negative_override_reason }}
                    @endif
                </p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-refresh-button :confirm="$canEdit && ! $isPosted ? 'Isian yang belum disimpan akan hilang.' : null" />
            @foreach ($exportLinks as $link)
                <x-button :href="$link['url']">
                    <x-icon :name="$link['icon']" />
                    {{ $link['label'] }}
                </x-button>
            @endforeach
            <x-status :level="$isNew ? 'watch' : $statusEnum->level()">{{ $isNew ? 'Baru' : $statusEnum->label() }}</x-status>
        </div>
    </header>

    <form @if ($isPosted) x-on:submit.prevent @else wire:submit="save" @endif class="flex flex-col gap-6" novalidate>
        @if ($canEdit)
            <x-required-note />
        @endif

        <x-panel title="Header">
            @if ($canEdit && ! $headerEditable)
                <p class="mb-3 type-small">Header hanya bisa diubah oleh user tanpa gudang atau Super User.</p>
            @endif
            @if (! empty($extra['duplicateOrder']))
                <p class="mb-3 flex items-start gap-1 type-small text-critical!" role="alert">
                    <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
                    <span>Kontrak ini sudah ada. <a href="{{ $extra['duplicateOrder']['url'] }}" class="font-semibold underline">Buka {{ $extra['duplicateOrder']['label'] }}</a> dan tambahkan baris di sana.</span>
                </p>
            @endif
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($headerFields as $field)
                    @include('livewire.transaksi.partials.field', [
                        'field' => $field,
                        'model' => 'header.'.$field['name'],
                        'disabled' => ! $canEdit || ! $headerEditable || (($field['lockedWhenSaved'] ?? false) && ! $isNew),
                        'error' => $errors->first('header.'.$field['name']),
                    ])
                @endforeach
            </div>
        </x-panel>

        <x-panel title="Baris">
            @if ($errors->has('lines'))
                <p class="mb-3 flex items-start gap-1 type-small text-critical!" role="alert">
                    <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
                    <span>{{ $errors->first('lines') }}</span>
                </p>
            @endif

            <x-table :caption="'Baris '.strtolower($title)">
                <thead>
                    <tr>
                        <th scope="col" class="whitespace-nowrap">#</th>
                        @foreach ($lineFields as $field)
                            <th scope="col" @class(['text-right' => ($field['type'] ?? '') === 'number'])>{{ $field['label'] }}@if ($field['required'] ?? false) <x-required-mark />@endif</th>
                        @endforeach
                        @if ($showLineInfo)
                            <th scope="col">Keterangan</th>
                        @endif
                        <th scope="col"><span class="sr-only">Hapus</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $index => $line)
                        @php($lineLocked = filled($line['id'] ?? null) && in_array((int) $line['id'], $lockedLineIds, true))
                        <tr wire:key="line-{{ $line['_key'] }}-{{ $index }}">
                            <td class="num whitespace-nowrap">
                                {{ $index + 1 }}
                                @if ($lineLocked)
                                    <x-icon name="lock" class="ml-1 inline text-mill" :title="$lockedLineNotes[(int) $line['id']] ?? 'Baris terkunci'" />
                                    <span class="sr-only">{{ $lockedLineNotes[(int) $line['id']] ?? 'Baris terkunci' }}</span>
                                @endif
                            </td>
                            @foreach ($lineFields as $field)
                                <td @class(['min-w-72' => ($field['type'] ?? '') === 'material', 'min-w-40' => ($field['type'] ?? '') === 'select', 'min-w-28' => ! in_array($field['type'] ?? '', ['material', 'select'], true)])>
                                    @include('livewire.transaksi.partials.field', [
                                        'field' => isset($field['rowField']) ? [...$field, ...$field['rowField']($line)] : $field,
                                        'model' => 'lines.'.$index.'.'.$field['name'],
                                        'disabled' => ! $canEdit || $lineLocked,
                                        'hideLabel' => true,
                                        'rowKey' => $line['_key'],
                                        'error' => $errors->first('lines.'.$index.'.'.$field['name']),
                                    ])
                                </td>
                            @endforeach
                            @if ($showLineInfo)
                                <td class="min-w-48 type-small">
                                    {{ $lineInfos[$index] ?? '' }}
                                    @if (! empty($lineWarnings[$index]))
                                        <span class="block text-watch">{{ $lineWarnings[$index] }}</span>
                                    @endif
                                    @if ($line['_suggested'] ?? false)
                                        <span class="block text-watch">Berat diusulkan dari berat per lembar. Periksa dan sesuaikan dengan hasil timbang.</span>
                                    @endif
                                </td>
                            @endif
                            <td>
                                <div class="flex items-center gap-1">
                                    @if ($canToggleLineLock && filled($line['id'] ?? null))
                                        <x-button wire:click="toggleLineLock({{ (int) $line['id'] }})" wire:loading.attr="disabled" wire:target="toggleLineLock" class="h-8 px-3">
                                            <x-icon :name="$lineLocked ? 'lock-open' : 'lock'" />
                                            <span class="sr-only">{{ $lineLocked ? 'Buka kunci' : 'Kunci' }} baris {{ $index + 1 }}</span>
                                        </x-button>
                                    @endif
                                    @if ($canEdit && ! $lineLocked)
                                        <x-button wire:click="removeLine({{ $index }})" class="h-8 px-3">
                                            <x-icon name="trash-2" />
                                            <span class="sr-only">Hapus baris {{ $index + 1 }}</span>
                                        </x-button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>

            @if ($lockedLineIds !== [] && $lockedLinesFootnote && ($canEdit || $canToggleLineLock))
                <p class="mt-3 type-small">{{ $lockedLinesFootnote }}</p>
            @endif

            @if ($canEdit)
                <div class="mt-4">
                    <x-button wire:click="addLine">
                        <x-icon name="plus" />
                        Tambah baris
                    </x-button>
                </div>
            @endif
        </x-panel>

        @if ($canEdit || ($isPosted && $canVoid))
            <x-panel>
                <div class="flex flex-col gap-4">
                    @if ($canEdit && $isStockDocument && $canVoid)
                        <x-input
                            label="Alasan bila stok menjadi minus"
                            name="negativeReason"
                            wire:model="negativeReason"
                            hint="Hanya super user. Kosongkan bila stok cukup. Finalisasi yang membuat stok minus ditolak tanpa alasan ini."
                            maxlength="160"
                            autocomplete="off"
                        />
                    @endif

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($canEdit)
                            @if ($isPosted)
                                <x-button
                                    type="button"
                                    variant="primary"
                                    wire:click="save"
                                    wire:loading.attr="disabled"
                                    confirm="{{ $stockNote }}"
                                    confirm-title="Simpan perubahan"
                                    confirm-label="Simpan"
                                >Simpan perubahan</x-button>
                            @else
                                <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Simpan draft</x-button>
                            @endif
                        @endif

                        @if ($canPost)
                            <x-button
                                type="button"
                                variant="primary"
                                wire:click="post"
                                wire:loading.attr="disabled"
                                confirm="Dokumen mendapat nomor final{{ $isStockDocument ? ' dan stok langsung berubah' : '' }}. Mengubah dokumen setelah ini butuh hak khusus."
                                confirm-title="Finalkan {{ strtolower($title) }}"
                                confirm-label="Finalkan"
                            >Finalkan</x-button>
                        @endif

                        @if ($canEdit && $isDraft && ! $isNew)
                            <x-button
                                type="button"
                                variant="danger"
                                wire:click="discard"
                                confirm="Draft dihapus permanen. Dokumen yang sudah final tidak bisa dihapus."
                                confirm-title="Hapus draft"
                                confirm-label="Hapus"
                                confirm-danger
                                class="ml-auto"
                            >
                                <x-icon name="trash-2" />
                                Hapus draft
                            </x-button>
                        @endif
                    </div>

                    @if ($isPosted && $canVoid)
                        <div class="flex flex-wrap items-end gap-2 border-t border-rule pt-4">
                            <x-input label="Alasan membatalkan" name="reason" wire:model="reason" class="w-full sm:w-96" maxlength="160" autocomplete="off" />
                            <x-button
                                type="button"
                                variant="danger"
                                wire:click="void"
                                confirm="Dokumen {{ $document?->doc_no }} dibatalkan{{ $isStockDocument ? ' dan gerakan stoknya dibalik' : '' }}. Tindakan ini tercatat di log audit dan tidak bisa dikembalikan."
                                confirm-title="Batalkan dokumen"
                                confirm-label="Batalkan"
                                confirm-danger
                            >Batalkan dokumen</x-button>
                        </div>
                    @endif
                </div>
            </x-panel>
        @endif
    </form>

    @if ($extraView)
        <div class="mt-6">
            @include($extraView, ['document' => $document, 'extra' => $extra])
        </div>
    @endif
</div>
