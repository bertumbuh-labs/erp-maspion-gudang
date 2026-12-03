@php
    $type = $field['type'] ?? 'text';
    $id = 'f-'.str_replace('.', '-', $model);
    $hideLabel ??= false;
    $required = (bool) ($field['required'] ?? false);
    $live = $field['live'] ?? false;
    $noOptions = isset($field['emptyText']) && empty($field['options'] ?? []);
    $inputClasses = 'w-full rounded-control border bg-sheet px-3 type-body text-graphite disabled:bg-ingot disabled:text-mill '.($error ? 'border-critical' : 'border-rule');
@endphp

<div>
    @unless ($hideLabel)
        <label for="{{ $id }}" class="mb-1 block type-body font-semibold">{{ $field['label'] }}@if ($required) <x-required-mark />@endif</label>
    @endunless

    @if ($type === 'material')
        <livewire:transaksi.material-picker wire:model="{{ $model }}" :key="$id" :disabled="$disabled" :error="$error" />
    @elseif ($type === 'select')
        @php
            $options = $field['options'] ?? [];
            $current = (string) (data_get($this, $model) ?? '');
            $selectDisabled = $disabled || $noOptions;
            $remountKey = $id.'-'.md5(json_encode([$options, $selectDisabled, $noOptions]));
        @endphp
        {{-- Choices.js mengubah DOM sendiri. Kunci berubah bila pilihan atau status aktif berubah, sehingga dibuat ulang. --}}
        <div
            wire:ignore
            wire:key="{{ $remountKey }}"
            x-data="choicesSelect(@js($model), @js(count($options) > 7))"
            @if ($error) class="has-error" @endif
        >
            <select
                id="{{ $id }}"
                x-ref="select"
                @disabled($selectDisabled)
                @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
            >
                <option value="" @selected($current === '')>{{ $noOptions ? $field['emptyText'] : ($field['placeholder'] ?? 'Pilih…') }}</option>
                @foreach ($options as $value => $label)
                    <option value="{{ $value }}" @selected($current === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @elseif ($type === 'textarea')
        <textarea
            id="{{ $id }}"
            rows="2"
            wire:model="{{ $model }}"
            @disabled($disabled)
            @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
            @if ($error) aria-invalid="true" @endif
            @if ($required) aria-required="true" @endif
            class="py-2 {{ $inputClasses }}"
        ></textarea>
    @else
        @if ($live)
            <input
                id="{{ $id }}"
                type="{{ $type === 'number' ? 'number' : ($type === 'date' ? 'date' : 'text') }}"
                @if ($type === 'number') step="{{ $field['step'] ?? 'any' }}" inputmode="decimal" @endif
                wire:model.blur="{{ $model }}"
                @disabled($disabled)
                autocomplete="off"
                @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                class="h-10 {{ $inputClasses }} {{ $type === 'number' ? 'text-right num' : '' }}"
            >
        @else
            <input
                id="{{ $id }}"
                type="{{ $type === 'number' ? 'number' : ($type === 'date' ? 'date' : 'text') }}"
                @if ($type === 'number') step="{{ $field['step'] ?? 'any' }}" inputmode="decimal" @endif
                wire:model="{{ $model }}"
                @disabled($disabled)
                autocomplete="off"
                @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                class="h-10 {{ $inputClasses }} {{ $type === 'number' ? 'text-right num' : '' }}"
            >
        @endif
    @endif

    @if (! $hideLabel && ! empty($field['hint']))
        <p class="mt-1 type-small">{{ $field['hint'] }}</p>
    @endif

    @if ($error)
        <p class="mt-1 flex items-start gap-1 type-small text-critical!" role="alert">
            <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
