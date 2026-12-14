<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ManualOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'source' => 'whatsapp',
            'customer' => ['name' => 'سلمى علي', 'phone' => '0101 234 5678', 'governorate' => 'القاهرة', 'address' => '١٢ شارع النصر', 'notes' => 'بتحب الوردي'],
            'items' => [
                ['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1, 'unit_price' => 550],
                ['kind' => 'custom', 'qty' => 1, 'spec' => ['text' => 'بوكيه بألوان الفرح'], 'unit_price' => null],
            ],
            'shipping_fee' => 40, 'discount' => 0,
        ], $over);
    }

    private function existing(array $over = []): Order
    {
        $o = Order::factory()->create(array_merge(['code' => 'FL-0001', 'phone' => '01012345678'], $over));
        $o->items()->create(['kind' => 'product', 'product_id' => null, 'name_snapshot' => 'بوكيه', 'unit_price' => 500, 'qty' => 1]);

        return $o;
    }

    public function test_manual_whatsapp_order_gets_code_and_admin_event(): void
    {
        $this->postJson('/admin/orders', $this->payload())->assertOk()->assertJsonStructure(['redirect']);

        $o = Order::firstOrFail();
        $this->assertSame('FL-'.str_pad((string) $o->id, 4, '0', STR_PAD_LEFT), $o->code); // MariaDB keeps counting after an earlier test is rolled back
        $this->assertSame(OrderSource::Whatsapp, $o->source);
        $this->assertSame(OrderStatus::New, $o->status);
        $this->assertSame('01012345678', $o->phone);
        $this->assertSame('١٢ شارع النصر', $o->address);
        $this->assertSame(40, $o->shipping_fee);
        $this->assertTrue($o->price_pending);
        $this->assertSame([550, null], $o->items()->orderBy('id')->pluck('unit_price')->all());
        $this->assertStringContainsString('بوكيه بألوان الفرح', $o->items()->where('kind', 'custom')->first()->name_snapshot);
        $this->assertSame('بوكيه بألوان الفرح', $o->items()->where('kind', 'custom')->first()->spec['text']);
        $e = OrderEvent::where('order_id', $o->id)->orderBy('id')->first();
        $this->assertSame('اتسجّل من اللوحة', $e->note);
        $this->assertSame($this->admin->id, $e->user_id);
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee('بوكيه بألوان الفرح');
    }

    public function test_plain_post_redirects_to_the_new_order(): void
    {
        $this->post('/admin/orders', $this->payload())->assertRedirect('/admin/orders/'.(Order::firstOrFail()->id));
    }

    public function test_explicit_due_date_wins_otherwise_rule_applies(): void
    {
        $this->postJson('/admin/orders', $this->payload(['due_date' => '2026-12-30']))->assertOk();
        $this->assertSame('2026-12-30', Order::orderBy('id')->first()->due_date->toDateString());

        $this->postJson('/admin/orders', $this->payload())->assertOk();
        $this->assertGreaterThan(now()->toDateString(), Order::orderByDesc('id')->first()->due_date->toDateString());
    }

    public function test_admin_cannot_use_site_sources(): void
    {
        foreach (['site', 'site_custom', 'nonsense', ''] as $src) {
            $this->postJson('/admin/orders', $this->payload(['source' => $src]))->assertStatus(422)->assertJsonValidationErrors('source');
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_validation(): void
    {
        $this->postJson('/admin/orders', $this->payload(['items' => []]))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson('/admin/orders', $this->payload(['customer' => ['name' => 'سلمى', 'phone' => 'abc', 'governorate' => 'القاهرة']]))->assertStatus(422)->assertJsonValidationErrors('customer.phone');
        $this->postJson('/admin/orders', $this->payload(['shipping_fee' => -1]))->assertStatus(422)->assertJsonValidationErrors('shipping_fee');
        $bad = $this->payload();
        $bad['items'][0]['unit_price'] = -5;
        $this->postJson('/admin/orders', $bad)->assertStatus(422)->assertJsonValidationErrors('items.0.unit_price');
        $bad = $this->payload();
        $bad['items'][1]['spec']['text'] = '';
        $this->postJson('/admin/orders', $bad)->assertStatus(422)->assertJsonValidationErrors('items.1.spec.text');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_page_renders_for_admin_only(): void
    {
        $this->get('/admin/orders/create')->assertOk()->assertSee('زوّد بند')->assertSee('واتساب')->assertSee('إنستجرام')->assertDontSee('من الموقع');
        auth()->logout();
        $this->get('/admin/orders/create')->assertRedirect();
    }

    public function test_update_money_fields(): void
    {
        $o = $this->existing();
        $this->patchJson('/admin/orders/'.$o->id, ['shipping_fee' => 60, 'discount' => 20, 'deposit_due' => 300, 'due_date' => '2026-12-30'])->assertOk();

        $o = Order::withMoney()->find($o->id);
        $this->assertSame([60, 20, 300, '2026-12-30'], [$o->shipping_fee, $o->discount, $o->deposit_due, $o->due_date->toDateString()]);
        $this->assertSame(540, $o->total());
    }

    public function test_update_customer_fields_and_rush(): void
    {
        $o = $this->existing();
        $this->patchJson('/admin/orders/'.$o->id, [
            'customer_name' => 'منى حسن', 'phone' => '+20 111 111 1111', 'governorate' => 'الجيزة',
            'address' => 'عنوان جديد', 'rush' => '1', 'notes' => 'ملاحظة',
        ])->assertOk();
        $o->refresh();
        $this->assertSame(['منى حسن', '01111111111', 'الجيزة', 'عنوان جديد', true, 'ملاحظة'], [$o->customer_name, $o->phone, $o->governorate, $o->address, $o->rush, $o->notes]);
        $this->patchJson('/admin/orders/'.$o->id, ['rush' => '0'])->assertOk();
        $this->assertFalse($o->fresh()->rush);
    }

    public function test_update_item_price_reprices(): void
    {
        $o = $this->existing(['price_pending' => true, 'deposit_due' => 0]);
        $item = $o->items()->first();
        $item->update(['unit_price' => null]);
        Setting::current()->update(['deposit_percent' => 50]);

        $this->patchJson("/admin/orders/{$o->id}/items/{$item->id}", ['unit_price' => 800, 'qty' => 1])->assertOk();

        $o->refresh();
        $this->assertFalse($o->price_pending);
        $this->assertSame(400, $o->deposit_due);
        $this->assertSame(800, $item->fresh()->unit_price);
    }

    public function test_update_item_qty_and_clearing_price_marks_pending(): void
    {
        $o = $this->existing();
        $item = $o->items()->first();
        $this->patchJson("/admin/orders/{$o->id}/items/{$item->id}", ['unit_price' => '', 'qty' => 3])->assertOk();
        $this->assertTrue($o->fresh()->price_pending);
        $this->assertSame(3, $item->fresh()->qty);
    }

    public function test_item_of_another_order_is_404(): void
    {
        $a = $this->existing();
        $b = $this->existing(['code' => 'FL-0002']);
        $this->patchJson("/admin/orders/{$a->id}/items/".$b->items()->first()->id, ['qty' => 2])->assertNotFound();
    }

    public function test_update_validation(): void
    {
        $o = $this->existing();
        $this->patchJson('/admin/orders/'.$o->id, ['shipping_fee' => -5])->assertStatus(422)->assertJsonValidationErrors('shipping_fee');
        $this->patchJson('/admin/orders/'.$o->id, ['phone' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->patchJson('/admin/orders/'.$o->id, ['discount' => 5000])->assertStatus(422)->assertJsonValidationErrors('discount');
        $this->assertSame(0, $o->fresh()->discount);
        $item = $o->items()->first();
        $this->patchJson("/admin/orders/{$o->id}/items/{$item->id}", ['qty' => 21])->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->patchJson("/admin/orders/{$o->id}/items/{$item->id}", ['unit_price' => -1])->assertStatus(422)->assertJsonValidationErrors('unit_price');
    }

    public function test_deposit_follows_new_prices_when_not_hand_edited(): void
    {
        Setting::current()->update(['deposit_percent' => 30]);
        $o = $this->existing(['deposit_due' => 150, 'price_pending' => true]); // 500 item -> rule deposit 150
        $custom = $o->items()->create(['kind' => 'custom', 'product_id' => null, 'name_snapshot' => 'مخصوص', 'unit_price' => null, 'qty' => 1]);

        $this->patchJson("/admin/orders/{$o->id}/items/{$custom->id}", ['unit_price' => 1000])->assertOk();

        $this->assertSame(450, $o->fresh()->deposit_due);
        $this->assertDatabaseHas('order_events', ['order_id' => $o->id, 'note' => 'اتحدّث العربون المطلوب من 150 لـ 450 جنيه']);
    }

    public function test_hand_edited_deposit_is_kept_on_reprice(): void
    {
        Setting::current()->update(['deposit_percent' => 30]);
        $o = $this->existing(['deposit_due' => 200]); // not the rule's 150: edited by hand
        $item = $o->items()->first();

        $this->patchJson("/admin/orders/{$o->id}/items/{$item->id}", ['unit_price' => 1000])->assertOk();

        $this->assertSame(200, $o->fresh()->deposit_due);
    }
}
