@php
    $type = $field['type'] ?? 'text';
    $id = 'f-'.str_replace('.', '-', $model);
    $hideLabel ??= false;
    $rowKey ??= null;
    $required = (bool) ($field['required'] ?? false);
    $live = $field['live'] ?? false;
    $noOptions = isset($field['emptyText']) && empty($field['options'] ?? []);
    $inputClasses = 'w-full rounded-control border bg-sheet px-3 type-body text-graphite disabled:bg-ingot disabled:text-mill '.($error ? 'border-critical' : 'border-rule');
@endphp

{{-- Catatan biasanya panjang, jadi selalu mengisi satu baris penuh di grid header. --}}
<div @class(['sm:col-span-2 lg:col-span-3' => $type === 'textarea' && ! $hideLabel])>
    @unless ($hideLabel)
        <label for="{{ $id }}" class="mb-1 block type-body font-semibold">{{ $field['label'] }}@if ($required) <x-required-mark />@endif</label>
    @endunless

    @if ($type === 'material')
        {{-- Kunci memuat nomor urut dan _key baris, supaya setelah baris di atasnya dihapus pemilih dibuat ulang dengan nilai baris yang benar. --}}
        <livewire:transaksi.material-picker wire:model="{{ $model }}" :key="$id.'-'.$rowKey" :disabled="$disabled" :error="$error" />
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
            rows="3"
            wire:model="{{ $model }}"
            @disabled($disabled)
            @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
            @if ($error) aria-invalid="true" @endif
            @if ($required) aria-required="true" @endif
            class="py-2 {{ $inputClasses }}"
        ></textarea>
    @elseif ($type === 'number')
        @php
            $nonNegative = collect((array) ($field['rules'] ?? []))->contains(fn ($rule) => is_string($rule) && preg_match('/^(min:(0|[1-9]\d*)|gt:\d+)$/', $rule));
        @endphp
        {{-- Angka berformat Indonesia (1.245,5). Server tetap menerima nilai mentah, lihat x-decimal-field. --}}
        @if ($live)
            <x-decimal-field
                :id="$id"
                :step="$field['step'] ?? null"
                :min="$nonNegative ? 0 : null"
                :disabled="$disabled ? true : null"
                :aria-label="$hideLabel ? $field['label'] : null"
                :aria-invalid="$error ? 'true' : null"
                :aria-required="$required ? 'true' : null"
                :class="'h-10 text-right num '.$inputClasses"
                wire:model.blur="{{ $model }}"
            />
        @else
            <x-decimal-field
                :id="$id"
                :step="$field['step'] ?? null"
                :min="$nonNegative ? 0 : null"
                :disabled="$disabled ? true : null"
                :aria-label="$hideLabel ? $field['label'] : null"
                :aria-invalid="$error ? 'true' : null"
                :aria-required="$required ? 'true' : null"
                :class="'h-10 text-right num '.$inputClasses"
                wire:model="{{ $model }}"
            />
        @endif
    @else
        @if ($live)
            <input
                id="{{ $id }}"
                type="{{ $type === 'date' ? 'date' : 'text' }}"
                wire:model.blur="{{ $model }}"
                @disabled($disabled)
                autocomplete="off"
                @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                class="h-10 {{ $inputClasses }}"
            >
        @else
            <input
                id="{{ $id }}"
                type="{{ $type === 'date' ? 'date' : 'text' }}"
                wire:model="{{ $model }}"
                @disabled($disabled)
                autocomplete="off"
                @if ($hideLabel) aria-label="{{ $field['label'] }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                class="h-10 {{ $inputClasses }}"
            >
        @endif
    @endif

    @if (! empty($field['suffix']))
        <p @class(['mt-0.5 text-right type-small', 'text-watch' => $field['suffixWarning'] ?? false])>{{ $field['suffix'] }}</p>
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
