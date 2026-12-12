@extends('admin.layout')
@section('title', 'المنتجات')
@section('content')
<div class="page-head">
  <div><h1>المنتجات</h1><p class="lede">{{ $products->count() }} منتج{{ $cat !== '' ? ' في الفئة دي' : '' }}</p></div>
  <div class="actions"><a class="btn btn--primary" href="{{ url('/admin/products/create'.($cat !== '' ? '?cat='.urlencode($cat) : '')) }}">+ زوّد منتج</a></div>
</div>

<nav class="chips" aria-label="الفئات">
  <a class="chip" href="{{ url('/admin/products') }}" @if ($cat === '') aria-current="true" @endif>الكل</a>
  @foreach ($categories as $c)
    <a class="chip" href="{{ url('/admin/products?cat='.urlencode($c->id)) }}" @if ($cat === $c->id) aria-current="true" @endif>{{ $c->name_ar }}@unless ($c->visible) (مخفية)@endunless</a>
  @endforeach
</nav>

@if ($products->isEmpty())
  @include('admin.partials.empty-state', ['text' => 'لسه مفيش منتجات هنا. ابدأ بأول واحد.', 'cta' => 'زوّد منتج', 'href' => url('/admin/products/create'.($cat !== '' ? '?cat='.urlencode($cat) : ''))])
@else
<div class="pgrid">
@foreach ($products as $p)
  @php $imgs = $p->imageUrls(); @endphp
  <article class="pcard" data-id="{{ $p->id }}" data-hidden="{{ $p->visible ? 'false' : 'true' }}">
    <a class="ph" href="{{ url('/admin/products/'.$p->id.'/edit') }}" aria-label="تعديل {{ $p->name_ar }}">
      @if ($imgs)<img src="{{ $imgs[0] }}" alt="" loading="lazy" width="104" height="130">@else<span>بلا صورة</span>@endif
    </a>
    <div>
      <h3><a href="{{ url('/admin/products/'.$p->id.'/edit') }}" style="text-decoration:none;color:inherit">{{ $p->name_ar }}</a></h3>
      <div class="meta"><span class="price"><bdi>{{ number_format($p->price) }}</bdi> جنيه</span>@if ($p->old_price)<span class="price-old"><bdi>{{ number_format($p->old_price) }}</bdi></span>@endif</div>
      <div class="meta" style="margin-top:6px">
        <span class="badge {{ $p->visible ? 'badge--success' : 'badge--muted' }}" data-state="visible">{{ $p->visible ? 'ظاهر' : 'مخفي' }}</span>
        @if ($p->best)<span class="badge badge--cream" data-state="best">الأكثر طلبًا</span>@endif
        @if ($p->is_new)<span class="badge badge--cream" data-state="is_new">جديد</span>@endif
        @unless ($imgs)<span class="badge badge--error">من غير صورة</span>@endunless
        <span>{{ $p->category?->name_ar }}</span>
      </div>
    </div>
    <div class="acts">
      <button type="button" class="btn btn--sm" data-toggle="visible" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->visible ? 'اخفيه' : 'اظهره' }}</button>
      <button type="button" class="btn btn--sm" data-toggle="best" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->best ? 'شيله من الأكثر طلبًا' : 'خليه الأكثر طلبًا' }}</button>
      <button type="button" class="btn btn--sm" data-toggle="is_new" data-url="{{ url('/admin/products/'.$p->id.'/toggle') }}">{{ $p->is_new ? 'شيله من وصل جديد' : 'حطه في وصل جديد' }}</button>
      <a class="btn btn--sm" href="{{ url('/admin/products/'.$p->id.'/edit') }}">تعديل</a>
    </div>
  </article>
@endforeach
</div>
@endif
@endsection
@push('scripts')
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-toggle]');
  if (!b || !window.FA) return;
  var card = b.closest('.pcard');
  b.disabled = true;
  FA.request(b.dataset.url, { body: { field: b.dataset.toggle } }).then(function (r) {
    if (r.status === 401 || r.status === 419) { location.href = '/admin/login?next=' + encodeURIComponent(location.pathname + location.search); return; }
    if (!r.ok) {
      var m = r.data && r.data.message;
      FA.toast(r.status < 500 && m ? m : 'ماقدرناش نحفظ، النت ممكن يكون فصل', 'error');
      return;
    }
    var d = r.data;
    card.dataset.hidden = d.visible ? 'false' : 'true';
    var v = card.querySelector('[data-state="visible"]');
    v.textContent = d.visible ? 'ظاهر' : 'مخفي';
    v.className = 'badge ' + (d.visible ? 'badge--success' : 'badge--muted');
    card.querySelector('[data-toggle="visible"]').textContent = d.visible ? 'اخفيه' : 'اظهره';
    card.querySelector('[data-toggle="best"]').textContent = d.best ? 'شيله من الأكثر طلبًا' : 'خليه الأكثر طلبًا';
    var bb = card.querySelector('[data-state="best"]');
    if (d.best && !bb) {
      bb = document.createElement('span'); bb.className = 'badge badge--cream'; bb.dataset.state = 'best'; bb.textContent = 'الأكثر طلبًا';
      v.after(bb);
    } else if (!d.best && bb) bb.remove();
    card.querySelector('[data-toggle="is_new"]').textContent = d.is_new ? 'شيله من وصل جديد' : 'حطه في وصل جديد';
    var nb = card.querySelector('[data-state="is_new"]');
    if (d.is_new && !nb) {
      nb = document.createElement('span'); nb.className = 'badge badge--cream'; nb.dataset.state = 'is_new'; nb.textContent = 'جديد';
      (card.querySelector('[data-state="best"]') || v).after(nb);
    } else if (!d.is_new && nb) nb.remove();
    FA.toast(b.dataset.toggle === 'is_new' ? (d.is_new ? 'اتحط في «وصل جديد»' : 'اتشال من «وصل جديد»') : b.dataset.toggle === 'visible' ? (d.visible ? 'المنتج ظاهر دلوقتي' : 'المنتج اتخفى') : (d.best ? 'اتحط في الأكثر طلبًا' : 'اتشال من الأكثر طلبًا'));
  }).catch(function () { FA.toast('ماقدرناش نحفظ، النت ممكن يكون فصل', 'error'); })
    .then(function () { b.disabled = false; });
});
</script>
@endpush
