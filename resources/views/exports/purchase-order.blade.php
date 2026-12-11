@php
    $l = $po['labels'];
    $c = $po['company'];
    $lang = $po['language'];
    $details = array_values(array_filter([
        [$l['po_no'], $po['header']['po_no']],
        [$l['contract_no'], $po['header']['contract_no']],
        [$l['date'], $po['header']['date']],
        $po['header']['etd'] ? [$l['etd'], $po['header']['etd']] : null,
        [$l['currency'], $po['header']['currency']],
        $po['header']['payment_terms'] ? [$l['payment'], $po['header']['payment_terms']] : null,
        $po['header']['lc_no'] ? [$l['lc_no'], $po['header']['lc_no']] : null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <title>{{ $l['title'] }} {{ $po['header']['po_no'] }}</title>
    @include('exports.partials.styles')
    <style>
        .po-items th, .po-items td { padding: 7px 4px; font-size: 9px; }
        .po-items tfoot td { font-size: 10px; }
    </style>
</head>
<body>
    @include('exports.partials.chrome', ['reference' => $po['header']['po_no']])

    @include('exports.partials.letterhead')

    <div class="title-box">{{ $l['title'] }}</div>

    <table style="margin-top: 16px;">
        <tr>
            <td style="width: 52%; padding-right: 10px;">
                <div class="section-label">{{ $l['supplier'] }}</div>
                <div class="box">
                    <div class="supplier-name">{{ $po['supplier']['name'] }}</div>
                    <div class="muted">
                        {{ $po['supplier']['country'] }}<br>
                        @if ($po['supplier']['contact']){{ $l['attn'] }} {{ $po['supplier']['contact'] }}<br>@endif
                        @if ($po['supplier']['email']){{ $po['supplier']['email'] }}<br>@endif
                        @if ($po['supplier']['phone']){{ $po['supplier']['phone'] }}@endif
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

    <table class="items po-items">
        <thead>
            <tr>
                <th style="width: 5%;">{{ $l['no'] }}</th>
                <th style="width: 16%; text-align: left;">{{ $l['division'] }}</th>
                <th style="width: 7%;">{{ $l['type'] }}</th>
                <th style="width: 13%;">{{ $l['size'] }}</th>
                <th style="width: 8%;">{{ $l['alloy'] }}</th>
                <th style="width: 7%;">{{ $l['temper'] }}</th>
                <th style="width: 12%;">{{ $l['quantity'] }}</th>
                <th style="width: 16%;">{{ sprintf($l['unit_price'], $po['currency']) }}</th>
                <th style="width: 16%;">{{ sprintf($l['amount'], $po['currency']) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($po['lines'] as $line)
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    <td class="ctr">{{ $line['no'] }}</td>
                    <td>{{ $line['division'] }}</td>
                    <td class="ctr">{{ $line['type'] }}</td>
                    <td class="ctr" style="white-space: nowrap;">{{ $line['size'] }}</td>
                    <td class="ctr">{{ $line['alloy'] }}</td>
                    <td class="ctr">{{ $line['temper'] }}</td>
                    <td class="num">{{ $format->number($line['quantity'], $lang, 3) }}</td>
                    <td class="num">{{ $line['price'] === null ? '-' : $format->number($line['price'], $lang, 2) }}</td>
                    <td class="num">{{ $line['amount'] === null ? '-' : $format->number($line['amount'], $lang, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" style="text-align: right; letter-spacing: 1px;">{{ $l['total'] }}</td>
                <td class="num">{{ $format->number($po['total_quantity'], $lang, 3) }}</td>
                <td></td>
                <td class="num">{{ $po['total_amount'] === null ? '-' : $po['currency'].' '.$format->number($po['total_amount'], $lang, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @if (filled($po['notes']))
        <div class="notes">
            <div class="muted" style="font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; margin-bottom: 4px;">{{ mb_strtoupper($l['notes']) }}</div>
            <div class="body">{{ $po['notes'] }}</div>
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
