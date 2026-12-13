@extends('admin.layout')
@section('title', 'نافذة العروض')
@section('content')
@php
    $v = fn ($k, $d = '') => old($k, $d);
    $err = fn ($k) => $errors->has($k) ? '<p class="field-error" role="alert">'.e($errors->first($k)).'</p>' : '';
    $style = old('style', $p['style']);
    $offers = $products->filter(fn ($x) => $x->visible && $x->old_price);
@endphp
<div class="page-head"><div><h1>نافذة العروض</h1><p class="lede">النافذة اللي بتظهر للزائر بعد ثواني من دخوله المتجر. الشرح كله في <bdi class="code">docs/POPUP.md</bdi>.</p></div><div class="actions"><a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<form method="post" action="{{ url('/admin/popup') }}" data-ajax class="stack">
  @csrf @method('PUT')
  <div class="card stack">
    <label class="check"><input type="checkbox" name="on" value="1" @checked(old('on', $p['on']))><span><strong>النافذة شغّالة</strong> — شيل العلامة دي علشان تقفلها خالص من المتجر.</span></label>
    <div>
      <h2 id="g-style" style="margin-bottom:12px">شكل النافذة</h2>
      <div class="opts" role="radiogroup" aria-labelledby="g-style">
        <label class="opt"><input type="radio" name="style" value="photo" @checked($style === 'photo')><span>صورة منتج<small>صورة المنتج وسعره قبل وبعد الخصم، من صفحة المنتج نفسه</small></span></label>
        <label class="opt"><input type="radio" name="style" value="list" @checked($style === 'list')><span>قائمة عروض<small>عنوان، ومن سطر لـ ٦ سطور بتكتبهم إنت</small></span></label>
      </div>
      {!! $err('style') !!}
    </div>
  </div>

  <div class="card stack">
    <h2>لو اخترت «صورة منتج»</h2>
    <div class="field"><label for="product">المنتج</label>
      <select id="product" name="product">
        @foreach ($products as $x)
          <option value="{{ $x->id }}" @selected(old('product', $p['product']) === $x->id)>{{ $x->name_ar }} — {{ $x->price }} ج@if ($x->old_price) بدل {{ $x->old_price }}@endif{{ $x->visible ? '' : ' (مخفي)' }}</option>
        @endforeach
      </select>
      <p class="hint">النافذة بتظهر بس لو المنتج ظاهر وليه «سعر قديم». الطلب بيتحسب بسعر المنتج نفسه، فلو عايز تغيّر السعر أو توقّف العرض عدّله من «المنتجات».</p>
      {!! $err('product') !!}
    </div>
    @if ($offers->isNotEmpty())
      <p class="hint">المنتجات اللي عليها خصم دلوقتي: {{ $offers->map(fn ($x) => $x->name_ar.' ('.$x->price.' بدل '.$x->old_price.')')->implode('، ') }}.</p>
    @endif
  </div>

  <div class="card stack">
    <h2>لو اخترت «قائمة عروض»</h2>
    <p class="flash flash--err" role="note" style="margin:0">كل سطر لازم يطابق سعر أو عرض حقيقي في المتجر. السطور دي كلام بس، ومش بتغيّر أي سعر. الخصم الحقيقي بيتعمل من «المنتجات ← المنتج ← السعر والسعر القديم»، والباكدج (زي البوكيه مع الميدالية) بيتعمل منتج لوحده بسعره.</p>
    <div class="row row--2">
      <div class="field"><label for="title_ar">العنوان بالعربي</label><input type="text" id="title_ar" name="title_ar" value="{{ $v('title_ar', $p['title']['ar']) }}" maxlength="80" placeholder="وايت فرايداي 🤍">{!! $err('title_ar') !!}</div>
      <div class="field"><label for="title_en">العنوان بالإنجليزي</label><input type="text" id="title_en" name="title_en" value="{{ $v('title_en', $p['title']['en']) }}" maxlength="80" dir="ltr" placeholder="White Friday 🤍">{!! $err('title_en') !!}</div>
    </div>
    <div class="row row--2">
      <div class="field"><label for="lines_ar">السطور بالعربي</label><textarea id="lines_ar" name="lines_ar" rows="6">{{ old('lines_ar', implode("\n", $p['lines']['ar'])) }}</textarea><p class="hint">سطر لكل عرض، من ١ لـ ٦، وكل سطر لحد ١٢٠ حرف.</p>{!! $err('lines_ar') !!}</div>
      <div class="field"><label for="lines_en">السطور بالإنجليزي</label><textarea id="lines_en" name="lines_en" rows="6" dir="ltr">{{ old('lines_en', implode("\n", $p['lines']['en'])) }}</textarea><p class="hint">لو سبتها فاضية، الصفحة الإنجليزي هتعرض السطور العربي.</p>{!! $err('lines_en') !!}</div>
    </div>
    <p class="hint">في «صورة منتج» العنوان والسطور والزرار دول مش بيظهروا: النافذة بتاخد اسم المنتج وصورته وسعره من صفحته. ومتتمسحش، فتقدر ترجع لها بعدين.</p>
  </div>

  <div class="card stack">
    <h2>زرار (اختياري، لقائمة العروض)</h2>
    <div class="row row--2">
      <div class="field"><label for="cta_ar">كلمة الزرار بالعربي</label><input type="text" id="cta_ar" name="cta_ar" value="{{ $v('cta_ar', $p['cta']['ar']) }}" maxlength="40" placeholder="شوف العروض">{!! $err('cta_ar') !!}</div>
      <div class="field"><label for="cta_en">كلمة الزرار بالإنجليزي</label><input type="text" id="cta_en" name="cta_en" value="{{ $v('cta_en', $p['cta']['en']) }}" maxlength="40" dir="ltr" placeholder="See the offers">{!! $err('cta_en') !!}</div>
    </div>
    <div class="field"><label for="link">اللينك</label><input type="text" id="link" name="link" value="{{ $v('link', $p['link']) }}" maxlength="300" dir="ltr" placeholder="#shop">
      <p class="hint">صفحة من المتجر زي <bdi class="code">#shop</bdi> أو <bdi class="code">?cat=bouquets#shop</bdi>، أو لينك كامل يبدأ بـ https://. سيبه فاضي ومن غير زرار.</p>{!! $err('link') !!}</div>
  </div>

  <div class="card stack">
    <h2>المواعيد (اختياري)</h2>
    <div class="row row--2">
      <div class="field"><label for="start">تبدأ يوم</label><input type="date" id="start" name="start" value="{{ $v('start', $p['start']) }}">{!! $err('start') !!}</div>
      <div class="field"><label for="end">آخر يوم</label><input type="date" id="end" name="end" value="{{ $v('end', $p['end']) }}">{!! $err('end') !!}</div>
    </div>
    <p class="hint">فاضيين = النافذة شغّالة على طول طول ما العلامة اللي فوق متعلّمة. آخر يوم بيكون محسوب كله.</p>
  </div>

  <button type="submit" class="btn btn--primary btn--block">احفظ النافذة</button>
  <p class="hint muted">التغيير بيوصل المتجر خلال دقيقة. أي تعديل في الكلام بيخلّي النافذة تظهر تاني للي قفلها قبل كده.</p>
</form>
@endsection
