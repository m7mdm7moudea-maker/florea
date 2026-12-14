{{-- /guides/: the list of the guides that are written now. $x: one language of data/guides/index.json --}}
<div class="wrap col gd">
<nav class="crumbs" aria-label="{{ $crumb }}"><ol>
<li><a href="{{ $home }}">{{ $c['home'] }}</a></li>
<li aria-current="page">{{ $x['name'] }}</li></ol></nav>
<header class="col-head">
<h1>{{ $x['h1'] }}</h1>
<p class="col-intro">{{ $x['answer'] }}</p>
</header>
<ul class="gd-index">
@foreach ($guides as $g)
<li><a href="{{ $home.$g['path'] }}"><img src="{{ preg_replace('/-800\.webp$/', '-400.webp', $g['cover']['images'][0]) }}" alt="{{ App\Services\StorePages::alt($g['cover'], $lang) }}" {!! $loop->first ? 'fetchpriority="high"' : 'loading="lazy"' !!} width="400" height="500">
<div><h2>{{ $g[$lang]['name'] }}</h2>
<p>{{ $g[$lang]['description'] }}</p></div></a></li>
@endforeach
</ul>
<div class="doc-next"><a class="btn btn-dark" href="{{ $home }}#shop">{{ $t['shop'] }}</a><a class="btn btn-outline" href="{{ $home }}#custom">{{ $t['custom'] }}</a><a class="btn btn-outline" href="{{ $home }}faq/">{{ $t['faq'] }}</a></div>
</div>
