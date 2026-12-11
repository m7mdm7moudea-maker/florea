<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>دخول اللوحة — فلوريا</title>
</head>
<body style="font-family:'Noto Naskh Arabic',serif;background:#FFF9F3;color:#2D202C;margin:0;display:grid;place-items:center;min-height:100vh">
<main style="width:min(92vw,380px)">
<h1>دخول لوحة فلوريا</h1>
<form method="post" action="/admin/login">
@csrf
<input type="hidden" name="next" value="{{ $next }}">
<p><label>الإيميل<br><input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" style="width:100%"></label></p>
@error('email')<p role="alert" style="color:#9B3446">{{ $message }}</p>@enderror
<p><label>الباسوورد<br><input type="password" name="password" required autocomplete="current-password" style="width:100%"></label></p>
@error('password')<p role="alert" style="color:#9B3446">{{ $message }}</p>@enderror
<p><label><input type="checkbox" name="remember" value="1"> فاكرني على الجهاز ده</label></p>
<p><button type="submit">دخول</button></p>
</form>
</main>
</body>
</html>
