{{-- Every order email (App\Mail\OrderMail): lines, the order's items, label and value facts, one button. Text twin: order-text --}}
@extends('mail.kit.layout')
@section('content')
@foreach ($lines as $line)
<p style="margin:0 0 12px;">{{ $line }}</p>
@endforeach
@if ($items !== [])
@include('mail.kit.items', ['items' => $items])
@endif
@include('mail.kit.facts', ['facts' => $facts])
@if ($hint)
<p style="margin:0;font-size:14px;text-align:center;color:{{ \App\Reports\Kit\Brand::current()->color('muted') }};">{{ $hint }}</p>
@endif
@endsection
