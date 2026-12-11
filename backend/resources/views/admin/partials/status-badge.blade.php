@php
    $s = $status instanceof \App\Enums\OrderStatus ? $status : \App\Enums\OrderStatus::tryFrom((string) $status);
@endphp
<span class="badge badge--{{ $s?->tone() ?? 'muted' }}">{{ $s?->label() ?? $status }}</span>
