@extends('admin.layout')
@section('title', 'أجواء الموسم')
@php
  $groups = [
    'mode' => ['الأجواء', ['off' => ['مقفولة', 'الموقع زي ما هو'], 'auto' => ['تلقائي', 'الفصل أو المناسبة حسب التاريخ'], 'fixed' => ['حاجة معينة', 'تفضل شغالة لحد ما تغيّرها']]],
    'play' => ['بتنزل إزاي', ['once' => ['مرة واحدة', 'تنزل وتختفي بهدوء'], 'loop' => ['مستمرة', 'طول ما البانر قدام الزائر']]],
    'amount' => ['الكمية', ['calm' => ['هادية', ''], 'medium' => ['متوسطة', ''], 'full' => ['كتيرة', '']]],
  ];
  $types = ['season' => 'الفصول', 'occasion' => 'المناسبات'];
@endphp
@section('content')
<div class="page-head"><div><h1>أجواء الموسم</h1><p class="lede">تلج أو ورق شجر أو بتلات أو أنوار، في بانر الصفحة الرئيسية بس. مش بتظهر في الشنطة ولا الطلب، ومش بتغطي منتج ولا سعر.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>
<form method="post" action="{{ url('/admin/ambience') }}" data-ajax class="stack" id="ambience-form" data-store="{{ $storeUrl }}">
  @csrf @method('PUT')
  @foreach ($groups as $key => [$title, $options])
    @if ($key === 'play')
      @include('admin.partials.ambience-items')
    @endif
    <div class="card">
      <h2 id="g-{{ $key }}" style="margin-bottom:12px">{{ $title }}</h2>
      <div class="opts" role="radiogroup" aria-labelledby="g-{{ $key }}">
        @foreach ($options as $val => [$label, $hint])
          <label class="opt"><input type="radio" name="{{ $key }}" value="{{ $val }}" @checked($s[$key] === $val)><span>{{ $label }}@if ($hint)<small>{{ $hint }}</small>@endif</span></label>
        @endforeach
      </div>
      @if ($key === 'mode')
        <div class="field" id="fixed-box" style="margin:14px 0 0"><label for="fixed">تظهر إيه</label>
          <select id="fixed" name="fixed">@foreach ($items as $i)<option value="{{ $i['key'] }}" @selected($s['fixed'] === $i['key'])>{{ $i['name'] }}</option>@endforeach</select></div>
      @elseif ($key === 'play')
        <div class="field" id="seconds-box" style="margin:14px 0 0"><label for="seconds">المدة: <output id="seconds-out">{{ $s['seconds'] }}</output> ثانية</label><input type="range" id="seconds" name="seconds" min="8" max="60" step="1" value="{{ $s['seconds'] }}"></div>
      @else
        <div class="field" style="margin:14px 0 0"><label for="clarity">الوضوح: <output id="clarity-out">{{ $s['clarity'] }}</output>%</label><input type="range" id="clarity" name="clarity" min="30" max="100" step="5" value="{{ $s['clarity'] }}"></div>
      @endif
    </div>
  @endforeach
  <div class="card">
    <h2 style="margin-bottom:8px">بتظهر فين</h2>
    <input type="hidden" name="hero" value="0"><label class="check"><input type="checkbox" name="hero" value="1" @checked($s['hero'])> البانر الرئيسي</label>
    <input type="hidden" name="dividers" value="0"><label class="check"><input type="checkbox" name="dividers" value="1" @checked($s['dividers'])> الشريط اللي تحت في الصفحة (مش بيظهر على الموبايلات الضعيفة)</label>
    <h2 style="margin:16px 0 8px">لما ينزل على الأرض</h2>
    <input type="hidden" name="pile" value="0"><label class="check"><input type="checkbox" name="pile" value="1" @checked($s['pile'])> التلج والورق يتراكموا تحت البانر، والزائر يهشهم بالماوس أو بصباعه</label>
  </div>
  <div class="card stack">
    <a class="btn btn--block" id="preview" href="{{ $storeUrl }}/" target="_blank" rel="noopener">عاين على الموقع (بيفتح في تاب جديد)</a>
    <p class="hint muted">المعاينة مش بتتحفظ. الحفظ بيغيّر الموقع للكل. والزائر يقدر يوقّفها بزرار صغير في البانر، والموقع بيفتكر اختياره.</p>
    <button type="submit" class="btn btn--primary btn--block">احفظ أجواء الموسم</button>
  </div>
</form>
@endsection
@push('scripts')
<script>
(function () {
  var f = document.getElementById('ambience-form'), $ = function (id) { return document.getElementById(id); };
  function val(n) { var c = f.querySelector('input[type=radio][name="' + n + '"]:checked'); return c ? c.value : ''; }
  function on(n) { return f.querySelector('input[type=checkbox][name="' + n + '"]').checked ? 1 : 0; }
  /* the same names assets/ambience/season.js reads: preview() */
  function link(key) {
    var look = f.querySelector('[name="looks[' + key + ']"]').value;
    if (look === 'off') look = f.querySelector('[name="looks[' + key + ']"] option').value;
    return f.dataset.store + '/?ambience=' + key + '.' + look + '&amount=' + val('amount') + '&clarity=' + $('clarity').value + '&play=' + val('play') + '&seconds=' + $('seconds').value + '&banner=' + on('hero') + '&dividers=' + on('dividers') + '&pile=' + on('pile');
  }
  function upd() {
    $('fixed-box').hidden = val('mode') !== 'fixed';
    $('seconds-box').hidden = val('play') !== 'once';
    $('seconds-out').textContent = $('seconds').value;
    $('clarity-out').textContent = $('clarity').value;
    $('preview').href = link($('fixed').value);
    $('preview').hidden = val('mode') !== 'fixed';
    f.querySelectorAll('[data-try]').forEach(function (a) { a.href = link(a.dataset.try); });
  }
  f.addEventListener('input', upd); f.addEventListener('change', upd); upd();
})();
</script>
@endpush
