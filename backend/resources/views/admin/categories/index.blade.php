@extends('admin.layout')
@section('title', 'الفئات')
@php
  $iconNames = ['chenille-tulip' => 'توليب شنيل', 'tulip-lamp' => 'أباجورة توليب', 'mini-frame' => 'برواز صغير', 'yarn-ball' => 'كرة خيط', 'crochet-rose' => 'وردة كروشيه', 'open-gift-box' => 'علبة هدية', 'gift-tag' => 'كارت هدية'];
@endphp
@section('content')
<div class="page-head"><div><h1>الفئات</h1><p class="lede">اسم الفئة وترتيبها. الفئة المخفية بتخفي منتجاتها من المتجر.</p></div><div class="actions">@if ($categories->isNotEmpty())@include('admin.partials.report-panel', ['action' => '/admin/data/categories', 'title' => 'تقرير الفئات', 'class' => 'btn--sm'])@endif<a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div></div>

<div class="list">
@forelse ($categories as $c)
  <form method="post" action="{{ url('/admin/categories/'.$c->id) }}" data-ajax class="card item">
    @csrf @method('PUT')
    <header>
      <h3>{{ $c->name_ar }}</h3>
      <span class="badge {{ $c->visible ? 'badge--success' : 'badge--muted' }}">{{ $c->visible ? 'ظاهرة' : 'مخفية' }}</span>
    </header>
    <p class="muted" style="font-size:14px"><span class="code">{{ $c->id }}</span> · {{ $c->products_count }} منتج</p>
    <div class="row row--2">
      <div class="field"><label for="ar-{{ $c->id }}">الاسم بالعربي</label><input type="text" id="ar-{{ $c->id }}" name="name_ar" value="{{ $c->name_ar }}" maxlength="80" required></div>
      <div class="field"><label for="en-{{ $c->id }}">الاسم بالإنجليزي</label><input type="text" id="en-{{ $c->id }}" name="name_en" value="{{ $c->name_en }}" dir="ltr" maxlength="80" required></div>
    </div>
    <div class="row row--2">
      <div class="field"><label for="ic-{{ $c->id }}">الأيقونة</label><select id="ic-{{ $c->id }}" name="icon">@foreach ($icons as $i)<option value="{{ $i }}" @selected($c->icon === $i)>{{ $iconNames[$i] ?? $i }}</option>@endforeach</select></div>
      <div class="field"><label for="so-{{ $c->id }}">الترتيب (الأصغر الأول)</label><input type="number" id="so-{{ $c->id }}" name="sort" value="{{ $c->sort }}" min="0" max="9999" inputmode="numeric"></div>
    </div>
    <label class="check"><input type="checkbox" name="visible" value="1" @checked($c->visible)> ظاهرة في المتجر</label>
    <button type="submit" class="btn btn--primary btn--sm">احفظ</button>
  </form>
@empty
  @include('admin.partials.empty-state', ['text' => 'مفيش فئات لسه. ابدأ بأول فئة.'])
@endforelse
</div>

<hr class="stitch">
<form method="post" action="{{ url('/admin/categories') }}" data-ajax class="card stack">
  @csrf
  <h2>زوّد فئة جديدة</h2>
  <div class="field"><label for="new-id">الكود (بالإنجليزي)</label><input type="text" id="new-id" name="id" dir="ltr" autocapitalize="off" autocomplete="off" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="60" required><p class="hint">حروف صغيرة وأرقام وشرطة، مثلًا gift-boxes. مش بيتغيّر بعد كده.</p></div>
  <div class="row row--2">
    <div class="field"><label for="new-ar">الاسم بالعربي</label><input type="text" id="new-ar" name="name_ar" maxlength="80" required></div>
    <div class="field"><label for="new-en">الاسم بالإنجليزي</label><input type="text" id="new-en" name="name_en" dir="ltr" maxlength="80" required></div>
  </div>
  <div class="row row--2">
    <div class="field"><label for="new-icon">الأيقونة</label><select id="new-icon" name="icon">@foreach ($icons as $i)<option value="{{ $i }}">{{ $iconNames[$i] ?? $i }}</option>@endforeach</select></div>
    <div class="field"><label for="new-sort">الترتيب</label><input type="number" id="new-sort" name="sort" value="{{ ($categories->max('sort') ?? 0) + 1 }}" min="0" max="9999" inputmode="numeric"></div>
  </div>
  <label class="check"><input type="checkbox" name="visible" value="1" checked> ظاهرة في المتجر</label>
  <button type="submit" class="btn btn--primary btn--block">ضيف الفئة</button>
</form>
@endsection
