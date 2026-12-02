<div
    x-data="{ open: $persist(false).as('ai-help-open') }"
    x-on:keydown.escape.window="open = false"
    x-on:ai-help-updated.window="$nextTick(() => $refs.log && ($refs.log.scrollTop = $refs.log.scrollHeight))"
    x-effect="open && $nextTick(() => $refs.log && ($refs.log.scrollTop = $refs.log.scrollHeight))"
>
    {{-- Tombol melayang --}}
    <button
        type="button"
        x-show="! open"
        x-on:click="open = true; $nextTick(() => $refs.question && $refs.question.focus())"
        class="fixed right-4 bottom-4 z-30 inline-flex h-12 items-center gap-2 rounded-panel border border-anodize bg-anodize px-4 type-body font-semibold text-on-anodize shadow-overlay"
        aria-haspopup="dialog"
        x-bind:aria-expanded="open.toString()"
    >
        <x-icon name="message-circle" :size="20" />
        AI Help
    </button>

    {{-- Panel di sisi kanan --}}
    <section
        x-show="open"
        x-cloak
        role="dialog"
        aria-label="AI Help"
        class="fixed inset-y-0 right-0 z-40 flex w-full flex-col border-l border-rule bg-sheet shadow-overlay sm:w-[420px]"
    >
        <header class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-rule px-4">
            <div class="min-w-0">
                <h2 class="type-section-title">AI Help</h2>
                <p class="type-small">Tanya alur aplikasi atau minta bantu menghitung</p>
            </div>
            <div class="flex items-center gap-1">
                @if ($messages !== [])
                    <x-button
                        type="button"
                        class="h-8 px-2"
                        wire:click="clear"
                        confirm="Mulai percakapan baru? Riwayat percakapan ini akan dihapus."
                        confirm-title="Percakapan baru"
                        confirm-label="Hapus riwayat"
                    >
                        <x-icon name="rotate-ccw" />
                        Baru
                    </x-button>
                @endif
                <button type="button" class="flex size-10 items-center justify-center rounded-control text-mill" x-on:click="open = false" aria-label="Tutup AI Help">
                    <x-icon name="x" :size="20" />
                </button>
            </div>
        </header>

        <div x-ref="log" class="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
            @if ($messages === [])
                <div wire:loading.remove wire:target="send">
                    <p class="type-body">Halo, saya AI Help. Saya bisa menjelaskan alur aplikasi, arti pesan kesalahan, dan membantu menghitung berat bahan atau kebutuhan stok.</p>
                    <p class="mt-2 type-small">Saya tidak bisa melihat data stok atau dokumen Anda. Untuk itu buka halaman Stok atau Kartu stok.</p>

                    <p class="mt-4 mb-2 type-body font-semibold">Contoh pertanyaan</p>
                    <ul class="space-y-2">
                        @foreach ($suggestions as $suggestion)
                            <li>
                                <button
                                    type="button"
                                    class="w-full rounded-control border border-rule bg-sheet px-3 py-2 text-left type-body"
                                    x-on:click="$wire.question = @js($suggestion); $wire.send()"
                                >{{ $suggestion }}</button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach ($messages as $message)
                @if ($message['role'] === 'user')
                    <div class="ml-8 rounded-panel bg-anodize-soft px-3 py-2 type-body whitespace-pre-line">{{ $message['content'] }}</div>
                @else
                    <div class="mr-8 rounded-panel border border-rule bg-sheet px-3 py-2 type-body [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_ol]:my-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:mb-2 [&_p:last-child]:mb-0 [&_table]:my-2 [&_table]:w-full [&_td]:border [&_td]:px-2 [&_td]:py-1 [&_th]:border [&_th]:px-2 [&_th]:py-1 [&_th]:text-left [&_ul]:my-2 [&_ul]:list-disc [&_ul]:pl-5">
                        {!! \Illuminate\Support\Str::markdown($message['content'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                    </div>
                @endif
            @endforeach

            {{-- Pertanyaan yang sedang dijawab --}}
            <div wire:loading.flex wire:target="send" class="hidden flex-col gap-3">
                <div class="ml-8 rounded-panel bg-anodize-soft px-3 py-2 type-body whitespace-pre-line" x-text="$wire.question"></div>
                <div class="mr-8 rounded-panel border border-rule bg-sheet px-3 py-2 type-small" role="status">AI Help sedang menjawab...</div>
            </div>
        </div>

        <form
            wire:submit="send"
            class="shrink-0 border-t border-rule p-4"
            x-on:submit="$nextTick(() => $refs.log && ($refs.log.scrollTop = $refs.log.scrollHeight))"
        >
            <label for="ai-help-question" class="sr-only">Pertanyaan Anda</label>
            <div class="flex items-end gap-2">
                <textarea
                    id="ai-help-question"
                    x-ref="question"
                    wire:model="question"
                    rows="2"
                    maxlength="{{ config('erp.ai_help.max_question_length') }}"
                    placeholder="Tulis pertanyaan Anda"
                    class="max-h-32 min-h-10 w-full resize-none rounded-control border border-rule bg-sheet px-3 py-2 type-body text-graphite"
                    x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit(); }"
                ></textarea>
                <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="send" aria-label="Kirim pertanyaan">
                    <x-icon name="send" />
                    Kirim
                </x-button>
            </div>
            <p class="mt-2 type-small">Enter untuk kirim, Shift+Enter untuk baris baru. Jawaban AI bisa keliru, cek kembali di aplikasi untuk hal penting.</p>
        </form>
    </section>
</div>
