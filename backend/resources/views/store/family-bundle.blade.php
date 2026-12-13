{{-- /family/bundles/<slug>/: one gift made of a piece from each shop. $b: FamilyView's bundle, this store's own part first. There is no total when a part is missing or has no price --}}
@php
    use App\Services\Family\FamilyShops;
    use App\Services\StorePages;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $n = fn ($qty) => $lang === 'ar' ? \App\Support\Fmt::num($qty) : $qty;
    $parts = collect($b['parts']);
    $sum = $parts->every(fn ($x) => $x['ok'] && $x['product']['price'] !== null) ? (int) round($parts->sum(fn ($x) => $x['qty'] * $x['product']['price'])) : null;
@endphp
<div class="wrap col fam">
<nav class="crumbs" aria-label="{{ $crumb }}"><ol>
<li><a href="{{ $home }}">{{ $t['home'] }}</a></li>
<li><a href="{{ $home }}family/">{{ $family['campaign']['title'][$lang] ?? $t['title'] }}</a></li>
<li aria-current="page">{{ $title }}</li></ol></nav>
<header class="col-head">
<h1>{{ $title }}</h1>
<p class="col-intro">{{ $lead }}</p>
</header>
<h2>{{ $t['parts'] }}</h2>
<div class="grid fam-parts">
@foreach ($b['parts'] as $x)
@php
    $p = $x['product'];
    $mine = $x['shop'] === FamilyShops::me();
@endphp
@if (! $p)
<article class="card fam-card fam-none"><div class="card-body"><span class="card-cat">{{ str_replace(':shop', $names[$x['shop']][$lang], $t['gone_title']) }}</span><h3>{{ $t['gone'] }}</h3></div></article>
@elseif ($mine && $x['ok'])
<article class="card"><div class="card-media"><a class="card-img" href="{{ $home.StorePages::FOLDER.'/'.$p['id'].'.html' }}" tabindex="-1" aria-hidden="true"><img src="{{ $small($p['image']) }}" alt="{{ $p['title'][$lang] }}" width="800" height="1000"></a></div>
<div class="card-body"><span class="card-cat">{{ $t['here'] }}</span><h3><a href="{{ $home.StorePages::FOLDER.'/'.$p['id'].'.html' }}">{{ $p['title'][$lang] }}</a>@if ($x['qty'] > 1) <bdi>× {{ $n($x['qty']) }}</bdi>@endif</h3><div class="card-buy">@include('store.family-price')</div>
<button class="btn btn-dark fam-go" type="button" data-part="{{ $p['id'] }}" data-qty="{{ $x['qty'] }}">{{ $t['add'] }}</button></div></article>
@elseif ($mine)
<article class="card fam-card"><div class="card-media"><div class="card-img"><img src="{{ $small($p['image']) }}" alt="{{ $p['title'][$lang] }}" width="800" height="1000"></div></div>
<div class="card-body"><h3>{{ $p['title'][$lang] }}</h3><div class="card-buy"><span class="price pending">{{ $t['gone'] }}</span></div></div></article>
@else
@include('store.family-card', ['shop' => $x['shop'], 'p' => $p, 'qty' => $x['qty'], 'ok' => $x['ok'], 'where' => 'bundle', 'label' => $t['finish']])
@endif
@endforeach
</div>
<div class="fam-sum">
@if ($sum !== null)
<p class="fam-total"><span>{{ $t['sum'] }}</span><b class="price">{!! StorePages::money($sum, $lang) !!}</b></p>
@endif
@if ($b['offer'])
<p class="fam-offer"><b>{{ $b['offer']['title'][$lang] }}</b><span>{{ $b['offer']['terms'][$lang] }}</span></p>
@endif
<p class="muted">{{ $t['separate'] }}</p>
</div>
<div class="doc-next"><a class="btn btn-outline" href="{{ $home }}family/">{{ $t['more'] }}</a></div>
</div>
