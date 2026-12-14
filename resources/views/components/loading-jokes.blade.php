{{--
    Layar tunggu dengan candaan. Logikanya di resources/js/loading-jokes.js: muncul bila permintaan
    ke server lebih dari 0,6 detik, menutup klik supaya tombol tidak terpencet dua kali.
--}}
<div
    x-data="loadingJokes"
    x-show="visible"
    x-cloak
    x-transition.opacity.duration.200ms
    class="fixed inset-0 z-[45] flex items-center justify-center bg-graphite/30 p-4"
    role="status"
    aria-live="polite"
>
    <div class="w-full max-w-sm rounded-panel border border-rule bg-sheet p-6 shadow-overlay">
        <p class="type-body font-semibold">Sebentar ya, sedang diproses…</p>
        <div class="loading-bar mt-3" aria-hidden="true"></div>
        <p class="mt-4 min-h-12 type-body text-mill" x-text="joke"></p>
    </div>
</div>
