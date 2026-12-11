<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>تجهيز أول أدمن — فلوريا</title>
</head>
<body style="font-family:'Noto Naskh Arabic',serif;background:#FFF9F3;color:#2D202C;margin:0;display:grid;place-items:center;min-height:100vh">
<main style="width:min(92vw,380px)">
<h1>أول أدمن في فلوريا</h1>
<p>الصفحة دي بتتقفل لوحدها أول ما الحساب يتعمل.</p>
<form method="post" action="/admin/setup">
@csrf
<input type="hidden" name="token" value="{{ $token }}">
<p><label>الاسم<br><input type="text" name="name" value="{{ old('name') }}" required style="width:100%"></label></p>
@error('name')<p role="alert" style="color:#9B3446">{{ $message }}</p>@enderror
<p><label>الإيميل<br><input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" style="width:100%"></label></p>
@error('email')<p role="alert" style="color:#9B3446">{{ $message }}</p>@enderror
<p><label>الباسوورد (١٠ حروف على الأقل)<br><input type="password" name="password" required minlength="10" autocomplete="new-password" style="width:100%"></label></p>
@error('password')<p role="alert" style="color:#9B3446">{{ $message }}</p>@enderror
<p><label>تأكيد الباسوورد<br><input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password" style="width:100%"></label></p>
<p><button type="submit">إنشاء الحساب</button></p>
</form>
</main>
</body>
</html>
