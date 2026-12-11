@php($logoHeight = 62)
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
