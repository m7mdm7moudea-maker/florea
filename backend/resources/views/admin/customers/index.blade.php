@extends('admin.layout')
@section('title', 'العملاء')
@section('content')
@php use App\Support\Fmt; @endphp
<div class="page-head">
  <div><h1>العملاء</h1><p class="lede">{{ Fmt::num($customers->total()) }} عميل{{ $q !== '' ? ' بالبحث ده' : '' }}، متجمّعين برقم التليفون.@if ($accountsCount) و{{ Fmt::num($accountsCount) }} عاملين حساب على الموقع.@endif</p></div>
  <div class="actions">@if ($customers->total() || $q !== '')@include('admin.partials.report-panel', ['action' => '/admin/reports/customers', 'title' => 'تقرير العملاء', 'filters' => ['q' => $q], 'lines' => $q !== '' ? [['بحث', '«'.$q.'»']] : []])@endif @if ($accountsCount)<a class="btn btn--sm" href="{{ url('/admin/customers?accounts=1') }}">الحسابات على الموقع</a>@endif<a class="btn btn--sm" href="{{ url('/admin/more') }}">رجوع</a></div>
</div>

<form class="card card--plain filters" method="get" action="{{ url('/admin/customers') }}" role="search">
  <div class="field"><label for="q">ابحث بالاسم أو التليفون</label><input type="search" id="q" name="q" value="{{ $q }}" autocomplete="off"></div>
  <div class="actions"><button type="submit" class="btn btn--primary btn--sm">دوّر</button>@if ($q !== '')<a class="btn btn--sm" href="{{ url('/admin/customers') }}">امسح البحث</a>@endif</div>
</form>

@if ($customers->isEmpty())
  @if ($q !== '')
    @include('admin.partials.empty-state', ['text' => 'مفيش عميل بالبحث ده.', 'cta' => 'امسح البحث', 'href' => url('/admin/customers')])
  @else
    @include('admin.partials.empty-state', ['text' => 'لسه مفيش عملاء. أول ما يوصل طلب هتلاقي صاحبه هنا.', 'cta' => 'سجّل طلب جه على واتساب', 'href' => url('/admin/orders/create')])
  @endif
@else
<div class="list">
@foreach ($customers as $c)
  <a class="card ocard" href="{{ url('/admin/customers/'.$c->phone) }}">
    <strong class="ocard__name">{{ $c->name }}@if ($c->account) <span class="badge badge--lilac">حساب</span>@endif</strong>
    <span class="ocard__meta"><bdi class="code">{{ $c->phone }}</bdi></span>
    <span class="ocard__meta">{{ Fmt::num($c->orders_count) }} {{ $c->orders_count === 1 ? 'طلب' : 'طلبات' }}@if ($c->last_at) · آخر طلب {{ Fmt::date($c->last_at) }}@endif</span>
    <span class="ocard__money">دفع <strong>{{ Fmt::money($c->paid) }}</strong></span>
  </a>
@endforeach
</div>
@if ($customers->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($customers->previousPageUrl())<a class="btn btn--sm" href="{{ $customers->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ Fmt::num($customers->currentPage()) }} من {{ Fmt::num($customers->lastPage()) }}</span>
    @if ($customers->nextPageUrl())<a class="btn btn--sm" href="{{ $customers->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
@endif
@endsection
