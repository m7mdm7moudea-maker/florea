{{-- «متاجري»: the owner's other dashboards, as plain links (each has its own sign-in). config florea.stores --}}
@php $stores = config('florea.stores', []); @endphp
@if (count($stores) > 1)
<details class="stores">
  <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.500 5.500 4h13L20 9.500"/><path d="M4 9.500a2.700 2.700 0 0 0 5.300 0 2.700 2.700 0 0 0 5.400 0 2.700 2.700 0 0 0 5.300 0"/><path d="M5.500 12v8h13v-8M10 20v-4.500h4V20"/></svg><span>متاجري</span></summary>
  <ul>
    @foreach ($stores as $key => $s)
      @php $host = parse_url($s['url'] ?? '', PHP_URL_HOST) ?: ($s['url'] ?? ''); @endphp
      <li>
        @if (! empty($s['current']))
          <a href="{{ $s['url'] }}" aria-current="page"><span class="st-mark st-mark--{{ $key }}" aria-hidden="true">{{ $s['initial'] }}</span><span><strong>{{ $s['name'] }}</strong><small>إنت هنا</small></span></a>
        @else
          <a href="{{ $s['url'] }}" target="_blank" rel="noopener"><span class="st-mark st-mark--{{ $key }}" aria-hidden="true">{{ $s['initial'] }}</span><span><strong>{{ $s['name'] }}</strong><small dir="ltr">{{ $host }}</small></span><span class="sr">(بيفتح في تبويب جديد)</span></a>
        @endif
      </li>
    @endforeach
  </ul>
</details>
@endif
