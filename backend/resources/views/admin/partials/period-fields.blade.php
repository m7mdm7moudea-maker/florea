{{-- The period of a report (App\Reports\Period $period): chips, and two dates that show with «من – إلى» (admin/report.js). $all: «كل الفترات» too. --}}
<div class="periods {{ ($all ?? false) ? 'periods--all' : '' }}" role="radiogroup" aria-label="الفترة" data-periods>
  @foreach (\App\Reports\Period::choices($all ?? false) as $key => $label)
    <label class="opt"><input type="radio" name="period" value="{{ $key }}" @checked($period->key === $key)><span>{{ $label }}</span></label>
  @endforeach
</div>
<div class="row row--dates" data-period-dates @if ($period->key !== 'custom') hidden @endif>
  <div class="field"><label for="r-from">من يوم</label><input type="date" id="r-from" name="from" value="{{ $period->from->toDateString() }}" max="{{ now()->toDateString() }}" @disabled($period->key !== 'custom')></div>
  <div class="field"><label for="r-to">لحد يوم</label><input type="date" id="r-to" name="to" value="{{ $period->to->toDateString() }}" @disabled($period->key !== 'custom')></div>
</div>
