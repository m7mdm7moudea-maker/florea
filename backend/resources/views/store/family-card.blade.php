{{-- A product of a sister shop. Same marks as cardHTML() in assets/js/family.js. $shop, $p (FamilyShape::product), $where: campaign|bundle, $label: the button's text --}}
@php
    $url = $p['url'][$lang].(str_contains($p['url'][$lang], '?') ? '&' : '?')."utm_source=family&utm_medium={$where}&utm_campaign=".\App\Services\Family\FamilyShops::me();
    $go = str_replace(':shop', $names[$shop][$lang], $label);
    $qty ??= 1;
    $ok ??= true;
@endphp
<article class="card fam-card"><div class="card-media"><div class="card-img"><img src="{{ $p['image'] }}" alt="{{ $p['title'][$lang] }}" loading="lazy" width="800" height="1000" referrerpolicy="no-referrer"></div><span class="badge fam-badge">{{ $t['mark'] }}</span></div>
<div class="card-body"><span class="card-cat">{{ str_replace(':shop', $names[$shop][$lang], $t['sister']) }}</span><h3>{{ $p['title'][$lang] }}@if ($qty > 1) <bdi>× {{ $lang === 'ar' ? \App\Support\Fmt::num($qty) : $qty }}</bdi>@endif</h3><div class="card-buy">@if ($ok)@include('store.family-price')@else<span class="price pending">{{ $t['gone'] }}</span>@endif</div>
@if ($ok)<a class="btn btn-outline fam-go" href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $go }}: {{ $p['title'][$lang] }} ({{ $t['new_tab'] }})">{{ $go }}</a>@endif</div></article>
