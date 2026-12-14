{{-- «محتاج منك» at the top of «النهارده». $shown, $snoozed: App\Services\Attention::now(). On a phone the first four, then «اعرض الباقي» (admin.js). --}}
@php use App\Services\Attention; use App\Support\Fmt; @endphp
@if ($shown === [] && ! $snoozed)
<p class="needs-none" role="status"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>كله تمام، مفيش حاجة ناقصة</p>
@else
<section class="card card--plain needs" aria-labelledby="h-needs">
  <h2 id="h-needs">محتاج منك</h2>
  @if ($shown === [])<p class="muted">مفيش حاجة مستعجلة.</p>@endif
  <ul class="plain" data-needs>
    @foreach ($shown as $a)
      <li class="need need--{{ $a['level'] }}">
        <div><strong>{{ Fmt::digits($a['title']) }}</strong><p>{{ Fmt::digits($a['why']) }}</p></div>
        <div class="need__acts">
          <a class="btn btn--sm {{ $a['level'] === Attention::URGENT ? 'btn--primary' : '' }}" href="{{ $a['url'] }}">{{ $a['button'] }}</a>
          @if ($a['level'] === Attention::MISSING)
            <form method="post" action="{{ url('/admin/alerts/'.$a['key'].'/snooze') }}">@csrf<button type="submit" class="linkish" aria-label="أجّل «{{ $a['title'] }}» أسبوع">أجّله أسبوع</button></form>
          @endif
        </div>
      </li>
    @endforeach
  </ul>
  @if (count($shown) > 4)<button type="button" class="btn btn--sm btn--block needs__more" data-needs-more>اعرض الباقي ({{ Fmt::num(count($shown) - 4) }})</button>@endif
  @if ($snoozed)
    <form method="post" action="{{ url('/admin/alerts/show-all') }}" class="needs__later">@csrf<span class="muted">{{ $snoozed === 1 ? 'فيه تنبيه متأجّل.' : ($snoozed === 2 ? 'فيه تنبيهين متأجّلين.' : 'فيه '.Fmt::num($snoozed).' تنبيهات متأجّلة.') }}</span><button type="submit" class="linkish">{{ $snoozed === 1 ? 'رجّعه' : 'رجّعهم' }}</button></form>
  @endif
</section>
@endif
