@php
    $fmt = fn ($n) => number_format((float) $n, 2);
    $accent = $kind === 'supplier' ? '#0f766e' : '#1d4ed8';
@endphp
<!DOCTYPE html>
<html lang="si">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:'Noto Sans Sinhala','Iskoola Pota',Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 10px;">
<tr><td align="center">
<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 4px 18px rgba(15,23,42,.08);">
    <tr><td style="background:{{ $accent }};padding:22px 26px;color:#fff;">
        <div style="font-size:22px;font-weight:800;">{{ $shopName }}</div>
        <div style="font-size:15px;opacity:.9;margin-top:4px;">🧾 {{ $title }}</div>
    </td></tr>
    <tr><td style="padding:18px 26px 6px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
            <tr>
                <td style="padding:4px 0;color:#64748b;">{{ $partyLabel }}</td><td style="padding:4px 0;font-weight:700;">{{ $party }}</td>
                <td style="padding:4px 0;color:#64748b;" align="right">බිල් අංකය</td><td style="padding:4px 0;font-weight:700;" align="right">{{ $billNo }}</td>
            </tr>
            <tr><td style="padding:4px 0;color:#64748b;">දිනය / වේලාව</td><td colspan="3" style="padding:4px 0;">{{ $date }}</td></tr>
        </table>
    </td></tr>
    <tr><td style="padding:8px 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
            <tr style="background:#f1f5f9;color:#334155;">
                <th align="left" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">භාණ්ඩය</th>
                <th align="left" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">{{ $kind === 'supplier' ? 'ගනුදෙනුකරු' : 'සැපයුම්කරු' }}</th>
                <th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">මලු</th>
                <th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">බර (kg)</th>
                <th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">මිල</th>
                <th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">අගය (Rs.)</th>
            </tr>
            @foreach ($rows as $i => $r)
            <tr style="background:{{ $i % 2 ? '#fafbfc' : '#ffffff' }};">
                <td style="padding:8px;border-bottom:1px solid #e2e8f0;font-weight:600;">{{ $r['item'] }}</td>
                <td style="padding:8px;border-bottom:1px solid #e2e8f0;">{{ $r['supplier'] }}</td>
                <td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;">{{ $r['packs'] }}</td>
                <td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;">{{ $fmt($r['weight']) }}</td>
                <td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;">{{ $fmt($r['price']) }}</td>
                <td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;font-weight:700;">{{ $fmt($r['value']) }}</td>
            </tr>
            @endforeach
        </table>
    </td></tr>
    <tr><td style="padding:6px 26px 22px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
            @foreach ($totals as $t)
            <tr>
                <td align="right" style="padding:5px 8px;color:{{ !empty($t['strong']) ? '#0f172a' : '#475569' }};{{ !empty($t['strong']) ? 'font-weight:800;font-size:17px;border-top:2px solid #0f172a;' : '' }}">{{ $t['label'] }}</td>
                <td align="right" width="170" style="padding:5px 8px;{{ !empty($t['strong']) ? 'font-weight:800;font-size:17px;border-top:2px solid #0f172a;color:' . $accent . ';' : '' }}{{ $t['value'] < 0 ? 'color:#b91c1c;' : '' }}">Rs. {{ $fmt($t['value']) }}</td>
            </tr>
            @endforeach
        </table>
    </td></tr>
    <tr><td style="background:#f8fafc;padding:12px 26px;font-size:12px;color:#94a3b8;">මෙය {{ $shopName }} පද්ධතියෙන් ස්වයංක්‍රීයව යවන ලද බිල්පත් පිටපතකි.</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
