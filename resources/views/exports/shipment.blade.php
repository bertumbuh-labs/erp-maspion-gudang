@php
    $l = $shipment['labels'];
    $c = $shipment['company'];
    $lang = $shipment['language'];
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <title>{{ $l['title'] }} {{ $shipment['header']['doc_no'] }}</title>
    @include('exports.partials.styles')
</head>
<body>
    @include('exports.partials.chrome', ['reference' => $shipment['header']['doc_no']])

    @include('exports.partials.letterhead')

    <div class="title-box">{{ $l['title'] }}</div>

    <table style="margin-top: 16px;">
        <tr>
            <td style="width: 52%; padding-right: 10px;">
                <div class="section-label">{{ $l['supplier'] }}</div>
                <div class="box">
                    <div class="supplier-name">{{ $shipment['supplier']['name'] }}</div>
                    <div class="muted">
                        {{ $shipment['supplier']['country'] }}<br>
                        @if ($shipment['supplier']['contact']){{ $l['attn'] }} {{ $shipment['supplier']['contact'] }}<br>@endif
                        @if ($shipment['supplier']['email']){{ $shipment['supplier']['email'] }}<br>@endif
                        @if ($shipment['supplier']['phone']){{ $shipment['supplier']['phone'] }}@endif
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
                <th style="width: 6%;">{{ $l['no'] }}</th>
                <th style="text-align: left; width: 36%;">{{ $l['description'] }}</th>
                <th style="width: 18%;">{{ $l['contract'] }}</th>
                <th style="width: 12%;">{{ $l['warehouse'] }}</th>
                <th style="width: 10%;">{{ $l['pieces'] }}</th>
                <th style="width: 18%;">{{ $l['quantity'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($shipment['lines'] as $line)
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    <td class="ctr">{{ $line['no'] }}</td>
                    <td>
                        <div class="spec">{{ $line['description'] }}</div>
                        <div class="form">{{ $line['form'] }}</div>
                    </td>
                    <td class="ctr">{{ $line['contract'] ?? '-' }}</td>
                    <td class="ctr">{{ $line['warehouse'] }}</td>
                    <td class="num">{{ $line['pieces'] === null ? '-' : $format->number($line['pieces'], $lang, 0) }}</td>
                    <td class="num">{{ $format->number($line['quantity'], $lang, 3) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" style="text-align: right; letter-spacing: 1px;">{{ $l['total'] }}</td>
                <td class="num">{{ $shipment['total_pieces'] === null ? '-' : $format->number($shipment['total_pieces'], $lang, 0) }}</td>
                <td class="num">{{ $format->number($shipment['total_quantity'], $lang, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    @if (filled($shipment['notes']))
        <div class="notes">
            <div class="muted" style="font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; margin-bottom: 4px;">{{ mb_strtoupper($l['notes']) }}</div>
            <div class="body">{{ $shipment['notes'] }}</div>
        </div>
    @endif

    <table class="sign">
        <tr>
            <td style="width: 60%;"></td>
            <td style="width: 40%;">
                <div class="who">{{ $c['name'] }}</div>
                <div class="space"></div>
                <div class="line">{{ $l['signature'] }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
