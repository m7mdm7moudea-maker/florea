@extends('admin.layout')
@section('title', $name)
@section('content')
@php
    use App\Support\Fmt;
    use App\Support\Phone;
    $wa = Phone::whatsapp($phone);
@endphp
<div class="page-head">
  <div><h1>{{ $name }}</h1><p class="lede"><bdi class="code">{{ $phone }}</bdi> · {{ Fmt::num($orders->count()) }} {{ $orders->count() === 1 ? 'طلب' : 'طلبات' }} · دفع {{ Fmt::money($paid) }}@if ($account) · <span class="badge badge--lilac">عنده حساب على الموقع</span>@endif</p></div>
  <div class="actions">
    <a class="btn btn--sm btn--primary" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">كلّمه واتساب</a>
    <a class="btn btn--sm" href="{{ url('/admin/customers') }}">رجوع للعملاء</a>
  </div>
</div>
@if (session('temp_password'))
<div class="card card--plain stack" role="status">
  <p><strong>كلمة السر المؤقتة:</strong> <bdi class="code">{{ session('temp_password') }}</bdi></p>
  <p class="muted">ابعتها للعميل على واتساب. هتظهر هنا المرة دي بس، وكل الأجهزة اللي كان داخل منها خرجت. يقدر يغيّرها من «حسابي» في الموقع.</p>
</div>
@endif
@if ($account)
<div class="card card--plain stack">
  <p><strong>حساب على الموقع</strong> باسم {{ $account->name }} · اتعمل {{ Fmt::date($account->created_at) }}@if ($account->last_login_at) · آخر دخول {{ Fmt::date($account->last_login_at) }}@endif · {{ Fmt::num($account->orders_count) }} {{ $account->orders_count === 1 ? 'طلب' : 'طلبات' }} على الحساب</p>
  <p class="muted">لو نسي كلمة السر، اعمله واحدة مؤقتة وابعتهاله على واتساب. اتأكد الأول إنه بيكلمك من نفس الرقم ده.</p>
  <form method="post" action="{{ url('/admin/customers/'.$phone.'/password') }}">@csrf
    <button type="submit" class="btn btn--sm" data-confirm="تعمل كلمة سر مؤقتة جديدة للحساب ده؟ القديمة هتبطل، وأي جهاز داخل بيها هيخرج.">اعمل كلمة سر مؤقتة</button>
  </form>
</div>
@endif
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
