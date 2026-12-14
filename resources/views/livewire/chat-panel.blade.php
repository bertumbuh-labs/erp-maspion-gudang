<div
    x-data="{ open: $persist(false).as('chat-open'), stick: true }"
    x-init="
        if (open) { $wire.setOpen(true); }
        $nextTick(() => {
            const log = $refs.log;
            log.addEventListener('scroll', () => { stick = log.scrollHeight - log.scrollTop - log.clientHeight < 80; });
            new MutationObserver(() => { if (stick) { log.scrollTop = log.scrollHeight; } }).observe(log, { childList: true, subtree: true });
        });
    "
    x-on:keydown.escape.window="if (open) { open = false; $wire.$set('open', false, false); }"
    x-on:panel-open.window="if ($event.detail !== 'chat' && open) { open = false; $wire.$set('open', false, false); }"
    x-on:chat-updated.window="stick = true; $nextTick(() => $refs.log && ($refs.log.scrollTop = $refs.log.scrollHeight))"
>
    {{-- Polling: cepat selagi panel terbuka, lambat selagi tertutup (hanya untuk penanda belum dibaca) --}}
    <template x-if="open"><div class="hidden" wire:poll.4s="refresh"></div></template>
    <template x-if="! open"><div class="hidden" wire:poll.30s="refresh"></div></template>

    {{-- Tombol melayang --}}
    <button
        type="button"
        x-show="! open"
        x-on:click="open = true; stick = true; $dispatch('panel-open', 'chat'); $wire.setOpen(true).then(() => $nextTick(() => { $refs.log.scrollTop = $refs.log.scrollHeight; $refs.body && $refs.body.focus(); }))"
        class="fixed right-4 bottom-4 z-30 inline-flex h-12 items-center gap-2 rounded-panel border border-anodize bg-anodize px-4 type-body font-semibold text-on-anodize shadow-overlay"
        aria-haspopup="dialog"
        x-bind:aria-expanded="open.toString()"
    >
        <x-icon name="messages-square" :size="20" />
        Chat Room
        @if ($unread > 0)
            <span class="inline-flex min-w-6 items-center justify-center rounded-full bg-watch px-1.5 type-small font-semibold text-on-anodize" role="status">
                <span class="sr-only">Belum dibaca: </span>{{ $unread > 99 ? '99+' : $unread }}
            </span>
        @endif
    </button>

    {{-- Panel di sisi kanan --}}
    <section
        x-show="open"
        x-cloak
        role="dialog"
        aria-label="Chat Room"
        class="fixed inset-y-0 right-0 z-40 flex w-full flex-col border-l border-rule bg-sheet shadow-overlay sm:w-[420px]"
    >
        <header class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-rule px-4">
            <h2 class="type-section-title">Chat Room <span class="font-normal text-mill">· Semua user</span></h2>
            <button type="button" class="flex size-10 items-center justify-center rounded-control text-mill" x-on:click="open = false; $wire.$set('open', false, false)" aria-label="Tutup Chat Room">
                <x-icon name="x" :size="20" />
            </button>
        </header>

        <div class="flex shrink-0 gap-1 border-b border-rule px-4 py-2" role="tablist">
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === 'semua' ? 'true' : 'false' }}"
                wire:click="showTab('semua')"
                @class([
                    'rounded-control px-3 py-1 type-body',
                    'bg-anodize-soft font-semibold' => $tab === 'semua',
                    'text-mill' => $tab !== 'semua',
                ])
            >Semua</button>
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === 'tersimpan' ? 'true' : 'false' }}"
                wire:click="showTab('tersimpan')"
                @class([
                    'inline-flex items-center gap-1 rounded-control px-3 py-1 type-body',
                    'bg-anodize-soft font-semibold' => $tab === 'tersimpan',
                    'text-mill' => $tab !== 'tersimpan',
                ])
            ><x-icon name="star" />Tersimpan</button>
        </div>

        <div x-ref="log" class="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
            @forelse ($messages as $message)
                @php($mine = $message->user_id === $currentUserId)
                @php($saved = isset($savedIds[$message->id]))
                <div wire:key="chat-message-{{ $tab }}-{{ $message->id }}" @class(['flex flex-col', 'items-end' => $mine, 'items-start' => ! $mine])>
                    <div @class([
                        'max-w-[85%] rounded-panel px-3 py-2 type-body',
                        'bg-anodize-soft' => $mine,
                        'border border-rule bg-sheet' => ! $mine,
                    ])>
                        @unless ($mine)
                            <p class="type-small font-semibold">
                                {{ $message->senderName() }}
                                @if ($message->isFromAssistant())
                                    <span class="ml-1 rounded-control border border-rule px-1 font-normal text-mill">Asisten</span>
                                @endif
                            </p>
                        @endunless
                        @if ($message->isFromAssistant())
                            <div class="break-words [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_ol]:my-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:mb-2 [&_p:last-child]:mb-0 [&_table]:my-2 [&_table]:w-full [&_td]:border [&_td]:px-2 [&_td]:py-1 [&_th]:border [&_th]:px-2 [&_th]:py-1 [&_th]:text-left [&_ul]:my-2 [&_ul]:list-disc [&_ul]:pl-5">
                                {!! \Illuminate\Support\Str::markdown($message->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                            </div>
                        @else
                            <p class="break-words whitespace-pre-line">{{ $message->body }}</p>
                        @endif
                    </div>
                    <div class="mt-1 flex items-center gap-1 type-small text-mill">
                        <span>{{ $message->created_at->isToday() ? $message->created_at->format('H:i') : $message->created_at->format('d/m H:i') }}</span>
                        <button
                            type="button"
                            wire:click="toggleSaved({{ $message->id }})"
                            class="flex size-6 items-center justify-center rounded-control"
                            aria-pressed="{{ $saved ? 'true' : 'false' }}"
                            aria-label="{{ $saved ? 'Lepas simpan pesan' : 'Simpan pesan' }}"
                            title="{{ $saved ? 'Lepas simpan' : 'Simpan pesan supaya tidak dihapus otomatis' }}"
                        >
                            <x-icon name="star" @class(['fill-current text-watch' => $saved]) />
                        </button>
                    </div>
                </div>
            @empty
                <p class="type-body text-mill">
                    @if ($tab === 'tersimpan')
                        Belum ada pesan tersimpan. Tekan bintang di bawah pesan untuk menyimpannya.
                    @else
                        Belum ada pesan. Mulai obrolan di sini.
                    @endif
                </p>
            @endforelse

            @if ($assistantAnswering)
                <div class="mr-8 rounded-panel border border-rule bg-sheet px-3 py-2 type-small" role="status">{{ $assistantName }} sedang mengetik...</div>
            @endif
        </div>

        <form
            wire:submit="send"
            class="shrink-0 border-t border-rule p-4"
        >
            <label for="chat-body" class="sr-only">Pesan</label>
            <div class="flex items-end gap-2">
                <textarea
                    id="chat-body"
                    x-ref="body"
                    wire:model="body"
                    rows="2"
                    maxlength="{{ config('erp.chat.max_message_length') }}"
                    placeholder="Tulis pesan. Ketik @ai atau @bantuan untuk bertanya ke asisten."
                    class="max-h-32 min-h-10 w-full resize-none rounded-control border border-rule bg-sheet px-3 py-2 type-body text-graphite"
                    x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit(); }"
                ></textarea>
                <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="send" aria-label="Kirim pesan">
                    <x-icon name="send" />
                    Kirim
                </x-button>
            </div>
        </form>
    </section>
</div>
