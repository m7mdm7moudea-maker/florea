@php
    // Plain bars, oldest on the right like the Arabic text around them. Only digits inside: mPDF does not join Arabic letters in an SVG.
    $n = count($points);
    $w = 1000; $h = 210; $base = 180; $left = 64; $slot = ($w - $left) / $n; $bar = min(46, $slot * 0.66);
    $top = max(1, max(array_column($points, 'value')));
    $mag = 10 ** floor(log10($top)); $nice = 10 * $mag;
    foreach ([1, 2, 2.5, 4, 5, 10] as $step) { if ($step * $mag >= $top) { $nice = $step * $mag; break; } }
    $every = (int) max(1, ceil($n / 16));
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="100%" viewBox="0 0 {{ $w }} {{ $h }}">
@foreach ([0, 0.5, 1] as $g)
<line x1="{{ $left }}" y1="{{ $base - $g * 160 }}" x2="{{ $w }}" y2="{{ $base - $g * 160 }}" stroke="{{ $brand->color('line') }}" stroke-width="1"/>
<text x="{{ $left - 8 }}" y="{{ $base - $g * 160 + 5 }}" font-size="15" text-anchor="end" fill="{{ $brand->color('muted') }}" font-family="naskh">{{ number_format($nice * $g) }}</text>
@endforeach
@foreach ($points as $i => $p)
@php($x = $w - ($i + 0.5) * $slot)
@php($bh = max(0, $p['value']) / $nice * 160)
@if ($bh > 0)<rect x="{{ round($x - $bar / 2, 1) }}" y="{{ round($base - $bh, 1) }}" width="{{ round($bar, 1) }}" height="{{ round($bh, 1) }}" fill="{{ $brand->color('chart') }}"/>@endif
@if ($i % $every === 0)<text x="{{ round($x, 1) }}" y="{{ $base + 20 }}" font-size="14" text-anchor="middle" fill="{{ $brand->color('muted') }}" font-family="naskh">{{ $p['label'] }}</text>@endif
@endforeach
</svg>
