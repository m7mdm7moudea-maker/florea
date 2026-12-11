<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderRepricer;
use App\Services\OrderStatusChanger;
use App\Services\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $over = []): Order
    {
        return Order::factory()->create(array_merge(['deposit_due' => 295], $over));
    }

    private function pay(Order $o, int $amount, string $kind = 'deposit', ?User $by = null): void
    {
        app(PaymentRecorder::class)->record($o, ['amount' => $amount, 'kind' => $kind, 'method' => 'instapay'], $by ?? User::factory()->create());
    }

    public function test_full_deposit_auto_advances_with_event(): void
    {
        $o = $this->order();
        $this->pay($o, 300);

        $this->assertSame(OrderStatus::DepositPaid, $o->fresh()->status);
        $last = OrderEvent::orderByDesc('id')->first();
        $this->assertSame('اتدفع العربون', $last->note);
        $this->assertNull($last->user_id);
        $this->assertSame(OrderStatus::DepositPaid, $last->status);
    }

    public function test_partial_payments_advance_on_reaching_deposit(): void
    {
        $o = $this->order();
        $this->pay($o, 100);
        $this->assertSame(OrderStatus::New, $o->fresh()->status);
        $this->pay($o, 200);
        $this->assertSame(OrderStatus::DepositPaid, $o->fresh()->status);
    }

    public function test_zero_deposit_never_auto_advances(): void
    {
        $o = $this->order(['deposit_due' => 0, 'price_pending' => true]);
        $this->pay($o, 500);

        $this->assertSame(OrderStatus::New, $o->fresh()->status);
        $this->assertSame(0, OrderEvent::count());
    }

    public function test_auto_advance_only_from_new(): void
    {
        $o = $this->order(['status' => OrderStatus::InProgress]);
        $this->pay($o, 300);

        $this->assertSame(OrderStatus::InProgress, $o->fresh()->status);
        $this->assertSame(0, OrderEvent::count());
    }

    public function test_refund_does_not_change_status(): void
    {
        $o = $this->order(['status' => OrderStatus::DepositPaid]);
        $this->pay($o, 300);
        $this->pay($o, 300, 'refund');

        $this->assertSame(OrderStatus::DepositPaid, $o->fresh()->status);
        $this->assertSame(0, (int) Order::withMoney()->find($o->id)->paid);
    }

    public function test_refund_cannot_exceed_paid(): void
    {
        $o = $this->order(['deposit_due' => 100]);
        $this->pay($o, 200);

        try {
            $this->pay($o, 201, 'refund');
            $this->fail('refund above paid should be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
            $this->assertStringContainsString('الاسترجاع', $e->errors()['amount'][0]);
        }
        $this->assertSame(1, $o->payments()->count());
        $this->pay($o, 200, 'refund');
        $this->assertSame(0, (int) Order::withMoney()->find($o->id)->paid);
        $this->expectException(ValidationException::class);
        $this->pay($o, 1, 'refund');
    }

    public function test_refund_with_nothing_paid_is_rejected(): void
    {
        $o = $this->order(['deposit_due' => 100]);
        $this->expectException(ValidationException::class);
        $this->pay($o, 500, 'refund');
    }

    public function test_payment_amount_is_bounded_and_stored_with_user(): void
    {
        $o = $this->order();
        $admin = User::factory()->create();
        foreach ([0, -5, 1000001] as $bad) {
            try {
                $this->pay($o, $bad);
                $this->fail('amount '.$bad.' should be rejected');
            } catch (ValidationException) {
            }
        }
        $this->pay($o, 1000000, 'balance', $admin);
        $this->assertSame(1, $o->payments()->count());
        $this->assertSame($admin->id, $o->payments()->first()->user_id);
    }

    public function test_overpaid_balance_is_visible_as_negative(): void
    {
        $o = $this->order(['deposit_due' => 0]);
        $o->items()->create(['kind' => 'product', 'name_snapshot' => 'x', 'unit_price' => 100, 'qty' => 1]);
        $this->pay($o, 150, 'balance');

        $o = Order::withMoney()->find($o->id);
        $this->assertSame(-50, $o->balance());
        $this->assertSame(50, $o->overpaid());
    }

    public function test_status_change_logs_event_and_allows_going_back(): void
    {
        $admin = User::factory()->create();
        $o = $this->order(['status' => OrderStatus::Ready]);
        $changer = app(OrderStatusChanger::class);

        $changer->change($o, OrderStatus::Shipped, $admin);
        $changer->change($o, OrderStatus::InProgress, $admin, 'رجعناه');

        $this->assertSame(2, OrderEvent::count());
        $last = OrderEvent::orderByDesc('id')->first();
        $this->assertSame(OrderStatus::InProgress, $last->status);
        $this->assertSame($admin->id, $last->user_id);
        $this->assertSame('رجعناه', $last->note);
        $this->assertSame(OrderStatus::InProgress, $o->fresh()->status);
    }

    public function test_same_status_is_noop(): void
    {
        $o = $this->order(['status' => OrderStatus::Ready]);
        app(OrderStatusChanger::class)->change($o, OrderStatus::Ready, User::factory()->create());

        $this->assertSame(0, OrderEvent::count());
    }

    public function test_repricing_custom_item_clears_pending_and_sets_deposit(): void
    {
        Setting::current()->update(['deposit_percent' => 50]);
        $o = $this->order(['deposit_due' => 0, 'price_pending' => true]);
        $item = $o->items()->create(['kind' => 'custom', 'name_snapshot' => 'هدية مخصوصة', 'unit_price' => null, 'qty' => 1]);

        $item->update(['unit_price' => 800]);
        app(OrderRepricer::class)->sync($o);

        $o = $o->fresh();
        $this->assertFalse($o->price_pending);
        $this->assertSame(400, $o->deposit_due);
    }

    public function test_repricing_keeps_admin_edited_deposit(): void
    {
        $o = $this->order(['deposit_due' => 300, 'price_pending' => true]);
        $item = $o->items()->create(['kind' => 'custom', 'name_snapshot' => 'x', 'unit_price' => null, 'qty' => 1]);
        $item->update(['unit_price' => 800]);

        app(OrderRepricer::class)->sync($o);

        $this->assertSame(300, $o->fresh()->deposit_due);
        $this->assertFalse($o->fresh()->price_pending);
    }

    public function test_repricing_still_pending_when_another_item_has_no_price(): void
    {
        $o = $this->order(['deposit_due' => 0, 'price_pending' => false]);
        $o->items()->create(['kind' => 'custom', 'name_snapshot' => 'x', 'unit_price' => null, 'qty' => 1]);
        $o->items()->create(['kind' => 'product', 'name_snapshot' => 'y', 'unit_price' => 100, 'qty' => 1]);

        app(OrderRepricer::class)->sync($o);

        $this->assertTrue($o->fresh()->price_pending);
        $this->assertSame(0, $o->fresh()->deposit_due);
    }

    public function test_repricing_rejects_discount_above_total(): void
    {
        $o = $this->order(['deposit_due' => 0, 'discount' => 500, 'shipping_fee' => 50]);
        $o->items()->create(['kind' => 'product', 'name_snapshot' => 'y', 'unit_price' => 100, 'qty' => 1]);

        $this->expectException(ValidationException::class);
        app(OrderRepricer::class)->sync($o);
    }
}
