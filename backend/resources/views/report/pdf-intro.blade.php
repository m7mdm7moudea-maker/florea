@php
    $columns = \App\Reports\Kit\Column::class;
    $show = fn (array $f) => ($f['type'] ?? $columns::TEXT) === $columns::MONEY ? $brand->money($f['value']) : $brand->format($f['value'], $f['type'] ?? $columns::TEXT);
    $perRow = count($report->figures) % 3 === 0 ? 3 : 4;
@endphp
@if ($report->filters !== [])
<div class="filters"><b>{{ $brand->label('filters') }}:</b>
@foreach ($report->filters as [$label, $value]) {{ $label }}: <b>{{ $value }}</b>@if (! $loop->last) &nbsp;·&nbsp; @endif @endforeach
</div>
@endif
@if ($report->figures !== [])
<table class="figures" autosize="0">
@foreach (array_chunk($report->figures, $perRow) as $row)
<tr>
@foreach ($row as $f)
<td width="{{ 100 / $perRow }}%"><div class="label">{{ $f['label'] }}</div><div class="num-big {{ $f['tone'] ?? '' }}">{{ $show($f) }}</div>@if ($f['hint'] ?? null)<div style="font-size: 3pt;">&nbsp;</div><div class="hint">{{ $f['hint'] }}</div>@endif</td>
@endforeach
@for ($i = count($row); $i < $perRow; $i++)<td class="blank" width="{{ 100 / $perRow }}%"></td>@endfor
</tr>
@endforeach
</table>
@endif
@if ($report->chart !== null && count($report->chart['points']) > 1 && max(array_column($report->chart['points'], 'value')) > 0)
<div class="chart"><h2>{{ $report->chart['title'] }}</h2>@include('report.pdf-chart', ['points' => $report->chart['points']])</div>
@endif
