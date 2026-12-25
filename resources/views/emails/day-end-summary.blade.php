@php
    $fmt = fn ($n) => number_format((float) $n, 2);
    $kg = fn ($n) => number_format((float) $n, 1);
    $th = 'padding:9px 8px;border-bottom:2px solid #cbd5e1;font-size:13px;color:#334155;';
    $td = 'padding:8px;border-bottom:1px solid #e2e8f0;font-size:13px;';
    $maxItem = collect($items)->max('value') ?: 1;
    $card = fn ($label, $value, $sub, $color) => "<td width=\"33%\" valign=\"top\" style=\"padding:6px;\"><div style=\"background:#fff;border-radius:12px;padding:14px 14px;border-top:4px solid {$color};box-shadow:0 1px 4px rgba(15,23,42,.06);\"><div style=\"font-size:12px;color:#64748b;\">{$label}</div><div style=\"font-size:20px;font-weight:800;color:#0f172a;margin-top:4px;\">{$value}</div><div style=\"font-size:12px;color:#94a3b8;margin-top:2px;\">{$sub}</div></div></td>";
    $section = fn ($icon, $title) => "<tr><td style=\"padding:22px 26px 8px;\"><div style=\"font-size:17px;font-weight:800;color:#0f172a;border-left:5px solid #16a34a;padding-left:10px;\">{$icon} {$title}</div></td></tr>";
@endphp
<!DOCTYPE html>
<html lang="si">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:'Noto Sans Sinhala','Iskoola Pota',Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 8px;">
<tr><td align="center">
<table role="presentation" width="720" cellpadding="0" cellspacing="0" style="max-width:720px;width:100%;background:#f8fafc;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(15,23,42,.10);">

    {{-- Header --}}
    <tr><td style="background:linear-gradient(135deg,#14532d,#16a34a);background-color:#15803d;padding:26px 26px 22px;color:#fff;">
        <div style="font-size:13px;opacity:.85;letter-spacing:.5px;">දෛනික ව්‍යාපාර වාර්තාව · DAY-END BUSINESS REPORT</div>
        <div style="font-size:26px;font-weight:800;margin-top:6px;">{{ $shopName }}</div>
        <div style="font-size:15px;margin-top:6px;">📅 {{ $day }} &nbsp;·&nbsp; දින අවසන් කිරීම: {{ $generatedAt }}</div>
    </td></tr>

    {{-- Headline cards --}}
    <tr><td style="padding:16px 20px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                {!! $card('මුළු විකුණුම් වටිනාකම', 'Rs. ' . $fmt($kpis['value']), $kpis['bills'] . ' බිල්පත් · ' . $kpis['customers'] . ' ගනුදෙනුකරුවන්', '#16a34a') !!}
                {!! $card('කොමිස් ආදායම', 'Rs. ' . $fmt($kpis['commission']), $kpis['value'] > 0 ? number_format($kpis['commission'] / $kpis['value'] * 100, 2) . '% ක ලාභ අනුපාතය' : '-', '#0ea5e9') !!}
                {!! $card('ගොවීන්ට ගෙවිය යුතු', 'Rs. ' . $fmt($kpis['supplierPayable']), $kpis['suppliers'] . ' සැපයුම්කරුවන්', '#f59e0b') !!}
            </tr>
            <tr>
                {!! $card('විකුණූ බර', $kg($kpis['weight']) . ' kg', $kpis['packs'] . ' මලු · ' . $kpis['lines'] . ' පේළි', '#8b5cf6') !!}
                {!! $card('අද ශුද්ධ මුදල් තත්ත්වය', 'Rs. ' . $fmt($net), 'කොමිස් + ලැබීම් − ගෙවීම්', $net >= 0 ? '#16a34a' : '#dc2626') !!}
                {!! $card('ගනුදෙනුකරු ණය ශේෂය', 'Rs. ' . $fmt($loanOutstanding), $debtorCount . ' ණය කරුවන්' . ($overdueCount ? ' · ' . $overdueCount . ' කල් ඉකුත්' : ''), '#dc2626') !!}
            </tr>
        </table>
    </td></tr>

    {{-- Insights --}}
    {!! $section('💡', 'තීරණ ගැනීමට ප්‍රධාන කරුණු') !!}
    <tr><td style="padding:0 26px;">
        <div style="background:#fff;border-radius:12px;padding:12px 18px;border:1px solid #e2e8f0;">
            @foreach ($insights as $point)
                <div style="padding:7px 0;font-size:14px;line-height:1.6;{{ !$loop->last ? 'border-bottom:1px dashed #e2e8f0;' : '' }}">• {!! $point !!}</div>
            @endforeach
        </div>
    </td></tr>

    {{-- Money in / out --}}
    {!! $section('💰', 'මුදල් ලැබීම් සහ ගෙවීම් (ආදායම/වියදම)') !!}
    <tr><td style="padding:0 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;border:1px solid #e2e8f0;border-collapse:separate;overflow:hidden;">
            <tr>
                <td width="50%" valign="top" style="padding:12px 16px;border-right:1px solid #e2e8f0;">
                    <div style="font-weight:800;color:#15803d;margin-bottom:6px;">⬇ ලැබීම්</div>
                    <table width="100%" style="font-size:13px;">
                        <tr><td style="padding:3px 0;">පෙර ණය ලැබීම (ගනුදෙනුකරුවන්)</td><td align="right">Rs. {{ $fmt($money['loans_collected']) }}</td></tr>
                        <tr><td style="padding:3px 0;">ගොවි ණය ලැබීම</td><td align="right">Rs. {{ $fmt($money['farmer_collected']) }}</td></tr>
                        <tr><td style="padding:3px 0;">වෙනත් ආදායම</td><td align="right">Rs. {{ $fmt($money['income']) }}</td></tr>
                        <tr><td style="padding:6px 0 0;font-weight:800;border-top:1px solid #e2e8f0;">එකතුව</td><td align="right" style="padding:6px 0 0;font-weight:800;border-top:1px solid #e2e8f0;color:#15803d;">Rs. {{ $fmt($moneyIn) }}</td></tr>
                    </table>
                </td>
                <td width="50%" valign="top" style="padding:12px 16px;">
                    <div style="font-weight:800;color:#b91c1c;margin-bottom:6px;">⬆ ගෙවීම්</div>
                    <table width="100%" style="font-size:13px;">
                        <tr><td style="padding:3px 0;">අලුත් ණය ලබා දීම</td><td align="right">Rs. {{ $fmt($money['loans_given']) }}</td></tr>
                        <tr><td style="padding:3px 0;">ගොවි ණය ලබා දීම</td><td align="right">Rs. {{ $fmt($money['farmer_loans']) }}</td></tr>
                        <tr><td style="padding:3px 0;">වියදම්</td><td align="right">Rs. {{ $fmt($money['expense']) }}</td></tr>
                        <tr><td style="padding:3px 0;">වැටුප්</td><td align="right">Rs. {{ $fmt($money['salary']) }}</td></tr>
                        <tr><td style="padding:3px 0;">වෙනත් ගෙවීම්</td><td align="right">Rs. {{ $fmt($money['other_payment']) }}</td></tr>
                        <tr><td style="padding:6px 0 0;font-weight:800;border-top:1px solid #e2e8f0;">එකතුව</td><td align="right" style="padding:6px 0 0;font-weight:800;border-top:1px solid #e2e8f0;color:#b91c1c;">Rs. {{ $fmt($moneyOut) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </td></tr>

    {{-- Items --}}
    {!! $section('🥬', 'භාණ්ඩ අනුව විකුණුම්') !!}
    <tr><td style="padding:0 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-collapse:collapse;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="{{ $th }}">භාණ්ඩය</th><th align="right" style="{{ $th }}">මලු</th><th align="right" style="{{ $th }}">බර (kg)</th>
                <th align="right" style="{{ $th }}">මිල පරාසය</th><th align="right" style="{{ $th }}">සාමාන්‍ය</th><th align="right" style="{{ $th }}">වටිනාකම (Rs.)</th>
            </tr>
            @forelse ($items as $it)
            <tr>
                <td style="{{ $td }}font-weight:700;">{{ $it['name'] }}
                    <div style="height:5px;background:#dcfce7;border-radius:3px;margin-top:4px;"><div style="height:5px;width:{{ max(2, round($it['value'] / $maxItem * 100)) }}%;background:#16a34a;border-radius:3px;"></div></div>
                </td>
                <td align="right" style="{{ $td }}">{{ $it['packs'] }}</td>
                <td align="right" style="{{ $td }}">{{ $kg($it['weight']) }}</td>
                <td align="right" style="{{ $td }}color:#64748b;">{{ $fmt($it['min']) }} – {{ $fmt($it['max']) }}</td>
                <td align="right" style="{{ $td }}">{{ $fmt($it['avg']) }}</td>
                <td align="right" style="{{ $td }}font-weight:700;">{{ $fmt($it['value']) }}</td>
            </tr>
            @empty
            <tr><td colspan="6" align="center" style="{{ $td }}color:#94a3b8;">අද විකුණුම් නොමැත</td></tr>
            @endforelse
        </table>
    </td></tr>

    {{-- Suppliers --}}
    {!! $section('🚚', 'සැපයුම්කරුවන් (ගොවීන්) අනුව') !!}
    <tr><td style="padding:0 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-collapse:collapse;border:1px solid #e2e8f0;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="{{ $th }}">සැපයුම්කරු</th><th align="right" style="{{ $th }}">මලු</th><th align="right" style="{{ $th }}">බර (kg)</th>
                <th align="right" style="{{ $th }}">විකුණුම්</th><th align="right" style="{{ $th }}">කොමිස්</th><th align="right" style="{{ $th }}">ගෙවිය යුතු</th><th align="center" style="{{ $th }}">බිල</th>
            </tr>
            @forelse ($suppliers as $s)
            <tr>
                <td style="{{ $td }}font-weight:700;">{{ $s['code'] }}</td>
                <td align="right" style="{{ $td }}">{{ $s['packs'] }}</td>
                <td align="right" style="{{ $td }}">{{ $kg($s['weight']) }}</td>
                <td align="right" style="{{ $td }}">{{ $fmt($s['value']) }}</td>
                <td align="right" style="{{ $td }}color:#0369a1;">{{ $fmt($s['commission']) }}</td>
                <td align="right" style="{{ $td }}font-weight:700;">{{ $fmt($s['payable']) }}</td>
                <td align="center" style="{{ $td }}">{!! $s['printed'] ? '<span style="color:#15803d;">✔</span>' : '<span style="color:#b45309;">මුද්‍රණය නැත</span>' !!}</td>
            </tr>
            @empty
            <tr><td colspan="7" align="center" style="{{ $td }}color:#94a3b8;">-</td></tr>
            @endforelse
        </table>
    </td></tr>

    {{-- Top customers --}}
    {!! $section('🏪', 'වැඩිම මිලදී ගත් ගනුදෙනුකරුවන් (ඉහළම 10)') !!}
    <tr><td style="padding:0 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-collapse:collapse;border:1px solid #e2e8f0;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="{{ $th }}">ගනුදෙනුකරු</th><th align="right" style="{{ $th }}">බිල්පත්</th><th align="right" style="{{ $th }}">බර (kg)</th><th align="right" style="{{ $th }}">වටිනාකම (Rs.)</th>
            </tr>
            @forelse ($topCustomers as $c)
            <tr>
                <td style="{{ $td }}font-weight:700;">{{ $c['code'] }}</td>
                <td align="right" style="{{ $td }}">{{ $c['bills'] }}</td>
                <td align="right" style="{{ $td }}">{{ $kg($c['weight']) }}</td>
                <td align="right" style="{{ $td }}font-weight:700;">{{ $fmt($c['value']) }}</td>
            </tr>
            @empty
            <tr><td colspan="4" align="center" style="{{ $td }}color:#94a3b8;">-</td></tr>
            @endforelse
        </table>
    </td></tr>

    {{-- Loans --}}
    {!! $section('📒', 'ගනුදෙනුකරු ණය ශේෂ (ඉහළම 15)') !!}
    <tr><td style="padding:0 26px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-collapse:collapse;border:1px solid #e2e8f0;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="{{ $th }}">ණය කරු</th><th align="right" style="{{ $th }}">ණය ශේෂය (Rs.)</th><th align="right" style="{{ $th }}">ගෙවිය යුතු දිනය</th>
            </tr>
            @forelse ($debtors as $d)
            @php $late = $d['due'] && $d['due'] < $day; @endphp
            <tr style="background:{{ $late ? '#fef2f2' : '#fff' }};">
                <td style="{{ $td }}font-weight:700;">{{ $d['code'] }}</td>
                <td align="right" style="{{ $td }}font-weight:700;color:#b91c1c;">{{ $fmt($d['balance']) }}</td>
                <td align="right" style="{{ $td }}{{ $late ? 'color:#b91c1c;font-weight:700;' : '' }}">{{ $d['due'] ?: '-' }}{{ $late ? ' ⚠ කල් ඉකුත්' : '' }}</td>
            </tr>
            @empty
            <tr><td colspan="3" align="center" style="{{ $td }}color:#94a3b8;">ණය ශේෂ නොමැත 🎉</td></tr>
            @endforelse
            <tr style="background:#f8fafc;"><td style="{{ $td }}font-weight:800;">මුළු ණය ශේෂය ({{ $debtorCount }})</td><td align="right" style="{{ $td }}font-weight:800;color:#b91c1c;">{{ $fmt($loanOutstanding) }}</td><td style="{{ $td }}"></td></tr>
        </table>
    </td></tr>

    {{-- Printed bill changes --}}
    {!! $section('🛡️', 'මුද්‍රිත බිල්පත් වෙනස් කිරීම් / මකා දැමීම්') !!}
    <tr><td style="padding:0 26px;">
        @if (count($adjustments))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fff;border-collapse:collapse;border:1px solid #e2e8f0;">
            <tr style="background:#f1f5f9;">
                <th align="left" style="{{ $th }}">වර්ගය</th><th align="left" style="{{ $th }}">බිල</th><th align="left" style="{{ $th }}">ගනුදෙනුකරු</th><th align="left" style="{{ $th }}">භාණ්ඩය</th>
                <th align="right" style="{{ $th }}">බර</th><th align="right" style="{{ $th }}">මිල</th><th align="right" style="{{ $th }}">අගය</th><th align="right" style="{{ $th }}">වේලාව</th>
            </tr>
            @foreach ($adjustments as $a)
            @php $label = ['original' => ['පෙර තිබූ', '#475569'], 'updated' => ['වෙනස් කළ', '#c2410c'], 'deleted' => ['මකා දැමූ', '#b91c1c']][$a['type']] ?? [$a['type'], '#475569']; @endphp
            <tr>
                <td style="{{ $td }}font-weight:700;color:{{ $label[1] }};">{{ $label[0] }}</td>
                <td style="{{ $td }}">{{ $a['bill'] }}</td><td style="{{ $td }}">{{ $a['customer'] }}</td><td style="{{ $td }}">{{ $a['item'] }}</td>
                <td align="right" style="{{ $td }}">{{ $kg($a['weight']) }}</td><td align="right" style="{{ $td }}">{{ $fmt($a['price']) }}</td>
                <td align="right" style="{{ $td }}">{{ $fmt($a['value']) }}</td><td align="right" style="{{ $td }}">{{ $a['time'] }}</td>
            </tr>
            @endforeach
        </table>
        @else
        <div style="background:#f0fdf4;border-radius:10px;padding:12px 16px;font-size:14px;color:#166534;">✔ අද මුද්‍රිත බිල්පත් කිසිවක් වෙනස් කර හෝ මකා දමා නැත.</div>
        @endif
    </td></tr>

    <tr><td style="padding:24px 26px 20px;font-size:12px;color:#94a3b8;text-align:center;">
        මෙම වාර්තාව "දින අවසන් කිරීම" (Day Process) සිදු කළ විට {{ $shopName }} පද්ධතියෙන් ස්වයංක්‍රීයව යවන ලදී.
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
