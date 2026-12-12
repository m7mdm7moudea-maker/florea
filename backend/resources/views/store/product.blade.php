{{-- Same markup and Arabic text as renderProduct() in assets/js/product.js, which takes over once the page loads. --}}
@php
    use App\Services\StorePages;
    $many = count($p['images']) > 1;
    $small = fn ($src) => preg_replace('/-800\.webp$/', '-400.webp', $src);
    $category = $categories[$p['cat']]['ar'];
@endphp
<nav class="crumbs" aria-label="مسار الصفحة"><ol>
<li><a href="index.html#shop">المتجر</a></li>
<li><a href="index.html?cat={{ $p['cat'] }}#shop">{{ $category }}</a></li>
<li aria-current="page">{{ $p['ar'] }}</li></ol></nav>
<div class="pdp">
<div class="pdp-gallery"><div class="g-main"><div class="g-track">
@foreach ($p['images'] as $i => $src)
<div class="g-slide"><img src="{{ $src }}" alt="{{ $p['ar'].($i ? ' · '.($i + 1) : '') }}" {!! $i ? 'loading="lazy"' : 'fetchpriority="high"' !!} width="800" height="1000"></div>
@endforeach
</div>
@if ($p['best'])<span class="badge">الأكثر طلباً</span>@endif
</div>
@if ($many)
<ul class="g-thumbs" aria-hidden="true">
@foreach ($p['images'] as $i => $src)
<li><button type="button" tabindex="-1" aria-current="{{ $i === 0 ? 'true' : 'false' }}"><img src="{{ $small($src) }}" alt="" loading="lazy" width="120" height="150"></button></li>
@endforeach
</ul>
@endif
</div>
<div class="pdp-info">
<p class="eyebrow dark">{{ $category }}</p>
<div class="pdp-title"><h1>{{ $p['ar'] }}</h1></div>
<p class="price pdp-price">{!! StorePages::money($p['price']) !!}@if ($p['old'])<s>{!! StorePages::money($p['old']) !!}</s>@endif</p>
<p class="muted pdp-desc">{{ $p['dAr'] }}</p>
<div class="faq-list pdp-acc">
<details open><summary>الطلب والعربون<i></i></summary><div class="faq-a"><ul class="pdp-notes"><li>معمولة بالإيد مخصوص ليك</li><li>عربون {{ App\Support\Fmt::num($deposit) }}٪ لتأكيد الطلب والباقي عند الاستلام</li></ul></div></details>
<details><summary>الشحن ومدة التنفيذ<i></i></summary><div class="faq-a"><p>مصاريف الشحن بتتحدد حسب المحافظة اللي بتختارها وقت الطلب، وبنأكد باقي التفاصيل معاك على واتساب.</p><p>المدة بتختلف حسب القطعة، وبنأكدهالك بالظبط وقت الطلب. لو عندك ميعاد قريب قولنا الأول.</p></div></details>
<details><summary>العناية بالقطعة<i></i></summary><div class="faq-a"><p>للحفاظ على القطعة، خليها بعيد عن المية والشمس المباشرة.</p></div></details>
</div>
</div>
</div>
