@extends('admin.layout')
@section('title', 'الحسابات على الموقع')
@section('content')
@php use App\Support\Fmt; @endphp
<div class="page-head">
  <div><h1>الحسابات على الموقع</h1><p class="lede">{{ Fmt::num($accounts->total()) }} حساب{{ $q !== '' ? ' بالبحث ده' : '' }}. الرقم اللي في الحساب العميل كتبه بنفسه، ومحدش اتأكد منه.</p></div>
  <div class="actions">@include('admin.partials.report-panel', ['action' => '/admin/reports/customers', 'title' => 'تقرير حسابات الموقع', 'filters' => ['q' => $q, 'accounts' => '1'], 'lines' => $q !== '' ? [['بحث', '«'.$q.'»']] : []])<a class="btn btn--sm" href="{{ url('/admin/customers') }}">رجوع للعملاء</a></div>
</div>

<form class="card card--plain filters" method="get" action="{{ url('/admin/customers') }}" role="search">
  <input type="hidden" name="accounts" value="1">
  <div class="field"><label for="q">ابحث بالاسم أو التليفون</label><input type="search" id="q" name="q" value="{{ $q }}" autocomplete="off"></div>
  <div class="actions"><button type="submit" class="btn btn--primary btn--sm">دوّر</button>@if ($q !== '')<a class="btn btn--sm" href="{{ url('/admin/customers?accounts=1') }}">امسح البحث</a>@endif</div>
</form>

@if ($accounts->isEmpty())
  @include('admin.partials.empty-state', ['text' => $q !== '' ? 'مفيش حساب بالبحث ده.' : 'لسه محدش عمل حساب على الموقع.'])
@else
<div class="list">
@foreach ($accounts as $a)
  <a class="card ocard" href="{{ url('/admin/customers/'.$a->phone) }}">
    <strong class="ocard__name">{{ $a->name }}</strong>
    <span class="ocard__meta"><bdi class="code">{{ $a->phone }}</bdi></span>
    <span class="ocard__meta">اتعمل {{ Fmt::date($a->created_at) }}@if ($a->last_login_at) · آخر دخول {{ Fmt::date($a->last_login_at) }}@endif</span>
    <span class="ocard__money">{{ Fmt::num($a->orders_count) }} {{ $a->orders_count === 1 ? 'طلب' : 'طلبات' }} على الحساب</span>
  </a>
@endforeach
</div>
@if ($accounts->hasPages())
  <nav class="pager" aria-label="الصفحات">
    @if ($accounts->previousPageUrl())<a class="btn btn--sm" href="{{ $accounts->previousPageUrl() }}" rel="prev">السابق</a>@endif
    <span class="muted">صفحة {{ Fmt::num($accounts->currentPage()) }} من {{ Fmt::num($accounts->lastPage()) }}</span>
    @if ($accounts->nextPageUrl())<a class="btn btn--sm" href="{{ $accounts->nextPageUrl() }}" rel="next">التالي</a>@endif
  </nav>
@endif
@endif
@endsection
