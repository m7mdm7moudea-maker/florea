@if ($links)
<p class="gd-links"><span>{{ $t['see'] }}</span> @foreach ($links as $l)<a href="{{ $home.$l['path'] }}">{{ $l['name'] }}</a> @endforeach</p>
@endif
