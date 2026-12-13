<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/** «طلباتي»: an account sees the orders it placed or proved with their code, never someone else's. */
class AccountOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    private function token(string $phone, string $name = 'سلمى علي'): string
    {
        return $this->postJson('/api/account/register', ['name' => $name, 'phone' => $phone, 'password' => 'ward-1234'], ['REMOTE_ADDR' => '10.9.'.random_int(0, 255).'.1'])
            ->assertCreated()->json('token');
    }

    private function place(?string $token, string $phone = '01012345678'): string
    {
        $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];

        return $this->postJson('/api/orders', [
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى علي', 'phone' => $phone, 'governorate' => 'القاهرة', 'notes' => 'ملاحظة خاصة'],
            'items' => [['kind' => 'product', 'product_id' => 'bouquet-tulip', 'qty' => 1]],
            'website' => '',
        ], $headers)->assertCreated()->json('code');
    }

    private function mine(string $token): array
    {
        return $this->getJson('/api/account/orders', ['Authorization' => 'Bearer '.$token])->assertOk()->json('orders');
    }

    public function test_orders_placed_signed_in_join_the_account_with_the_tracking_summary(): void
    {
        $token = $this->token('01012345678');
        $code = $this->place($token);

        $orders = $this->mine($token);
        $this->assertCount(1, $orders);
        $this->assertSame($code, $orders[0]['code']);
        $this->assertSame('new', $orders[0]['status']);
        $this->assertSame('جديد', $orders[0]['status_label']);
        $this->assertSame('01012345678', $orders[0]['phone']);
        $this->assertSame('بوكيه توليب شنيل', $orders[0]['items'][0]['name']);
        foreach (['address', 'notes', 'customer_name', 'governorate', 'id', 'client_ref', 'customer_id'] as $k) {
            $this->assertArrayNotHasKey($k, $orders[0]);
        }
        $this->assertSame(Customer::sole()->id, Order::sole()->customer_id);
    }

    public function test_an_order_with_a_stale_token_is_still_placed_as_a_guest(): void
    {
        $code = $this->place(Str::random(64));
        $this->assertNull(Order::where('code', $code)->sole()->customer_id);
    }

    public function test_orders_with_the_same_mobile_are_not_listed_just_because_of_the_mobile(): void
    {
        $guestCode = $this->place(null, '01012345678'); // placed before (or by someone else) with that mobile
        $token = $this->token('01012345678');

        $this->assertSame([], $this->mine($token));
    }

    public function test_an_old_order_is_claimed_with_its_code_and_the_accounts_own_mobile_only(): void
    {
        $mine = $this->place(null, '01012345678');
        $someoneElses = $this->place(null, '01155555555');
        $token = $this->token('01012345678');

        $res = $this->postJson('/api/account/orders/claim', ['codes' => [strtolower($mine), $someoneElses, 'FL-9999', ['x'], 'nonsense']], ['Authorization' => 'Bearer '.$token])
            ->assertOk();
        $this->assertSame(1, $res->json('claimed'));
        $this->assertSame([$mine], array_column($res->json('orders'), 'code'));
        $this->assertNull(Order::where('code', $someoneElses)->sole()->customer_id);

        $this->postJson('/api/account/orders/claim', ['codes' => array_fill(0, 11, $mine)], ['Authorization' => 'Bearer '.$token])->assertStatus(422);
        $this->postJson('/api/account/orders/claim', ['codes' => [$mine]])->assertStatus(401);
    }

    public function test_one_account_never_sees_or_takes_another_accounts_orders(): void
    {
        $salma = $this->token('01012345678');
        $mona = $this->token('01155555555', 'منى حسن');
        $salmasOrder = $this->place($salma, '01012345678');
        $monasOrder = $this->place($mona, '01155555555');
        // an order Salma placed for herself while signed in to Mona's account stays Mona's
        $this->assertSame([$monasOrder], array_column($this->mine($mona), 'code'));
        $this->assertSame([$salmasOrder], array_column($this->mine($salma), 'code'));

        // already linked: claiming it from another account changes nothing
        $this->postJson('/api/account/orders/claim', ['codes' => [$salmasOrder]], ['Authorization' => 'Bearer '.$mona])->assertOk()->assertJson(['claimed' => 0]);
        $this->assertSame([$monasOrder], array_column($this->mine($mona), 'code'));
    }

    public function test_tracking_still_works_for_account_orders(): void
    {
        $token = $this->token('01012345678');
        $code = $this->place($token);
        $this->postJson('/api/track', ['code' => $code, 'phone' => '01012345678'])->assertOk()->assertJson(['code' => $code, 'first_name' => 'سلمى']);
    }
}
