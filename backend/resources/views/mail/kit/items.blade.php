{{-- Order lines: $items = [['title' => …, 'detail' => …|null, 'qty' => int, 'amount' => string], …], $rtl --}}
@php($c = \App\Reports\Kit\Brand::current()->colors)
@php($rtl ??= true)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0 6px;">
@foreach ($items as $i)
<tr>
<td align="{{ $rtl ? 'right' : 'left' }}" style="padding:10px 0;border-bottom:1px solid {{ $c['line'] }};font-size:15px;line-height:1.6;color:{{ $c['ink'] }};"><strong>{{ $i['title'] }}</strong> <span style="color:{{ $c['muted'] }};">× {{ $i['qty'] }}</span>@if ($i['detail'] ?? null)<br><span style="font-size:13px;color:{{ $c['muted'] }};">{{ $i['detail'] }}</span>@endif</td>
<td align="{{ $rtl ? 'left' : 'right' }}" style="padding:10px 0;border-bottom:1px solid {{ $c['line'] }};font-size:15px;white-space:nowrap;vertical-align:top;color:{{ $c['ink'] }};">{{ $i['amount'] }}</td>
</tr>
@endforeach
</table>
