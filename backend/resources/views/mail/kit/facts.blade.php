{{-- Label and value lines: $facts = [['label' => …, 'value' => …, 'ltr' => bool, 'strong' => bool], …], $rtl --}}
@php($c = \App\Reports\Kit\Brand::current()->colors)
@php($rtl ??= true)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:14px 0;background-color:{{ $c['paper'] }};border:1px solid {{ $c['line'] }};">
@foreach ($facts as $f)
<tr>
<td align="{{ $rtl ? 'right' : 'left' }}" style="padding:9px 14px;font-size:14px;color:{{ $c['muted'] }};{{ $loop->last ? '' : 'border-bottom:1px solid '.$c['line'].';' }}white-space:nowrap;vertical-align:top;">{{ $f['label'] }}</td>
<td align="{{ $rtl ? 'left' : 'right' }}" style="padding:9px 14px;font-size:{{ ($f['strong'] ?? false) ? '18px' : '15px' }};font-weight:{{ ($f['strong'] ?? false) ? 'bold' : 'normal' }};color:{{ ($f['strong'] ?? false) ? $c['dark'] : $c['ink'] }};{{ $loop->last ? '' : 'border-bottom:1px solid '.$c['line'].';' }}"><span @if ($f['ltr'] ?? false) dir="ltr" @endif>{{ $f['value'] }}</span></td>
</tr>
@endforeach
</table>
