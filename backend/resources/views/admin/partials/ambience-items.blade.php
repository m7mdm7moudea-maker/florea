@foreach ($types as $type => $title)
  <div class="card">
    <h2 style="margin-bottom:4px">{{ $title }}</h2>
    <p class="hint muted" style="margin-bottom:12px">{{ $type === 'season' ? 'اختار شكل كل فصل، أو اقفل اللي مش عايزه.' : 'المناسبة بتاخد مكان الفصل في أيامها. مواعيد رمضان والأعياد بالحساب، وممكن تفرق يوم عن الرؤية.' }}</p>
    <div class="amb">
      @foreach (array_filter($items, fn ($i) => $i['type'] === $type) as $i)
        <div class="amb-row">
          <label for="look-{{ $i['key'] }}"><strong>{{ $i['name'] }}</strong><small class="muted">{{ $i['when'] }}</small></label>
          <select id="look-{{ $i['key'] }}" name="looks[{{ $i['key'] }}]">
            @foreach ($i['looks'] as $l)<option value="{{ $l['key'] }}" @selected($s['looks'][$i['key']] === $l['key'])>{{ $l['name'] }}</option>@endforeach
            <option value="off" @selected($s['looks'][$i['key']] === 'off')>مقفول</option>
          </select>
          <a class="btn btn--sm" data-try="{{ $i['key'] }}" href="{{ $storeUrl }}/" target="_blank" rel="noopener" aria-label="عاين {{ $i['name'] }}">عاين</a>
        </div>
      @endforeach
    </div>
  </div>
@endforeach
