@extends('admin.layout')
@section('title', 'شكل الموقع')
@php
  $labels = [
    'hero' => ['title' => 'واجهة الصفحة الرئيسية', 'items' => [
      'calm' => ['الهادية', 'صور كبيرة بتتبدّل بهدوء'],
      'bloom' => ['المتحركة', 'البوكيه بيتجمّع قدام الزائر وبيغيّر لونه'],
    ]],
    'mood' => ['title' => 'المزاج', 'items' => [
      'romantic' => ['رومانسي', 'الشكل الحالي: برقوقي ووردي'],
      'night' => ['ليلي', 'باذنجاني وشامبانيا وروز جولد'],
      'spring' => ['ربيعي', 'ليلكي ونعناعي وأقحوان'],
    ]],
    'season' => ['title' => 'الموسم', 'items' => [
      'none' => ['من غير موسم', 'بدون زينة'],
      'ramadan' => ['رمضان والعيد', 'هلال وفوانيس'],
      'valentine' => ['الفالنتاين', 'قلوب'],
      'mothers-day' => ['عيد الأم', 'ورد'],
      'graduation' => ['التخرج', 'كاب وكونفيتي'],
      'winter' => ['الشتا', 'لمعة وندف تلج'],
    ]],
    'scheme' => ['title' => 'فاتح أو داكن', 'items' => [
      'auto' => ['تلقائي', 'على حسب جهاز الزائر'],
      'light' => ['فاتح', 'دايمًا فاتح'],
      'dark' => ['داكن', 'دايمًا داكن'],
    ]],
  ];
@endphp
@section('content')
<div class="page-head"><div><h1>شكل الموقع</h1><p class="lede">اختار الواجهة والمزاج والموسم. الزائر يقدر يبدّل فاتح/داكن بنفسه.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>
<form method="post" action="{{ url('/admin/theme') }}" data-ajax class="stack" id="theme-form">
  @csrf @method('PUT')
  @foreach ($labels as $key => $group)
    <div class="card">
      <h2 id="g-{{ $key }}" style="margin-bottom:12px">{{ $group['title'] }}</h2>
      <div class="opts" role="radiogroup" aria-labelledby="g-{{ $key }}">
        @foreach ($options[$key] as $val)
          <label class="opt"><input type="radio" name="{{ $key }}" value="{{ $val }}" @checked(old($key, $theme[$key]) === $val)><span>{{ $group['items'][$val][0] ?? $val }}<small>{{ $group['items'][$val][1] ?? '' }}</small></span></label>
        @endforeach
      </div>
      @error($key)<p class="field-error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
    </div>
  @endforeach
  <div class="card stack">
    <a class="btn btn--block" id="preview" href="{{ $storeUrl }}/?mood={{ $theme['mood'] }}&amp;season={{ $theme['season'] }}&amp;scheme={{ $theme['scheme'] }}&amp;hero={{ $theme['hero'] }}" target="_blank" rel="noopener" data-store="{{ $storeUrl }}">عاين على الموقع (بيفتح في تاب جديد)</a>
    <p class="hint muted">المعاينة مش بتتحفظ. الحفظ بيغيّر الموقع للكل.</p>
    <button type="submit" class="btn btn--primary btn--block">احفظ شكل الموقع</button>
  </div>
</form>
@endsection
@push('scripts')
<script>
(function () {
  var f = document.getElementById('theme-form'), a = document.getElementById('preview');
  function upd() {
    var q = ['mood', 'season', 'scheme', 'hero'].map(function (k) { var c = f.querySelector('input[name="' + k + '"]:checked'); return k + '=' + encodeURIComponent(c ? c.value : ''); });
    a.href = a.dataset.store + '/?' + q.join('&');
  }
  f.addEventListener('change', upd);
})();
</script>
@endpush
