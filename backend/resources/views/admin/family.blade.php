@extends('admin.layout')
@section('title', 'عائلة المتاجر')
@section('content')
<div class="page-head"><div><h1>عائلة المتاجر</h1><p class="lede">رفيق وسُمو وفلوريا بيعرّفوا الزوار ببعض. الشرح كله في <bdi class="code">docs/FAMILY.md</bdi>.</p></div></div>

<form method="post" action="{{ url('/admin/family/local') }}" data-ajax class="card stack">
  @csrf @method('PUT')
  <label class="check"><input type="checkbox" name="on" value="1" @checked($on)><span><strong>شغّالة في فلوريا</strong> — مفتاح المتجر ده لوحده. شيل العلامة وكل حاجة من العائلة تختفي من فلوريا، والمتجرين التانيين زي ما هم.</span></label>
  @if ($missing)
    <p class="flash flash--err" role="alert" style="margin:0">الربط لسه ناقص، فمفيش حاجة هتظهر: محتاج {{ count($missing) > 1 ? 'القيم دي' : 'القيمة دي' }} في ملف <bdi class="code">.env</bdi> على السيرفر: @foreach ($missing as $m)<bdi class="code">{{ $m }}</bdi> @endforeach. بتتكتب مرة واحدة، والخطوات في آخر <bdi class="code">docs/FAMILY.md</bdi>.</p>
  @elseif (! $signed)
    <p class="flash flash--err" role="alert" style="margin:0">أكواد الهدايا واقفة: ناقص <bdi class="code">FAMILY_SIGN_KEY</bdi> في ملف <bdi class="code">.env</bdi> على السيرفر (لازم تكون نفس القيمة في المتاجر التلاتة). باقي الحاجات شغّالة عادي.</p>
  @endif
  @if ($fetched && ! $fresh)
    <p class="flash flash--err" role="alert" style="margin:0">آخر مرة اتسحبت فيها الإعدادات كانت من أكتر من يوم، فالعائلة مخفية من المتجر لحد ما الاتصال برفيق يرجع.</p>
  @endif
  <div class="between"><button type="submit" class="btn btn--primary">احفظ المفتاح</button>
    @if ($fetched)<small class="muted">آخر نسخة وصلت: {{ \App\Support\Fmt::date($fetched) }}</small>@endif</div>
</form>

@if ($problem)
  <div class="card stack section-gap" role="alert"><p class="flash flash--err" style="margin:0">{{ $problem }}</p><a class="btn" href="{{ url('/admin/family') }}">جرّب تاني</a></div>
@elseif ($boot)
  <div class="sum section-gap">اللي تحت مشترك بين المتاجر التلاتة<small>أي تعديل هنا بيظهر في رفيق وسُمو كمان. كل جزء ليه مفتاح وزرار حفظ لوحده.</small></div>
  <div id="family-app" class="section section-gap"></div>
  <noscript><p class="flash flash--err">الشاشة دي محتاجة جافاسكريبت شغّال في المتصفح.</p></noscript>
  <script type="application/json" id="family-data">{!! json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
@endsection
@push('scripts')
@if ($boot)<script src="{{ url('admin/family.js') }}?v={{ filemtime(public_path('admin/family.js')) }}" defer></script>@endif
@endpush
