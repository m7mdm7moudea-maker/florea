{{-- The pages outside the dashboard: sign in, and the first admin. The tulip opens as the fields are filled in. --}}
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#33122d">
<title>@yield('title') — فلوريا</title>
<link rel="icon" href="{{ url('favicon.ico') }}">
<link rel="stylesheet" href="{{ url('admin/admin.css') }}?v={{ filemtime(public_path('admin/admin.css')) }}">
<script src="{{ url('admin/auth.js') }}?v={{ filemtime(public_path('admin/auth.js')) }}" defer></script>
</head>
<body>
<div class="auth">
  <div class="auth-flower" aria-hidden="true"><div class="bloom">
@for ($i = 1; $i <= 5; $i++)
    <img @class(['on' => $i === 1]) src="{{ url("admin/bloom/{$i}.webp") }}" alt="" width="900" height="900" @if ($i > 1) fetchpriority="low" @endif>
@endfor
  </div></div>
  <main class="auth-main"><div class="auth-box">
    <img class="logo" src="{{ url('admin/logo-ar.svg') }}" alt="فلوريا" width="113" height="72">
@yield('form')
  </div></main>
</div>
</body>
</html>
