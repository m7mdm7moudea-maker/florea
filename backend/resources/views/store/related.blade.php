@php
    use App\Services\StorePages;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
@endphp
<section class="section related-sec scallop-up" id="related"{!! $related ? '' : ' hidden' !!}>
    <div class="wrap">
      <div class="sec-head"><p class="eyebrow dark" id="rel-eyebrow">كمّل التسوق</p><h2 id="rel-title">قد يعجبك كمان</h2></div>
      <div class="grid rel-grid" id="rel-grid">
@foreach ($related as $r)
        <article class="card"><div class="card-media"><a class="card-img" href="products/{{ $r['id'] }}.html" tabindex="-1" aria-hidden="true"><img src="{{ $small($r['images'][0]) }}" alt="" loading="lazy" width="800" height="1000"></a></div>
          <div class="card-body"><span class="card-cat">{{ $categories[$r['cat']]['ar'] }}</span><h3><a href="products/{{ $r['id'] }}.html">{{ $r['ar'] }}</a></h3><div class="card-buy"><span class="price">{!! StorePages::money($r['price']) !!}</span></div></div></article>
@endforeach
      </div>
    </div>
  </section>
