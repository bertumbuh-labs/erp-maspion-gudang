@php
    $l = $po['labels'];
    $c = $po['company'];
    $red = '#'.$c['colors']['red'];
    $deep = '#'.$c['colors']['deep'];
    $tint = '#'.$c['colors']['tint'];
    $lang = $po['language'];
    $logoHeight = 62;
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
    <style>
        @page { margin: 46px 42px 64px 42px; }
        * { box-sizing: border-box; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1f2326; line-height: 1.4; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }

        .topbar { position: fixed; top: -46px; left: -42px; right: -42px; height: 12px; background: {{ $red }}; }
        .topbar-deep { position: fixed; top: -34px; left: -42px; width: 38%; height: 4px; background: {{ $deep }}; }

        .brand-name { font-size: 22px; font-weight: bold; color: {{ $red }}; letter-spacing: 0.5px; margin: 0 0 4px 0; }
        .brand-meta { font-size: 8.5px; color: #59636a; line-height: 1.5; }
        .title-box { background: {{ $red }}; color: #fff; text-align: center; padding: 9px 12px; font-size: 15px; font-weight: bold; letter-spacing: 2px; margin-top: 14px; border-bottom: 3px solid {{ $deep }}; }

        .section-label { background: {{ $tint }}; color: {{ $deep }}; font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; padding: 5px 10px; border-bottom: 2px solid {{ $red }}; }
        .box { padding: 8px 10px 4px 10px; }
        .supplier-name { font-size: 12px; font-weight: bold; margin-bottom: 3px; }
        .muted { color: #59636a; }
        .kv td { padding: 2px 0; font-size: 9.5px; }
        .kv td.k { color: #59636a; width: 38%; }
        .kv td.v { font-weight: bold; }

        .items { margin-top: 18px; }
        .items th { background: {{ $deep }}; color: #fff; font-size: 8.5px; font-weight: bold; padding: 8px 8px; text-align: center; letter-spacing: 0.3px; border: 1px solid {{ $deep }}; }
        .items td { padding: 8px 8px; border-bottom: 1px solid #dfe3e6; font-size: 10px; }
        .items tr.alt td { background: #fdf6f6; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .ctr { text-align: center; }
        .items .spec { font-weight: bold; }
        .items .form { color: #59636a; font-size: 8.5px; margin-top: 1px; }
        .items tr { page-break-inside: avoid; }
        .items tfoot td { background: {{ $tint }}; color: {{ $deep }}; font-weight: bold; font-size: 11px; border-top: 2px solid {{ $red }}; border-bottom: 0; padding: 9px 8px; }

        .notes { margin-top: 16px; }
        .notes .body { padding: 8px 10px; border-left: 3px solid {{ $red }}; background: #fafafa; white-space: pre-line; }

        .sign { margin-top: 28px; page-break-inside: avoid; }
        .sign .who { font-weight: bold; text-align: center; }
        .sign .space { height: 62px; }
        .sign .line { border-top: 1px solid #59636a; text-align: center; font-size: 8.5px; color: #59636a; padding-top: 3px; }

        .footer { position: fixed; bottom: -40px; left: 0; right: 0; border-top: 2px solid {{ $red }}; padding-top: 5px; font-size: 7.5px; color: #59636a; }
        .page:before { content: counter(page); }
    </style>
</head>
<body>
    <div class="topbar"></div>
    <div class="topbar-deep"></div>

    <div class="footer">
        <table>
            <tr>
                <td>{{ sprintf($l['issued'], $c['name']) }}</td>
                <td style="text-align: right; white-space: nowrap;">{{ $po['header']['po_no'] }} &nbsp;|&nbsp; {{ $l['page'] }} <span class="page"></span></td>
            </tr>
        </table>
    </div>

    <table>
        <tr>
            @if ($c['logo'])
                <td style="width: {{ round($logoHeight * $c['logo_ratio']) + 16 }}px;">
                    <img src="{{ $c['logo'] }}" alt="{{ $c['name'] }}" style="height: {{ $logoHeight }}px; width: {{ round($logoHeight * $c['logo_ratio']) }}px;">
                </td>
            @endif
            <td style="padding-left: 6px;">
                <p class="brand-name">{{ $c['name'] }}</p>
                <div class="brand-meta">
                    {{ $c['address'] }}<br>
                    {{ $l['tel'] }} {{ $c['phone'] }}<br>
                    {{ $c['email'] }}
                </div>
            </td>
        </tr>
    </table>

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

    <table class="items">
        <thead>
            <tr>
                <th style="width: 6%;">{{ $l['no'] }}</th>
                <th style="text-align: left; width: 38%;">{{ $l['description'] }}</th>
                <th style="width: 16%;">{{ $l['quantity'] }}</th>
                <th style="width: 20%;">{{ sprintf($l['unit_price'], $po['currency']) }}</th>
                <th style="width: 20%;">{{ sprintf($l['amount'], $po['currency']) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($po['lines'] as $line)
                <tr class="{{ $loop->even ? 'alt' : '' }}">
                    <td class="ctr">{{ $line['no'] }}</td>
                    <td>
                        <div class="spec">{{ $line['description'] }}</div>
                        <div class="form">{{ $line['form'] }}</div>
                    </td>
                    <td class="num">{{ $format->number($line['quantity'], $lang, 3) }}</td>
                    <td class="num">{{ $line['price'] === null ? '-' : $format->number($line['price'], $lang, 2) }}</td>
                    <td class="num">{{ $line['amount'] === null ? '-' : $format->number($line['amount'], $lang, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align: right; letter-spacing: 1px;">{{ $l['total'] }}</td>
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
