@php
    $red = '#'.$c['colors']['red'];
    $ink = '#1f2326';
    $slate = '#3f4a52';
    $soft = '#eef0f2';
    $line = '#d5d9dc';
@endphp
<style>
        @page { margin: 46px 42px 64px 42px; }
        * { box-sizing: border-box; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1f2326; line-height: 1.4; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }

        .topbar { position: fixed; top: -46px; left: -42px; right: -42px; height: 5px; background: {{ $red }}; }

        .brand-name { font-size: 20px; font-weight: bold; color: {{ $red }}; margin: 0 0 4px 0; }
        .brand-meta { font-size: 8.5px; color: #59636a; line-height: 1.5; }
        .title-box { color: {{ $ink }}; text-align: center; padding: 8px 0; font-size: 15px; font-weight: bold; letter-spacing: 2px; margin-top: 14px; border-top: 1px solid {{ $line }}; border-bottom: 1px solid {{ $line }}; }

        .section-label { background: {{ $soft }}; color: {{ $slate }}; font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; padding: 5px 10px; }
        .box { padding: 8px 10px 4px 10px; }
        .supplier-name { font-size: 12px; font-weight: bold; margin-bottom: 3px; }
        .muted { color: #59636a; }
        .kv td { padding: 2px 0; font-size: 9.5px; }
        .kv td.k { color: #59636a; width: 38%; }
        .kv td.v { font-weight: bold; }

        .items { margin-top: 18px; }
        .items th { background: {{ $slate }}; color: #fff; font-size: 8.5px; font-weight: bold; padding: 8px 8px; text-align: center; letter-spacing: 0.3px; border: 1px solid {{ $slate }}; }
        .items td { padding: 8px 8px; border-bottom: 1px solid {{ $line }}; font-size: 10px; }
        .items tr.alt td { background: #f7f8f9; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .ctr { text-align: center; }
        .items .spec { font-weight: bold; }
        .items .form { color: #59636a; font-size: 8.5px; margin-top: 1px; }
        .items tr { page-break-inside: avoid; }
        .items tfoot td { background: {{ $soft }}; color: {{ $ink }}; font-weight: bold; font-size: 11px; border-top: 1px solid {{ $slate }}; border-bottom: 0; padding: 9px 8px; }

        .notes { margin-top: 16px; }
        .notes .body { padding: 8px 10px; border-left: 3px solid {{ $line }}; background: #f7f8f9; white-space: pre-line; }

        .sign { margin-top: 28px; page-break-inside: avoid; }
        .sign .who { font-weight: bold; text-align: center; }
        .sign .space { height: 62px; }
        .sign .line { border-top: 1px solid #59636a; text-align: center; font-size: 8.5px; color: #59636a; padding-top: 3px; }

        .footer { position: fixed; bottom: -40px; left: 0; right: 0; border-top: 1px solid {{ $line }}; padding-top: 5px; font-size: 7.5px; color: #59636a; }
        .page:before { content: counter(page); }
</style>
