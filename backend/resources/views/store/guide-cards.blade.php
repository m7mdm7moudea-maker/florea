<div class="grid col-grid" data-ids="{{ implode(',', array_column($products, 'id')) }}">
@foreach ($products as $p)
@include('store.card', ['p' => $p, 'first' => false])
@endforeach
</div>
