@extends('admin.layout')
@section('title', 'شكل الموقع')
@php
  $labels = [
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
<div class="page-head"><div><h1>شكل الموقع</h1><p class="lede">اختار المزاج والموسم. الزائر يقدر يبدّل فاتح/داكن بنفسه.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>
<form method="post" action="{{ url('/admin/theme') }}" data-ajax class="stack" id="theme-form">
  @csrf @method('PUT')
  @foreach ($labels as $key => $group)
    <fieldset class="card" style="border:0;margin:0;min-width:0">
      <legend style="padding:0;margin-bottom:10px"><h2>{{ $group['title'] }}</h2></legend>
      <div class="opts" role="radiogroup">
        @foreach ($options[$key] as $val)
          <label class="opt"><input type="radio" name="{{ $key }}" value="{{ $val }}" @checked(old($key, $theme[$key]) === $val)><span>{{ $group['items'][$val][0] ?? $val }}<small>{{ $group['items'][$val][1] ?? '' }}</small></span></label>
        @endforeach
      </div>
      @error($key)<p class="field-error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
    </fieldset>
  @endforeach
  <div class="card stack">
    <a class="btn btn--block" id="preview" href="{{ $storeUrl }}/?mood={{ $theme['mood'] }}&amp;season={{ $theme['season'] }}&amp;scheme={{ $theme['scheme'] }}" target="_blank" rel="noopener" data-store="{{ $storeUrl }}">عاين على الموقع (بيفتح في تاب جديد)</a>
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
    var q = ['mood', 'season', 'scheme'].map(function (k) { var c = f.querySelector('input[name="' + k + '"]:checked'); return k + '=' + encodeURIComponent(c ? c.value : ''); });
    a.href = a.dataset.store + '/?' + q.join('&');
  }
  f.addEventListener('change', upd);
})();
</script>
@endpush
