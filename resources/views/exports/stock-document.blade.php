@php
    $l = $doc['labels'];
    $c = $doc['company'];
    $lang = 'id';
    $columns = $doc['columns'];
    $firstSum = collect($columns)->search(fn ($column) => $column['sum'] ?? false);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }} {{ $doc['reference'] }}</title>
    @include('exports.partials.styles')
</head>
<body>
    @include('exports.partials.chrome', ['reference' => $doc['reference']])

    @include('exports.partials.letterhead')

    <div class="title-box">{{ $doc['title'] }}</div>

    <table style="margin-top: 16px;">
        <tr>
            <td style="width: 52%; padding-right: 10px; vertical-align: top;">
                @foreach ($doc['blocks'] as $block)
                    <div class="section-label" @if (! $loop->first) style="margin-top: 8px;" @endif>{{ $block['heading'] }}</div>
                    <div class="box">
                        @foreach ($block['lines'] as $line)
                            @if ($loop->first)
                                <div class="supplier-name">{{ $line }}</div>
                            @else
                                <div class="muted">{{ $line }}</div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </td>
            <td style="width: 48%; vertical-align: top;">
                <div class="section-label">{{ $l['details'] }}</div>
                <div class="box">
                    <table class="kv">
                        @foreach ($doc['details'] as [$label, $value])
                            <tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr>
                        @endforeach
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th style="width: {{ $column['width'] }}%; @if ($column['align'] === 'left') text-align: left; @endif">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($doc['rows'] as $row)
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    @foreach ($columns as $column)
                        @php($value = $row[$column['key']] ?? null)
                        @php($class = match ($column['align']) { 'right' => 'num', 'center' => 'ctr', default => '' })
                        <td class="{{ $class }}">
                            @if ($column['format'] === 'material' && $value !== null)
                                <div class="spec">{{ $value[0] }}</div>
                                <div class="form">{{ $value[1] }}</div>
                            @else
                                {{ $format->cell($value, $column['format']) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @if ($firstSum !== false)
            <tfoot>
                <tr>
                    <td colspan="{{ $firstSum }}" style="text-align: right; letter-spacing: 1px;">{{ $l['total'] }}</td>
                    @foreach ($columns as $index => $column)
                        @continue($index < $firstSum)
                        <td class="num">
                            @if ($column['sum'] ?? false)
                                {{ $format->cell(collect($doc['rows'])->sum(fn ($row) => (float) ($row[$column['key']] ?? 0)), $column['format']) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>

    @if ($doc['summary'] !== [])
        <table style="margin-top: 12px; width: 52%; margin-left: 48%;">
            @foreach ($doc['summary'] as [$label, $value, $kind])
                <tr>
                    <td class="muted" style="padding: 3px 0;">{{ $label }}</td>
                    <td style="text-align: right; font-weight: bold; padding: 3px 0;">{{ $format->cell($value, $kind) }}{{ $kind === 'kg' ? ' kg' : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (filled($doc['notes']))
        <div class="notes">
            <div class="muted" style="font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; margin-bottom: 4px;">{{ mb_strtoupper($l['notes']) }}</div>
            <div class="body">{{ $doc['notes'] }}</div>
        </div>
    @endif

    @if ($doc['signatures'] !== [])
    <table class="sign">
        <tr>
            @foreach ($doc['signatures'] as $label)
                <td style="width: {{ round(100 / (count($doc['signatures']) * 2 - 1), 2) }}%;">
                    <div class="who">{{ $label }}</div>
                    <div class="space"></div>
                    <div class="line">&nbsp;</div>
                </td>
                @unless ($loop->last)
                    <td style="width: {{ round(100 / (count($doc['signatures']) * 2 - 1), 2) }}%;"></td>
                @endunless
            @endforeach
        </tr>
    </table>
    @endif
</body>
</html>
