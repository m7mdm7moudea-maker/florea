<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlaceOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array> $items [kind, product_id|null, qty] */
    private function payload(array $items, array $over = [], array $customer = []): array
    {
        return array_merge([
            'client_ref' => (string) Str::uuid(),
            'customer' => array_merge([
                'name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة',
                'wanted_date' => null, 'notes' => '',
            ], $customer),
            'items' => array_map(fn ($i) => $i[0] === 'custom'
                ? ['kind' => 'custom', 'qty' => $i[2] ?? 1, 'spec' => ['type' => 'bouquets', 'colors' => ['وردي'], 'occ' => 'birthday', 'card' => 'كل سنة وإنتي طيبة']]
                : ['kind' => 'product', 'product_id' => $i[1], 'qty' => $i[2]], $items),
            'website' => '',
        ], $over);
    }

    private function codeFor(Order $o): string
    {
        return 'FL-'.str_pad((string) $o->id, 4, '0', STR_PAD_LEFT);
    }

    public function test_places_order_with_server_prices(): void
    {
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 2]]))
            ->assertCreated()
            ->assertJson(['code' => $this->codeFor(Order::first()), 'items_total' => 1180, 'deposit_due' => 590, 'price_pending' => false]);

        $this->assertDatabaseHas('orders', ['code' => $this->codeFor(Order::first()), 'source' => 'site', 'status' => 'new', 'phone' => '01012345678']);
        $this->assertSame(1, OrderEvent::count());
        $this->assertSame('طلب من الموقع', OrderEvent::first()->note);
    }

    public function test_ignores_client_price_and_source(): void
    {
        $p = $this->payload([['product', 'bouquet-tulip', 1]], ['source' => 'whatsapp']);
        $p['items'][0]['unit_price'] = 1;

        $this->postJson('/api/orders', $p)->assertCreated();

        $this->assertSame(590, OrderItem::first()->unit_price);
        $this->assertSame('site', Order::first()->source->value);
    }

    public function test_custom_only_order_is_price_pending_with_zero_deposit(): void
    {
        $this->postJson('/api/orders', $this->payload([['custom', null, 1]]))
            ->assertCreated()
            ->assertJson(['price_pending' => true, 'deposit_due' => 0, 'items_total' => 0]);

        $this->assertSame('site_custom', Order::first()->source->value);
        $item = OrderItem::first();
        $this->assertNull($item->unit_price);
        $this->assertStringStartsWith('هدية مخصوصة: ', $item->name_snapshot);
    }

    public function test_mixed_order_deposit_from_product_items_only(): void
    {
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1], ['custom', null, 1]]))
            ->assertCreated()
            ->assertJson(['deposit_due' => 295, 'price_pending' => true]);
    }

    public function test_due_date_uses_longest_lead(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        CarbonImmutable::setTestNow('2026-12-11 10:00');

        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1], ['product', 'shawl-ivory', 1]]))
            ->assertCreated()
            ->assertJson(['due_date' => '2026-12-21', 'rush' => false]);
    }

    public function test_custom_item_counts_custom_lead_days(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        CarbonImmutable::setTestNow('2026-12-11 10:00');

        $this->postJson('/api/orders', $this->payload([['custom', null, 1]]))
            ->assertCreated()->assertJson(['due_date' => '2026-12-18']);
    }

    public function test_rush_when_wanted_too_soon(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        CarbonImmutable::setTestNow('2026-12-11 10:00');

        $this->postJson('/api/orders', $this->payload(
            [['product', 'bouquet-tulip', 1], ['product', 'shawl-ivory', 1]], [], ['wanted_date' => '2026-12-12']
        ))->assertCreated()->assertJson(['rush' => true, 'due_date' => '2026-12-21']);
    }

    public function test_rejects_invalid_input(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $ok = [['product', 'bouquet-tulip', 1]];
        $this->postJson('/api/orders', $this->payload($ok, [], ['phone' => '0123']))
            ->assertStatus(422)->assertJsonValidationErrors(['customer.phone']);
        $this->postJson('/api/orders', $this->payload($ok, [], ['governorate' => 'Paris']))
            ->assertStatus(422)->assertJsonValidationErrors(['customer.governorate']);
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 0]]))->assertStatus(422);
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 21]]))->assertStatus(422);
        $this->postJson('/api/orders', $this->payload([['product', 'nope', 1]]))->assertStatus(422);
        Product::find('bouquet-rose')->update(['visible' => false]);
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-rose', 1]]))->assertStatus(422);
        Category::find('shawls')->update(['visible' => false]);
        $this->postJson('/api/orders', $this->payload([['product', 'shawl-ivory', 1]]))->assertStatus(422);
        $this->postJson('/api/orders', $this->payload([]))->assertStatus(422);
        $this->postJson('/api/orders', $this->payload($ok, [], ['wanted_date' => '2099-01-01']))->assertStatus(422);
        $this->postJson('/api/orders', $this->payload($ok, ['client_ref' => 'nope']))->assertStatus(422);
        $bad = $this->payload([['custom', null, 1]]);
        unset($bad['items'][0]['spec']['type']);
        $this->postJson('/api/orders', $bad)->assertStatus(422);

        $this->assertSame(0, Order::count());
    }

    public function test_malformed_product_id_is_422_not_500(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach ([['x'], ['a' => 1], 5, true] as $bad) {
            $p = $this->payload([['product', 'bouquet-tulip', 1]]);
            $p['items'][0]['product_id'] = $bad;
            $this->postJson('/api/orders', $p)->assertStatus(422);
        }
        $this->assertSame(0, Order::count());
    }

    public function test_product_without_images_cannot_be_ordered(): void
    {
        Product::find('bouquet-tulip')->update(['images' => []]);

        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]]))->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_honeypot_blocks(): void
    {
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]], ['website' => 'x']))->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_same_client_ref_returns_same_order(): void
    {
        $p = $this->payload([['product', 'bouquet-tulip', 1]]);

        $first = $this->postJson('/api/orders', $p)->assertCreated();
        $second = $this->postJson('/api/orders', $p)->assertOk();

        $this->assertSame($first->json('code'), $second->json('code'));
        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderItem::count());
    }

    public function test_codes_are_sequential(): void
    {
        $a = $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]]))->json('code');
        $b = $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]]))->json('code');

        // MariaDB keeps AUTO_INCREMENT across rolled-back test transactions, so compare to the row ids.
        [$first, $second] = Order::orderBy('id')->get()->all();
        $this->assertSame($this->codeFor($first), $a);
        $this->assertSame($this->codeFor($second), $b);
        $this->assertSame($first->id + 1, $second->id);
        $this->assertMatchesRegularExpression('/^FL-\d{4,}$/', $a);
    }

    public function test_orders_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]]))->assertCreated();
        }
        $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]]))->assertStatus(429);
    }

    public function test_order_photo_token_is_validated(): void
    {
        Storage::fake('local');
        $good = 'pending/'.Str::random(40).'.jpg';
        Storage::disk('local')->put('order-photos/'.$good, 'x');

        $bad = $this->payload([['product', 'bouquet-tulip', 1]]);
        $bad['items'][0]['photo'] = '../../.env';
        $this->postJson('/api/orders', $bad)->assertCreated();
        $this->assertNull(OrderItem::first()->photo_path);
        $this->assertSame(2, OrderEvent::count());
        $this->assertStringContainsString('صورة البرواز ماوصلتش', OrderEvent::orderByDesc('id')->first()->note);

        $ok = $this->payload([['product', 'bouquet-tulip', 1]]);
        $ok['items'][0]['photo'] = $good;
        $this->postJson('/api/orders', $ok)->assertCreated();
        $this->assertSame($good, OrderItem::orderByDesc('id')->first()->photo_path);

        $missing = $this->payload([['product', 'bouquet-tulip', 1]]);
        $missing['items'][0]['photo'] = 'pending/'.Str::random(40).'.png';
        $this->postJson('/api/orders', $missing)->assertCreated();
        $this->assertNull(OrderItem::orderByDesc('id')->first()->photo_path);
    }

    public function test_the_place_on_google_maps_is_kept_and_anything_else_is_dropped_without_losing_the_order(): void
    {
        $send = fn (mixed $map) => $this->postJson('/api/orders', $this->payload([['product', 'bouquet-tulip', 1]], [], ['map_url' => $map]))->assertCreated();

        $send('https://maps.app.goo.gl/AbC123');
        $this->assertSame('https://maps.app.goo.gl/AbC123', Order::latest('id')->first()->map_url);
        foreach (['https://evil.example/maps', ['x'], null] as $bad) {
            $send($bad);
            $this->assertNull(Order::latest('id')->first()->map_url);
        }
    }
}
