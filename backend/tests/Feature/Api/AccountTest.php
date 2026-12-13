<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerToken;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $over = []): TestResponse
    {
        return $this->postJson('/api/account/register', array_merge(['name' => 'سلمى علي', 'phone' => '+20 101 234 5678', 'password' => 'ward-1234'], $over));
    }

    private function token(array $over = []): string
    {
        return $this->register($over)->assertCreated()->json('token');
    }

    private function auth(string $token): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    public function test_register_normalises_the_mobile_hashes_the_password_and_signs_in(): void
    {
        $res = $this->register()->assertCreated()
            ->assertJson(['customer' => ['name' => 'سلمى علي', 'first_name' => 'سلمى', 'phone' => '01012345678'], 'favourites' => [], 'bag' => []]);

        $token = $res->json('token');
        $this->assertSame(64, strlen($token));
        $c = Customer::sole();
        $this->assertSame('01012345678', $c->phone);
        $this->assertNotSame('ward-1234', $c->getRawOriginal('password'));
        $this->assertTrue(Hash::check('ward-1234', $c->password));
        // only the token's hash is stored
        $this->assertSame(hash('sha256', $token), CustomerToken::sole()->token);
        $this->assertStringNotContainsString('password', $res->getContent());

        $this->auth($token)->getJson('/api/account/me')->assertOk()->assertJsonPath('customer.phone', '01012345678');
    }

    public function test_register_refuses_bad_fields_and_a_taken_mobile(): void
    {
        $this->register(['name' => 'س', 'phone' => '0123', 'password' => 'short'])->assertStatus(422)
            ->assertExactJson(['error' => 'invalid', 'fields' => ['name', 'phone', 'password']]);
        $this->register(['password' => str_repeat('a', 73)])->assertStatus(422)->assertJson(['fields' => ['password']]);

        $this->register()->assertCreated();
        $this->register(['phone' => '٠١٠١٢٣٤٥٦٧٨', 'name' => 'حد تاني'])->assertStatus(422)->assertExactJson(['error' => 'phone_taken']);
        $this->assertSame(1, Customer::count());
    }

    public function test_login_answers_the_same_for_unknown_mobile_and_wrong_password(): void
    {
        $this->register();

        $wrong = $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'nope-nope']);
        $unknown = $this->postJson('/api/account/login', ['phone' => '01199999999', 'password' => 'ward-1234']);
        $garbage = $this->postJson('/api/account/login', ['phone' => ['x'], 'password' => ['y']]);
        foreach ([$wrong, $unknown, $garbage] as $r) {
            $r->assertStatus(422)->assertExactJson(['error' => 'bad_login']);
        }

        $token = $this->postJson('/api/account/login', ['phone' => '0020 10 1234 5678', 'password' => 'ward-1234'])->assertOk()->json('token');
        $this->auth($token)->getJson('/api/account/me')->assertOk();
        $this->assertNotNull(Customer::sole()->last_login_at);
    }

    public function test_logout_revokes_only_that_device(): void
    {
        $a = $this->token();
        $b = $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'])->json('token');

        $this->auth($a)->postJson('/api/account/logout')->assertOk();
        $this->auth($a)->getJson('/api/account/me')->assertStatus(401)->assertExactJson(['error' => 'signed_out']);
        $this->auth($b)->getJson('/api/account/me')->assertOk();
    }

    public function test_missing_unknown_and_expired_tokens_are_signed_out(): void
    {
        $this->getJson('/api/account/me')->assertStatus(401);
        $this->auth(Str::random(64))->getJson('/api/account/me')->assertStatus(401);

        $token = $this->token();
        CustomerToken::query()->update(['last_used_at' => now()->subDays(181)]);
        $this->auth($token)->getJson('/api/account/me')->assertStatus(401);
        $this->assertSame(0, CustomerToken::count());
    }

    public function test_each_account_keeps_its_newest_devices(): void
    {
        $this->token();
        for ($i = 0; $i < 11; $i++) {
            $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'], ['REMOTE_ADDR' => '10.0.1.'.$i])->assertOk();
        }
        $this->assertSame(10, CustomerToken::count());
    }

    public function test_favourites_and_bag_are_replaced_validated_and_capped(): void
    {
        $token = $this->token();

        $this->auth($token)->putJson('/api/account/favourites', ['favourites' => ['bouquet-tulip', 'tulip-lamp', 'bouquet-tulip']])
            ->assertOk()->assertExactJson(['favourites' => ['bouquet-tulip', 'tulip-lamp']]);

        $bag = [
            ['id' => 'bouquet-tulip', 'qty' => 2, 'colors' => 'بينك', 'card' => 'كل سنة وإنتي طيبة', 'price' => 1, 'extra' => 'x'],
            ['id' => 'mini-frame', 'qty' => 1, 'colors' => '', 'card' => '', 'photoLater' => true],
            ['kind' => 'custom', 'qty' => 1, 'spec' => ['type' => 'bouquets', 'colors' => ['بينك', 'أبيض'], 'occ' => 'عيد ميلاد', 'card' => 'هاي']],
        ];
        $this->auth($token)->putJson('/api/account/bag', ['bag' => $bag])->assertOk();

        $me = $this->auth($token)->getJson('/api/account/me')->assertOk()->json();
        $this->assertSame(['bouquet-tulip', 'tulip-lamp'], $me['favourites']);
        $this->assertSame(['id' => 'bouquet-tulip', 'qty' => 2, 'colors' => 'بينك', 'card' => 'كل سنة وإنتي طيبة'], $me['bag'][0]); // price and unknown keys dropped
        $this->assertTrue($me['bag'][1]['photoLater']);
        $this->assertSame('custom', $me['bag'][2]['kind']);

        $bad = [
            ['favourites', ['Bad Id']],
            ['favourites', array_map(fn ($i) => 'p-'.$i, range(1, 301))],
            ['favourites', 'bouquet-tulip'],
            ['bag', [['id' => 'bouquet-tulip', 'qty' => 0]]],
            ['bag', [['id' => 'bouquet-tulip', 'qty' => 21]]],
            ['bag', [['id' => 'bouquet-tulip', 'qty' => '2']]],
            ['bag', [['id' => 'bouquet-tulip', 'qty' => 1, 'card' => str_repeat('a', 201)]]],
            ['bag', [['id' => 'bouquet-tulip', 'qty' => 1, 'photo' => '../../.env']]],
            ['bag', [['kind' => 'custom', 'qty' => 1, 'spec' => ['type' => 'bouquets', 'colors' => array_fill(0, 11, 'x')]]]],
            ['bag', [['kind' => 'gift', 'qty' => 1]]],
            ['bag', array_fill(0, 31, ['id' => 'bouquet-tulip', 'qty' => 1])],
        ];
        foreach ($bad as [$key, $value]) {
            $this->auth($token)->putJson('/api/account/'.$key, [$key => $value])->assertStatus(422);
        }
        // nothing was overwritten by a refused write
        $this->assertCount(3, Customer::sole()->bag);
        $this->assertCount(2, Customer::sole()->favourites);

        $this->flushHeaders()->putJson('/api/account/bag', ['bag' => []])->assertStatus(401);
    }

    public function test_change_password_needs_the_old_one_and_signs_out_other_devices(): void
    {
        $a = $this->token();
        $b = $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'])->json('token');

        $this->auth($a)->postJson('/api/account/password', ['current' => 'wrong-one', 'password' => 'new-pass-99'])->assertStatus(422)->assertExactJson(['error' => 'bad_password']);
        $this->auth($a)->postJson('/api/account/password', ['current' => 'ward-1234', 'password' => 'short'])->assertStatus(422);
        $this->auth($a)->postJson('/api/account/password', ['current' => 'ward-1234', 'password' => 'new-pass-99'])->assertOk();

        $this->auth($a)->getJson('/api/account/me')->assertOk();
        $this->auth($b)->getJson('/api/account/me')->assertStatus(401);
        $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'new-pass-99'])->assertOk();
    }

    public function test_cors_preflight_allows_put_with_a_bearer_token_from_the_store_only(): void
    {
        $ok = $this->options('/api/account/bag', [], [
            'Origin' => 'http://localhost:8140',
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ]);
        $ok->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8140');
        $this->assertStringContainsString('PUT', $ok->headers->get('Access-Control-Allow-Methods'));
        $this->assertStringContainsString('authorization', strtolower($ok->headers->get('Access-Control-Allow-Headers')));

        $this->options('/api/account/bag', [], ['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'PUT'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_login_is_rate_limited_per_address_and_per_mobile(): void
    {
        $this->register();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'guess-'.$i])->assertStatus(422);
        }
        $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'])->assertStatus(429);

        // the same mobile from many addresses: 20 tries an hour in all (10 were spent above)
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'guess'], ['REMOTE_ADDR' => '10.0.0.'.$i])->assertStatus(422);
        }
        $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'], ['REMOTE_ADDR' => '10.0.0.200'])->assertStatus(429);
        // another mobile from a fresh address is not affected
        $this->postJson('/api/account/login', ['phone' => '01199999999', 'password' => 'guess'], ['REMOTE_ADDR' => '10.0.0.201'])->assertStatus(422);
    }

    public function test_register_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(['phone' => '0101234560'.$i])->assertCreated();
        }
        $this->register(['phone' => '01012345609'])->assertStatus(429);
    }

    public function test_admin_resets_a_password_once_and_signs_the_account_out(): void
    {
        $token = $this->token();
        $this->actingAs(User::factory()->create());

        $page = $this->get('/admin/customers/01012345678')->assertOk()->assertSee('عنده حساب على الموقع')->assertSee('اعمل كلمة سر مؤقتة');
        $this->post('/admin/customers/01012345678/password')->assertRedirect('/admin/customers/01012345678')->assertSessionHas('temp_password');
        $temp = session('temp_password');
        $this->assertMatchesRegularExpression('/^[a-z]{5}[2-9]{5}$/', $temp);

        $this->get('/admin/customers/01012345678')->assertSee($temp);
        $this->get('/admin/customers/01012345678')->assertDontSee($temp); // shown once
        $this->get('/admin/customers?accounts=1')->assertOk()->assertSee('سلمى علي');
        $this->get('/admin/customers')->assertOk();

        $this->auth($token)->getJson('/api/account/me')->assertStatus(401);
        $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => 'ward-1234'])->assertStatus(422);
        $this->postJson('/api/account/login', ['phone' => '01012345678', 'password' => $temp])->assertOk();
        $this->post('/admin/customers/01099999999/password')->assertNotFound();
    }

    public function test_resetting_a_password_needs_an_admin(): void
    {
        $this->register();
        $this->post('/admin/customers/01012345678/password')->assertRedirect();
        $this->assertTrue(Hash::check('ward-1234', Customer::sole()->password));
    }

    public function test_orders_page_shows_accounts_without_orders(): void
    {
        Artisan::call('florea:import-catalog');
        $this->register();
        $this->actingAs(User::factory()->create());
        $this->get('/admin/customers/01012345678')->assertOk()->assertSee('سلمى علي');
        $this->assertSame(0, Order::count());
    }
}
