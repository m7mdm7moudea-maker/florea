{{--
  Every email of the shop: dark band with the logo, one card, one button, a quiet footer (config/brand.php).
  Tables and inline styles on purpose: Gmail and Outlook drop <style> rules, flex and web fonts.
  Needs: $subject. Optional: $preheader (the grey line in the inbox), $heading, $button ['url', 'label'], $footnote, $rtl (default true),
  $brandName / $slogan (the English shop name in English mail). The body goes in the slot «content».
  The logo travels inside the message (cid), so it shows even when the reader blocks remote pictures.
--}}
@php
    $brand = \App\Reports\Kit\Brand::current();
    $c = $brand->colors;
    $rtl ??= true;
    $start = $rtl ? 'right' : 'left';
    $font = "'Noto Naskh Arabic','Segoe UI',Tahoma,Arial,sans-serif";
    $file = resource_path('report/img/logo-mail.png'); // twice the shown size, for sharp phone screens
    [$lw, $lh] = getimagesize($file);
    $logoH = $lh > $lw ? 104 : 76;
    $logo = isset($message) ? $message->embed($file) : 'data:image/png;base64,'.base64_encode(file_get_contents($file));
    $name = $brandName ?? $brand->name;
@endphp
<!DOCTYPE html>
<html lang="{{ $rtl ? 'ar' : 'en' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">
<title>{{ $subject }}</title>
</head>
<body dir="{{ $rtl ? 'rtl' : 'ltr' }}" style="margin:0;padding:0;background-color:{{ $c['paper'] }};font-family:{{ $font }};color:{{ $c['ink'] }};">
@if ($preheader ?? null)<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:{{ $c['paper'] }};">{{ $preheader }}{!! str_repeat('&#847;&zwnj;&nbsp;', 40) !!}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $c['paper'] }}" style="background-color:{{ $c['paper'] }};"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid {{ $c['line'] }};">
<tr><td align="center" bgcolor="{{ $c['dark'] }}" style="background-color:{{ $c['dark'] }};padding:24px;border-bottom:4px solid {{ $c['accent'] }};">
<img src="{{ $logo }}" alt="{{ $name }}" height="{{ $logoH }}" width="{{ (int) round($logoH * $lw / $lh) }}" style="display:block;border:0;height:{{ $logoH }}px;color:{{ $c['on_dark'] }};font-size:24px;font-weight:bold;">
</td></tr>
<tr><td dir="{{ $rtl ? 'rtl' : 'ltr' }}" align="{{ $start }}" style="padding:30px 28px 8px;text-align:{{ $start }};font-family:{{ $font }};font-size:16px;line-height:1.85;color:{{ $c['ink'] }};">
@if ($heading ?? null)<h1 style="margin:0 0 14px;font-size:24px;line-height:1.45;font-weight:bold;color:{{ $c['dark'] }};">{{ $heading }}</h1>@endif
@yield('content')
</td></tr>
@if ($button ?? null)
<tr><td align="center" style="padding:14px 28px 26px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="{{ $c['dark'] }}" style="background-color:{{ $c['dark'] }};border-radius:8px;">
<a href="{{ $button['url'] }}" target="_blank" style="display:inline-block;padding:13px 34px;font-family:{{ $font }};font-size:16px;font-weight:bold;color:{{ $c['on_dark'] }};text-decoration:none;">{{ $button['label'] }}</a>
</td></tr></table>
</td></tr>
@endif
<tr><td dir="{{ $rtl ? 'rtl' : 'ltr' }}" align="center" bgcolor="{{ $c['paper'] }}" style="background-color:{{ $c['paper'] }};border-top:1px {{ $brand->rule }} {{ $c['accent'] }};padding:18px 28px;text-align:center;font-family:{{ $font }};font-size:13px;line-height:1.8;color:{{ $c['muted'] }};">
@if ($footnote ?? null)<div style="margin-bottom:8px;">{{ $footnote }}</div>@endif
<strong style="color:{{ $c['dark'] }};">{{ $name }}</strong> · {{ $slogan ?? $brand->slogan }}<br>
<a href="https://{{ $brand->site }}" style="color:{{ $c['muted'] }};text-decoration:underline;" dir="ltr">{{ $brand->site }}</a>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
