<div class="empty">
  <div class="thread" aria-hidden="true"></div>
  <p>{{ $text }}</p>
  @isset($cta)<a class="btn btn--primary" href="{{ $href ?? '#' }}">{{ $cta }}</a>@endisset
</div>
