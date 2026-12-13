{{-- «تسوّق المشهد» at the top of /family/. Same marks as lookHTML() in assets/js/family.js, which then makes the picture itself answer. $l: one of FamilyView's looks --}}
@php
    $src = fn ($name, $size) => \App\Services\Family\FamilyLooks::DIR."/{$l['slug']}/{$name}-{$size}.webp?v={$l['v']}";
    $set = fn ($name) => $src($name, 800).' 800w, '.$src($name, 1120).' 1120w';
    $moments = empty($l['frames']) ? [] : [$l['label'], ...array_column($l['frames'], 'label')];
@endphp
<section class="fam-look" data-look="{{ $l['slug'] }}">
<div class="fam-look-head"><p class="eyebrow dark">{{ $t['look'] }}</p><h2>{{ $l['title'][$lang] }}</h2></div>
<div class="fam-stage"><p class="fam-hint">{{ $t['look_hint'] }}</p>
<div class="fam-scene" style="aspect-ratio:{{ $l['width'] }}/{{ $l['height'] }}"><img class="fam-base" src="{{ $src('base', 800) }}" srcset="{{ $set('base') }}" sizes="(min-width:900px) 560px, 92vw" alt="{{ $l['alt'][$lang] }}" width="{{ $l['width'] }}" height="{{ $l['height'] }}" @if ($first) fetchpriority="high" @else loading="lazy" @endif></div>
{{-- the buttons keep their room here; family.js shows them when they can be pressed --}}
@if ($moments)<div class="fam-moments wait" role="group" aria-label="{{ $t['moments'] }}">@foreach ($moments as $m)<button class="fam-moment-btn" type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $m[$lang] }}</button>@endforeach<button class="icon-btn fam-play" type="button"></button></div>
@endif
</div>
<small class="fam-look-note muted">{{ $t['look_note'] }}</small>
<ul class="fam-pieces" tabindex="-1">
@foreach ($l['layers'] as $x)
@php
    $mine = $x['shop'] === \App\Services\Family\FamilyShops::me();
    $p = $mine ? ['id' => $x['id'], 'title' => ['ar' => $own[$x['id']]['ar'], 'en' => $own[$x['id']]['en']], 'price' => $own[$x['id']]['price'], 'old_price' => $own[$x['id']]['old']] : $x['product'];
    $name = $names[$x['shop']][$lang];
    // the product's own photo; the piece cut out of the scene only stands in for it
    $photo = $mine ? preg_replace('/-800\.webp$/', '-400.webp', $own[$x['id']]['images'][0]) : $p['image'];
@endphp
<li data-key="{{ $x['key'] }}"><span class="fam-cut"><img src="{{ $photo }}" data-cut="{{ $src($x['key'], 800) }}" alt="" loading="lazy" width="64" height="80" referrerpolicy="no-referrer" onerror="this.onerror=null;this.parentNode.classList.add('cut');this.src=this.dataset.cut"></span><div class="fam-piece"><b>{{ $p['title'][$lang] }}</b><small>{{ $mine ? $t['ours'] : str_replace(':shop', $name, $t['sister']) }}</small>@include('store.family-price')</div>
<div class="fam-acts">@if ($mine)<button class="btn btn-dark" type="button" data-part="{{ $x['id'] }}" data-qty="1">{{ $t['add'] }}</button><a class="btn btn-outline" href="{{ $home.\App\Services\StorePages::FOLDER.'/'.$x['id'].'.html' }}">{{ $t['details'] }}</a>@else @php($go = str_replace(':shop', $name, $t['see']))<a class="btn btn-outline fam-go" href="{{ $p['url'][$lang].(str_contains($p['url'][$lang], '?') ? '&' : '?').'utm_source=family&utm_medium=look&utm_campaign='.\App\Services\Family\FamilyShops::me() }}" target="_blank" rel="noopener" aria-label="{{ $go }}: {{ $p['title'][$lang] }} ({{ $t['new_tab'] }})">{{ $go }}</a>@endif</div></li>
@endforeach
</ul>
</section>
