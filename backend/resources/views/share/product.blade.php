<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $product->name_ar }} | {{ $brand }}</title>
<meta name="description" content="{{ $product->desc_ar }}">
<meta name="theme-color" content="#482D43">
<link rel="canonical" href="{{ $target }}">
<meta property="og:type" content="product">
<meta property="og:site_name" content="{{ $brand }}">
<meta property="og:title" content="{{ $product->name_ar }} | {{ $brand }}">
<meta property="og:description" content="{{ $product->desc_ar }}">
<meta property="og:url" content="{{ $target }}">
<meta property="og:locale" content="ar_EG">
<meta property="og:locale:alternate" content="en_US">
@if ($image)
<meta property="og:image" content="{{ $image }}">
@if ($hasJpeg)
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@endif
<meta property="og:image:type" content="{{ $hasJpeg ? 'image/jpeg' : 'image/webp' }}">
<meta property="og:image:alt" content="{{ $product->name_ar }}">
@endif
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $product->name_ar }} | {{ $brand }}">
<meta name="twitter:description" content="{{ $product->desc_ar }}">
@if ($image)
<meta name="twitter:image" content="{{ $image }}">
@endif
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;text-align:center;background:#F7EFE7;color:#482D43;font-family:system-ui,sans-serif;padding:24px}h1{font-size:1.4rem;margin:0 0 16px}a{display:inline-block;padding:10px 24px;border-radius:999px;background:#482D43;color:#F7EFE7;text-decoration:none}</style>
</head>
<body>
<main><h1>{{ $product->name_ar }}</h1><a href="{{ $target }}">افتح المنتج</a></main>
<script>location.replace({{ \Illuminate\Support\Js::from($target) }} + location.hash)</script>
</body>
</html>
