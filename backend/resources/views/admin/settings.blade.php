@extends('admin.layout')
@section('title', 'الإعدادات')
@section('content')
<div class="page-head"><div><h1>الإعدادات</h1><p class="lede">اللي بيظهر للعميل في المتجر.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>
@php $v = fn ($k, $d = '') => old($k, $s->{$k} ?? $d); @endphp
<form method="post" action="{{ url('/admin/settings') }}" data-ajax class="card stack">
  @csrf @method('PUT')
  <div class="row row--2">
    <div class="field"><label for="whatsapp">رقم الواتساب</label><input type="text" id="whatsapp" name="whatsapp" value="{{ $v('whatsapp') }}" dir="ltr" inputmode="numeric" autocomplete="off" required><p class="hint">أرقام بس بكود الدولة، من غير + ولا مسافات. مثال: 201000000000</p>@error('whatsapp')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
    <div class="field"><label for="instagram">حساب إنستجرام</label><input type="text" id="instagram" name="instagram" value="{{ $v('instagram') }}" dir="ltr" autocapitalize="off" autocomplete="off" placeholder="florea.eg"><p class="hint">من غير @. سيبه فاضي لو مفيش حساب.</p>@error('instagram')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  </div>
  <div class="field" style="max-width:240px"><label for="deposit_percent">نسبة العربون %</label><input type="number" id="deposit_percent" name="deposit_percent" value="{{ $v('deposit_percent', 50) }}" min="0" max="100" step="1" inputmode="numeric" required>@error('deposit_percent')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="governorates">المحافظات اللي بتوصّل لها</label><textarea id="governorates" name="governorates" rows="8" required>{{ old('governorates', implode("\n", $s->governorates ?? [])) }}</textarea><p class="hint">محافظة في كل سطر، من غير تكرار.</p>@error('governorates')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="promo_ar">الشريط الترويجي بالعربي</label><input type="text" id="promo_ar" name="promo_ar" value="{{ $v('promo_ar') }}" maxlength="200">@error('promo_ar')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <div class="field"><label for="promo_en">الشريط الترويجي بالإنجليزي</label><input type="text" id="promo_en" name="promo_en" value="{{ $v('promo_en') }}" dir="ltr" maxlength="200">@error('promo_en')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>
  <button type="submit" class="btn btn--primary btn--block">احفظ الإعدادات</button>
  <p class="hint muted">التغييرات بتظهر في المتجر خلال دقيقة.</p>
</form>
@endsection
