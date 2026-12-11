<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_smoke_site_order_to_admin_to_tracking(): void
    {
        Artisan::call('florea:import-catalog');
        $phone = '01012345678';
        $payload = [
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى علي', 'phone' => $phone, 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 2, 'colors' => 'وردي']],
        ];

        $res = $this->postJson('/api/orders', $payload)->assertCreated();
        $code = $res->json('code');
        $deposit = $res->json('deposit_due');
        $this->assertMatchesRegularExpression('/^FL-\d{4}$/', $code);

        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/orders')->assertOk()->assertSee($code);
        $id = Order::where('code', $code)->value('id');

        $this->post("/admin/orders/{$id}/payments", ['amount' => $deposit, 'kind' => 'deposit', 'method' => 'فودافون كاش'])->assertRedirect();
        $this->post("/admin/orders/{$id}/status", ['status' => 'in_progress'])->assertRedirect();

        $this->postJson('/api/track', ['code' => $code, 'phone' => $phone])
            ->assertOk()
            ->assertJsonPath('status', 'in_progress')
            ->assertJsonCount(3, 'events');

        // the same click retried registers nothing new
        $this->postJson('/api/orders', $payload)->assertOk()->assertJsonPath('code', $code);
        $this->assertSame(1, Order::count());
    }
}
