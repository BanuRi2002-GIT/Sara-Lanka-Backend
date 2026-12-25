<!DOCTYPE html>
<html lang="si"><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#eef2f7;font-family:'Noto Sans Sinhala','Iskoola Pota',Arial,sans-serif;">
<div style="max-width:560px;margin:auto;background:#fff;border-radius:14px;overflow:hidden;">
    <div style="background:#15803d;color:#fff;padding:20px 24px;font-size:20px;font-weight:800;">{{ $shopName }} · ✅ ඊමේල් සැකසුම් සාර්ථකයි</div>
    <div style="padding:18px 24px;font-size:15px;line-height:1.7;">
        මෙම ලිපිනයන්ට දින අවසන් වාර්තාව, බිල්පත් පිටපත් සහ මුද්‍රිත බිල්පත් වෙනස් කිරීම් දැනුම්දීම් ලැබේ:
        <ul>@foreach ($recipients as $r)<li>{{ $r }}</li>@endforeach</ul>
    </div>
</div>
</body></html>
