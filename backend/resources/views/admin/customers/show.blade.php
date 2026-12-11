@extends('admin.layout')
@section('title', $name)
@section('content')
@php
    use App\Support\Fmt;
    use App\Support\Phone;
    $wa = Phone::whatsapp($phone);
@endphp
<div class="page-head">
  <div><h1>{{ $name }}</h1><p class="lede"><bdi class="code">{{ $phone }}</bdi> · {{ Fmt::num($orders->count()) }} {{ $orders->count() === 1 ? 'طلب' : 'طلبات' }} · دفع {{ Fmt::money($paid) }}</p></div>
  <div class="actions">
    <a class="btn btn--sm btn--primary" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">كلّمه واتساب</a>
    <a class="btn btn--sm" href="{{ url('/admin/customers') }}">رجوع للعملاء</a>
  </div>
</div>
<div class="list">
@foreach ($orders as $o)
  <a class="card ocard" href="{{ url('/admin/orders/'.$o->id) }}">
    <div class="ocard__top"><span class="code">{{ $o->code }}</span>@include('admin.partials.status-badge', ['status' => $o->status])</div>
    <span class="ocard__meta">اتسجّل {{ Fmt::date($o->created_at) }} · يتسلّم {{ Fmt::date($o->due_date) }}</span>
    <span class="ocard__money">@if ($o->price_pending)<span class="badge badge--cream">السعر لسه هيتحدد</span>@else<strong>{{ Fmt::money($o->total()) }}</strong>@endif</span>
  </a>
@endforeach
</div>
@endsection
