{{-- A guide: everything is in the page for a reader without JavaScript. assets/js/collection.js brings the cards up to date, and
     assets/js/guide.js adds the choosing («عايز تقول إيه؟»), the name and the copy buttons, which stay hidden without it.
     $x: one language of an entry of StoreGuides::all(), $t: lang/{ar,en}/guide.php. Lines with {!! !!} are escaped by StoreGuides::rich() --}}
@php
    use App\Services\StorePages;
    $tabs = array_filter($x['sections'], fn ($s) => $s['tab']);
    $link = fn ($p) => $home.StorePages::FOLDER.'/'.$p['id'].'.html';
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $named = false;
@endphp
<div class="wrap col gd" data-copied="{{ $t['copied'] }}" data-failed="{{ $t['failed'] }}">
<nav class="crumbs" aria-label="{{ $crumb }}"><ol>
<li><a href="{{ $home }}">{{ $c['home'] }}</a></li>
<li><a href="{{ $home }}guides/">{{ $index['name'] }}</a></li>
<li aria-current="page">{{ $x['name'] }}</li></ol></nav>
<header class="col-head">
<h1>{{ $x['h1'] }}</h1>
<p class="col-intro gd-answer">{{ $x['answer'] }}</p>
<p class="col-facts muted">{{ $updated }}</p>
</header>
@if (count($tabs) > 2)
<nav class="col-jump gd-jump" aria-label="{{ $t['jump'] }}"><ul>
@foreach ($tabs as $s)
<li><a href="{{ $self }}#{{ $s['id'] }}">{{ $s['tab'] }}</a></li>
@endforeach
</ul></nav>
@endif
@foreach ($x['sections'] as $s)
<section class="gd-sec" id="{{ $s['id'] }}">
@if ($s['messages'] && ! $named)
@php($named = true)
<label class="gd-who" hidden><span>{{ $t['name'] }}</span><input type="text" maxlength="15" autocomplete="off"></label>
@endif
<h2>{{ $s['h2'] }}</h2>
@foreach ($s['text'] as $line)
<p class="gd-text">{!! $line !!}</p>
@endforeach
@if (isset($s['facts']))
<p class="col-facts muted">{!! $facts($s['facts']) !!}</p>
@endif
@if ($s['list'])
<ul class="gd-list">
@foreach ($s['list'] as $line)
<li>{!! $line !!}</li>
@endforeach
</ul>
@endif
@if ($s['table'])
<div class="gd-table" tabindex="0" role="region" aria-label="{{ $s['h2'] }}"><table>
<thead><tr>@foreach ($s['table']['head'] as $i => $cell)@if ($i)<th scope="col">{{ $cell }}</th>@else<td></td>@endif @endforeach</tr></thead>
<tbody>
@foreach ($s['table']['rows'] as $row)
<tr>@foreach ($row as $i => $cell)@if ($i)<td data-h="{{ $s['table']['head'][$i] }}">{{ $cell }}</td>@else<th scope="row">{{ $cell }}</th>@endif @endforeach</tr>
@endforeach
</tbody></table></div>
@endif
@if ($s['cats'])
<div class="gd-table gd-cats"><table>
<thead><tr><th scope="col">{{ $t['kind'] }}</th><th scope="col">{{ $t['for'] }}</th><th scope="col">{{ $t['from'] }}</th><th scope="col">{{ $t['days'] }}</th></tr></thead>
<tbody>
@foreach ($s['cats'] as $r)
<tr><th scope="row"><a href="{{ $home.$r['path'] }}">{{ $r['name'] }}</a></th><td>{{ $r['for'] }}</td><td data-h="{{ $t['from'] }}">{!! StorePages::money($r['from'], $lang) !!}</td><td data-h="{{ $t['days'] }}">{{ $r['days'] }}</td></tr>
@endforeach
</tbody></table></div>
@endif
@if ($s['days'])
<div class="gd-table gd-days"><table>
<thead><tr><th scope="col">{{ $t['piece'] }}</th><th scope="col">{{ $t['days'] }}</th></tr></thead>
<tbody>
@foreach (collect($s['days'])->sortBy('leadDays') as $p)
<tr><th scope="row"><a href="{{ $link($p) }}">{{ $p[$lang] }}</a></th><td>{{ StorePages::days($p['leadDays'], $lang) }}</td></tr>
@endforeach
</tbody></table></div>
@endif
@if ($s['options'])
<div class="gd-say">
<nav class="col-jump" aria-label="{{ $s['h2'] }}"><ul>
@foreach ($s['options'] as $o)
<li><a href="{{ $self }}#say-{{ $o['id'] }}">{{ $o['tab'] }}</a></li>
@endforeach
</ul></nav>
@foreach ($s['options'] as $o)
<div class="gd-panel" id="say-{{ $o['id'] }}">
<h3>{{ $o['h3'] }}</h3>
<p class="gd-text">{!! $o['text'] !!}</p>
@if ($o['flowers'])
<p class="gd-links">@foreach ($o['flowers'] as $f)<a href="{{ $self }}#f-{{ $f['id'] }}">{{ $f['name'] }}</a> @endforeach</p>
@endif
@include('store.guide-cards', ['products' => $o['products']])
@include('store.guide-links', ['links' => $o['links']])
</div>
@endforeach
</div>
@endif
@if ($s['items'])
<ul class="gd-flowers">
@foreach ($s['items'] as $f)
<li id="f-{{ $f['id'] }}"><a class="gd-pic" href="{{ $link($f['pieces'][0]) }}" tabindex="-1" aria-hidden="true"><img src="{{ $small($f['pieces'][0]['images'][0]) }}" alt="{{ StorePages::alt($f['pieces'][0], $lang) }}" loading="lazy" width="400" height="500"></a>
<div><h3>{{ $f['name'] }} <span class="gd-dots" aria-hidden="true">@foreach ($f['colors'] as $color)<i style="--c:{{ $color }}"></i>@endforeach</span></h3>
<p class="gd-mean">{{ $f['meaning'] }}</p>
<p>{{ $f['note'] }}</p>
<p class="gd-pieces"><span>{{ $t['pieces'] }}</span> @foreach ($f['pieces'] as $p)<a href="{{ $link($p) }}">{{ $p[$lang] }}</a>{{ $loop->last ? '' : ($lang === 'ar' ? '، ' : ', ') }}@endforeach</p></div></li>
@endforeach
</ul>
@endif
@if ($s['messages'])
<ul class="gd-msgs">
@foreach ($s['messages'] as $m)
<li class="gd-msg"><p>{!! $m['html'] !!}</p>@if ($m['to'])<small>{{ $m['to'] }}</small>@endif<button class="gd-copy" type="button" hidden>{{ $t['copy'] }}</button></li>
@endforeach
</ul>
@endif
@if ($s['products'])
@include('store.guide-cards', ['products' => $s['products']])
@endif
@include('store.guide-links', ['links' => $s['links']])
</section>
@endforeach
<section class="gd-sec" id="faq">
<h2>{{ $t['faq'] }}</h2>
<div class="faq-list">
@foreach ($x['faq'] as $q)
<details{{ $loop->first ? ' open' : '' }}><summary>{{ $q['q'] }}<i></i></summary><div class="faq-a">{{ $q['a'] }}</div></details>
@endforeach
</div>
</section>
<nav class="col-more" aria-label="{{ $t['next'] }}">
<h2>{{ $t['next'] }}</h2>
<ul>
@foreach ($next as $g)
<li><a href="{{ $home.$g['path'] }}">{{ $g[$lang]['name'] }}</a></li>
@endforeach
<li><a href="{{ $home }}guides/">{{ $t['all'] }}</a></li>
</ul>
</nav>
<div class="doc-next"><a class="btn btn-dark" href="{{ $home }}#shop">{{ $t['shop'] }}</a><a class="btn btn-outline" href="{{ $home }}#custom">{{ $t['custom'] }}</a><a class="btn btn-outline" href="{{ $home }}how-to-order/">{{ $c['how'] }}</a></div>
</div>
