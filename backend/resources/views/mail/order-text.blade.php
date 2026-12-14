{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@foreach ($items as $i)
- {!! $i['title'] !!} × {{ $i['qty'] }}: {!! $i['amount'] !!}{!! $i['detail'] ? ' ('.$i['detail'].')' : '' !!}
@endforeach

@foreach ($facts as $f)
{!! $f['label'] !!}: {!! $f['value'] !!}
@endforeach

{!! $button['label'] !!}: {!! $button['url'] !!}
@if ($hint)
{!! $hint !!}
@endif

{!! $footnote !!}
{{ config('brand.name') }} · https://{{ config('brand.site') }}
