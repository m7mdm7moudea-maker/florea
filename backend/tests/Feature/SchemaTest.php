<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_money_is_computed_not_stored(): void
    {
        $product = Product::factory()->create(['id' => 'bouquet-tulip', 'price' => 590]);
        $order = Order::factory()->create(['shipping_fee' => 60, 'discount' => 20]);
        $order->items()->create(['kind' => 'product', 'product_id' => $product->id, 'name_snapshot' => 'x', 'unit_price' => 590, 'qty' => 2]);
        $order->items()->create(['kind' => 'custom', 'name_snapshot' => 'custom', 'unit_price' => null, 'qty' => 1]);
        $order->payments()->create(['amount' => 300, 'kind' => 'deposit', 'method' => 'cash', 'paid_at' => '2026-12-12']);
        $order->payments()->create(['amount' => 50, 'kind' => 'refund', 'method' => 'cash', 'paid_at' => '2026-12-12']);

        $o = Order::withMoney()->find($order->id);

        $this->assertSame(1180, (int) $o->items_total);
        $this->assertSame(1220, $o->total());
        $this->assertSame(250, (int) $o->paid);
        $this->assertSame(970, $o->balance());
    }

    public function test_order_money_with_no_items_or_payments_is_zero(): void
    {
        $order = Order::factory()->create(['shipping_fee' => 0, 'discount' => 0]);
        $o = Order::withMoney()->find($order->id);

        $this->assertSame(0, $o->total());
        $this->assertSame(0, $o->balance());
    }

    public function test_soft_deleted_product_still_resolves_from_order_item(): void
    {
        $product = Product::factory()->create(['id' => 'bouquet-tulip']);
        $order = Order::factory()->create();
        $item = $order->items()->create(['kind' => 'product', 'product_id' => $product->id, 'name_snapshot' => 'x', 'unit_price' => 100, 'qty' => 1]);
        $product->delete();

        $this->assertSame('bouquet-tulip', $item->product()->withTrashed()->first()->id);
        $this->assertNull(OrderItem::find($item->id)->product);
    }

    public function test_product_image_urls(): void
    {
        $product = Product::factory()->make(['images' => ['assets/img/products/a-800.webp', 'https://x/storage/b-800.webp']]);
        $base = config('florea.store_url');

        $this->assertSame([$base.'/assets/img/products/a-800.webp', 'https://x/storage/b-800.webp'], $product->imageUrls());
    }

    public function test_settings_current_returns_the_single_row(): void
    {
        $a = Setting::current();
        $b = Setting::current();

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Setting::count());
        $this->assertIsArray($a->governorates);
    }

    public function test_category_id_is_a_string_slug_and_cascade_deletes_items(): void
    {
        $cat = Category::factory()->create(['id' => 'tulips']);
        $this->assertSame('tulips', Product::factory()->create(['category_id' => $cat->id])->category_id);

        $order = Order::factory()->create();
        $order->items()->create(['kind' => 'custom', 'name_snapshot' => 'c', 'qty' => 1]);
        $order->delete();
        $this->assertSame(0, OrderItem::count());
        $this->assertSame(0, Payment::count());
    }
}
