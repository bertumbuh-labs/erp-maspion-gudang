@php
    $l = $receipt['labels'];
    $c = $receipt['company'];
    $lang = $receipt['language'];
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <title>{{ $l['title'] }} {{ $receipt['header']['doc_no'] }}</title>
    @include('exports.partials.styles')
</head>
<body>
    @include('exports.partials.chrome', ['reference' => $receipt['header']['doc_no']])

    @include('exports.partials.letterhead')

    <div class="title-box">{{ $l['title'] }}</div>

    <table style="margin-top: 16px;">
        <tr>
            <td style="width: 52%; padding-right: 10px;">
                <div class="section-label">{{ $l['warehouse'] }}</div>
                <div class="box">
                    <div class="supplier-name">{{ $receipt['warehouse']['name'] }}</div>
                    <div class="muted">
                        @if ($receipt['warehouse']['location']){{ $receipt['warehouse']['location'] }}<br>@endif
                        @if ($receipt['supplier']){{ $l['from'] }}: {{ $receipt['supplier'] }}@endif
                    </div>
                </div>
            </td>
            <td style="width: 48%;">
                <div class="section-label">{{ $l['details'] }}</div>
                <div class="box">
                    <table class="kv">
                        @foreach ($details as [$label, $value])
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
                <th style="width: 5%;">{{ $l['no'] }}</th>
                <th style="text-align: left; width: 29%;">{{ $l['description'] }}</th>
                <th style="width: 14%;">{{ $l['contract'] }}</th>
                <th style="width: 8%;">{{ $l['pieces'] }}</th>
                <th style="width: 14%;">{{ $l['packing'] }}</th>
                <th style="width: 14%;">{{ $l['received'] }}</th>
                <th style="width: 8%;">{{ $l['variance'] }}</th>
                <th style="width: 8%;">{{ $l['quality'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receipt['lines'] as $line)
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    <td class="ctr">{{ $line['no'] }}</td>
                    <td>
                        <div class="spec">{{ $line['description'] }}</div>
                        <div class="form">{{ $line['form'] }}@if (filled($line['quality_note'])) &middot; {{ $line['quality_note'] }}@endif</div>
                    </td>
                    <td class="ctr">{{ $line['contract'] ?? '-' }}</td>
                    <td class="num">{{ $line['pieces'] === null ? '-' : $format->number($line['pieces'], $lang, 0) }}</td>
                    <td class="num">{{ $line['packing'] === null ? '-' : $format->number($line['packing'], $lang, 3) }}</td>
                    <td class="num">{{ $format->number($line['received'], $lang, 3) }}</td>
                    <td class="num" @if ($line['exceeds']) style="font-weight: bold;" @endif>
                        @if ($line['variance'] === null)-@else{{ $format->number($line['variance'], $lang, 2) }}%@if ($line['exceeds'])*@endif @endif
                    </td>
                    <td class="ctr">{{ $line['quality_label'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" style="text-align: right; letter-spacing: 1px;">{{ $l['total'] }}</td>
                <td class="num">{{ $receipt['total_pieces'] === null ? '-' : $format->number($receipt['total_pieces'], $lang, 0) }}</td>
                <td class="num">{{ $receipt['total_packing'] === null ? '-' : $format->number($receipt['total_packing'], $lang, 3) }}</td>
                <td class="num">{{ $format->number($receipt['total_received'], $lang, 3) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    @if (collect($receipt['lines'])->contains('exceeds', true))
        <div class="muted" style="margin-top: 6px; font-size: 8.5px;">* {{ sprintf($l['tolerance'], $format->number($receipt['tolerance'], $lang, 2)) }}</div>
    @endif

    @if ($receipt['total_reject'] > 0)
        <div class="muted" style="margin-top: 6px; font-size: 9px;">
            {{ $l['good'] }}: {{ $format->number($receipt['total_received'] - $receipt['total_reject'], $lang, 3) }} kg
            &nbsp;&nbsp;|&nbsp;&nbsp;
            {{ $l['reject'] }}: {{ $format->number($receipt['total_reject'], $lang, 3) }} kg
        </div>
    @endif

    @if (filled($receipt['notes']))
        <div class="notes">
            <div class="muted" style="font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; margin-bottom: 4px;">{{ mb_strtoupper($l['notes']) }}</div>
            <div class="body">{{ $receipt['notes'] }}</div>
        </div>
    @endif

    <table class="sign">
        <tr>
            <td style="width: 34%;">
                <div class="who">{{ $l['warehouse_officer'] }}</div>
                <div class="space"></div>
                <div class="line">&nbsp;</div>
            </td>
            <td style="width: 32%;"></td>
            <td style="width: 34%;">
                <div class="who">{{ $l['acknowledged'] }}</div>
                <div class="space"></div>
                <div class="line">&nbsp;</div>
            </td>
        </tr>
    </table>
</body>
</html>
