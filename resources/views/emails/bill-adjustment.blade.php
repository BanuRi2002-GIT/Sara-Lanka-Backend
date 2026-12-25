@php $accent = $deleted ? '#b91c1c' : '#c2410c'; @endphp
<!DOCTYPE html>
<html lang="si">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:'Noto Sans Sinhala','Iskoola Pota',Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 10px;">
<tr><td align="center">
<table role="presentation" width="620" cellpadding="0" cellspacing="0" style="max-width:620px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 4px 18px rgba(15,23,42,.08);">
    <tr><td style="background:{{ $accent }};padding:22px 26px;color:#fff;">
        <div style="font-size:14px;opacity:.9;">{{ $shopName }} · ආරක්ෂක දැනුම්දීම</div>
        <div style="font-size:21px;font-weight:800;margin-top:4px;">{{ $deleted ? '❌ මුද්‍රිත බිල්පතක පේළියක් මකා දමන ලදී' : '✏️ මුද්‍රිත බිල්පතක් වෙනස් කරන ලදී' }}</div>
    </td></tr>
    <tr><td style="padding:18px 26px 4px;font-size:15px;line-height:1.7;">
        ආයුබෝවන්,<br>
        බිල් අංකය <b>{{ $billNo }}</b> ලෙස දැනටමත් මුද්‍රණය කළ බිල්පතක
        {{ $deleted ? 'පේළියක් පද්ධතියෙන් මකා දමා ඇත.' : 'විස්තර වෙනස් කර ඇත.' }}
        කරුණාකර මෙම වෙනස නිවැරදි දැයි පරීක්ෂා කරන්න.
        <div style="color:#64748b;font-size:13px;margin-top:4px;">වේලාව: {{ $when }}</div>
    </td></tr>
    <tr><td style="padding:12px 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">විස්තරය</th>
                <th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">{{ $deleted ? 'මකා දැමූ පේළිය' : 'පෙර තිබූ' }}</th>
                @unless ($deleted)<th align="right" style="padding:9px 8px;border-bottom:2px solid #cbd5e1;">නව අගය</th>@endunless
            </tr>
            @foreach ($fields as [$label, $old, $new])
            @php $changed = !$deleted && (string) $old !== (string) $new; @endphp
            <tr style="background:{{ $changed ? '#fff7ed' : '#ffffff' }};">
                <td style="padding:8px;border-bottom:1px solid #e2e8f0;color:#475569;">{{ $label }}</td>
                <td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;{{ $deleted ? 'text-decoration:line-through;color:#b91c1c;' : '' }}">{{ $old }}</td>
                @unless ($deleted)<td align="right" style="padding:8px;border-bottom:1px solid #e2e8f0;font-weight:{{ $changed ? '800' : '400' }};color:{{ $changed ? '#c2410c' : '#0f172a' }};">{{ $new }}</td>@endunless
            </tr>
            @endforeach
        </table>
    </td></tr>
    <tr><td style="padding:6px 26px 22px;">
        <div style="background:{{ $difference < 0 ? '#fef2f2' : '#f0fdf4' }};border-radius:10px;padding:12px 16px;font-size:15px;">
            බිල්පතේ වටිනාකමේ වෙනස:
            <b style="color:{{ $difference < 0 ? '#b91c1c' : '#15803d' }};">{{ $difference < 0 ? '−' : '+' }} Rs. {{ number_format(abs($difference), 2) }}</b>
        </div>
    </td></tr>
    <tr><td style="background:#f8fafc;padding:12px 26px;font-size:12px;color:#94a3b8;">මුද්‍රිත බිල්පතක් වෙනස් කළ හෝ මකා දැමූ සෑම විටම {{ $shopName }} පද්ධතිය මෙම දැනුම්දීම යවයි (විකුණුම් වෙනස් කිරීම් වාර්තාව).</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
