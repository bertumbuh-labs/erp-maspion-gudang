<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <h1 class="type-page-title">Dashboard</h1>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <x-refresh-button />
            <div class="flex items-center gap-2">
                <label for="warehouse-filter" class="type-body">Gudang:</label>
                <select id="warehouse-filter" wire:model.live="warehouse" class="h-10 rounded-control border border-rule bg-sheet px-3 type-body">
                    <option value="all">Semua</option>
                    @foreach ($warehouses as $item)
                        <option value="{{ $item->code }}">{{ $item->code }}</option>
                    @endforeach
                </select>
            </div>
            <p class="type-body num text-mill">Per {{ \App\Support\Fmt::date(now()) }}</p>
        </div>
    </header>

    <div class="flex flex-col gap-6">
        <livewire:dashboard.stock-endurance :warehouse="$warehouse" lazy />

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
            <div class="min-w-0 xl:col-span-3"><livewire:dashboard.action-items :warehouse="$warehouse" lazy /></div>
            <div class="min-w-0 xl:col-span-2"><livewire:dashboard.arrivals :warehouse="$warehouse" lazy /></div>
        </div>

        <livewire:dashboard.monthly-usage :warehouse="$warehouse" lazy />

        <livewire:dashboard.contract-balances :warehouse="$warehouse" lazy />
    </div>
</div>
