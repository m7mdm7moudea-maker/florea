{{-- A category or occasion page: everything a reader without JavaScript needs. assets/js/collection.js then redraws the cards
     with the live prices, the heart and the add button. $c: an entry of StoreCollections::all(), $t: lang/{ar,en}/collection.php --}}
@php
    $x = $c[$lang];
    $n = 0;
@endphp
<div class="wrap col">
<nav class="crumbs" aria-label="{{ $crumb }}"><ol>
<li><a href="{{ $home }}">{{ $t['home'] }}</a></li>
@if ($parent)
<li><a href="{{ $home.$parent['path'] }}">{{ $parent['name'][$lang] }}</a></li>
@endif
<li aria-current="page">{{ $x['h1'] }}</li></ol></nav>
<header class="col-head">
<h1>{{ $x['h1'] }}</h1>
<p class="col-intro">{{ $x['intro'] }}</p>
<p class="col-facts muted">{!! $facts !!}</p>
</header>
<h2>{{ $x['h2'] }}</h2>
@if (count($sections) > 1)
<nav class="col-jump" aria-label="{{ $t['jump'] }}"><ul>
@foreach ($sections as $s)
<li><a href="{{ $self }}#{{ $s['id'] }}">{{ $s['name'] }}</a></li>
@endforeach
</ul></nav>
@endif
@foreach ($sections as $s)
@if (count($sections) > 1)
<h3 class="col-group" id="{{ $s['id'] }}">@if ($s['path'])<a href="{{ $home.$s['path'] }}">{{ $s['name'] }}</a>@else{{ $s['name'] }}@endif</h3>
@endif
<div class="grid col-grid" data-ids="{{ implode(',', array_column($s['products'], 'id')) }}">
@foreach ($s['products'] as $p)
@include('store.card', ['first' => $n++ < 2])
@endforeach
</div>
@endforeach
@if ($guides)
<nav class="col-more" aria-label="{{ $t['guides'] }}">
<h2>{{ $t['guides'] }}</h2>
<ul>
@foreach ($guides as $g)
<li><a href="{{ $home.$g['path'] }}">{{ $g[$lang]['name'] }}</a></li>
@endforeach
</ul>
</nav>
@endif
<nav class="col-more" aria-label="{{ $t['more'] }}">
<h2>{{ $t['more'] }}</h2>
<ul>
@foreach ($others as $o)
@if ($o['kind'] === 'collections')
<li><a href="{{ $home.$o['path'] }}">{{ $o['name'][$lang] }}</a></li>
@endif
@endforeach
</ul>
@if (collect($others)->contains('kind', 'occasions'))
<h2>{{ $t['occasions'] }}</h2>
<ul>
@foreach ($others as $o)
@if ($o['kind'] === 'occasions')
<li><a href="{{ $home.$o['path'] }}">{{ $o['name'][$lang] }}</a></li>
@endif
@endforeach
</ul>
@endif
</nav>
<div class="doc-next"><a class="btn btn-dark" href="{{ $home }}#custom">{{ $t['custom'] }}</a><a class="btn btn-outline" href="{{ $home }}how-to-order/">{{ $t['how'] }}</a><a class="btn btn-outline" href="{{ $home }}#shop">{{ $t['all'] }}</a></div>
</div>
