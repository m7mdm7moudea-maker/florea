<?php

namespace Tests\Feature\Family;

use App\Enums\OrderStatus;
use App\Models\FamilyCode;
use App\Models\FamilyRedemption;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Family\FamilyOffers;
use App\Services\Family\FamilyToken;
use App\Services\OrderPlacer;
use App\Services\OrderRepricer;
use App\Services\OrderStatusChanger;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CodesTest extends TestCase
{
    use FamilyFixtures, RefreshDatabase;

    private const VECTOR = 'F1.eyJ2IjoxLCJpc3MiOiJyYWZlZXEiLCJhdWQiOiJmbG9yZWEiLCJvZmZlciI6NSwicmV2IjoxLCJqdGkiOiJBQUVDQXdRRkJnY0lDUW9MREEwT0R3IiwiaWF0IjoxODAzODk1MjAwLCJleHAiOjE4MDUxMDQ4MDB9.vmkYhr6Oa8270uDmfn7ICZfKnLPjYIqHEnDDIEzLdbU';

    private const PAYLOAD = ['v' => 1, 'iss' => 'rafeeq', 'aud' => 'florea', 'offer' => 5, 'rev' => 1, 'jti' => 'AAECAwQFBgcICQoLDA0ODw', 'iat' => 1803895200, 'exp' => 1805104800];

    private function token(array $over = []): string
    {
        return FamilyToken::sign($over + ['jti' => FamilyToken::jti(), 'rev' => 2] + self::PAYLOAD);
    }

    private function items(int $qty = 1): array
    {
        return [['kind' => 'product', 'product_id' => 'bouquet-rose', 'qty' => $qty]];
    }

    /** A bag of one product at this price. */
    private function price(int $price): void
    {
        Product::whereKey('bouquet-rose')->update(['price' => $price, 'old_price' => null]);
    }

    private function quote(string $token, int $qty = 1): TestResponse
    {
        return $this->withoutMiddleware(ThrottleRequests::class)->postJson('/api/family/quote', ['token' => $token, 'items' => $this->items($qty)]);
    }

    private function order(?string $token = null, int $total = 1000, int $discount = 50, array $over = []): TestResponse
    {
        return $this->withoutMiddleware(ThrottleRequests::class)->postJson('/api/orders', $over + [
            'client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى علي', 'phone' => '01012345678', 'governorate' => 'القاهرة'], 'items' => $this->items(),
        ] + ($token === null ? [] : ['family' => ['token' => $token, 'items_total' => $total, 'discount' => $discount]]));
    }

    private function refused(TestResponse $res): void
    {
        $res->assertStatus(422)->assertJsonPath('errors.family_code.0', 'الكود غير صالح أو العرض غير متاح حاليًا');
    }

    // ---------- the code itself ----------

    public function test_the_shared_vector_is_written_and_read_word_for_word(): void
    {
        $this->assertSame(self::VECTOR, FamilyToken::sign(array_reverse(self::PAYLOAD, true)));
        $this->assertSame(self::PAYLOAD, FamilyToken::read(self::VECTOR));
        $this->price(1000);
        $this->familyOn();
        // revision 1 is a past one: 40 and not today's 50
        $this->quote(self::VECTOR)->assertOk()->assertJsonPath('discount', 40);
    }

    public function test_every_code_that_is_not_good_gets_the_same_answer(): void
    {
        $this->price(1000);
        $this->familyOn();
        $this->quote($this->token())->assertOk();
        $other = fn (callable $f) => [config(['family.sign_key' => str_repeat('x', 40)]), $f(), config(['family.sign_key' => self::SIGN_KEY])][1];
        [$head, $body, $sig] = explode('.', $this->token());
        $bad = [
            'empty-ish' => 'x', 'wrong signature' => "F1.{$body}.".strrev($sig), 'another key' => $other(fn () => $this->token()), 'unsigned' => "F1.{$body}.",
            'another version' => "F2.{$body}.{$sig}", 'too long' => 'F1.'.str_repeat('a', 400).'.'.$sig, 'v' => $this->token(['v' => 2]),
            'for another shop' => $this->token(['aud' => 'sumu']), 'from this shop' => $this->token(['iss' => 'florea']), 'from a shop that does not give it' => $this->token(['iss' => 'nobody']),
            'expired' => $this->token(['exp' => self::NOW - 1]), 'from the future' => $this->token(['iat' => self::NOW + 301]),
            'unknown offer' => $this->token(['offer' => 99]), 'an offer of another shop' => $this->token(['offer' => 6]), 'unknown revision' => $this->token(['rev' => 3]),
        ];
        foreach ($bad as $why => $token) {
            $this->refused($this->quote($token));
        }
        $this->quote($this->token(['exp' => self::NOW]))->assertOk();
        $this->quote($this->token(['iat' => self::NOW + 300]))->assertOk();
        $this->quote("  {$this->token()}\n")->assertOk();
    }

    public function test_the_offer_must_be_on_running_and_fresh_and_the_bag_big_enough(): void
    {
        $this->price(499);
        $this->familyOn();
        $this->refused($this->quote($this->token()));
        $this->price(500);
        $this->quote($this->token())->assertOk()->assertExactJson(['items_total' => 500, 'discount' => 50, 'total' => 450, 'deposit_due' => 225,
            'title' => ['ar' => 'هديتك من عائلتنا', 'en' => 'A gift from our family'], 'gift' => null]);

        $offers = fn (array $o, bool $on = true) => $this->familyOn(['offers' => ['enabled' => $on, 'items' => [self::offer($o)]]]);
        foreach ([[[], false], [['enabled' => false], true], [['ends_at' => '2027-03-01T00:00:00+02:00'], true], [['starts_at' => '2027-04-01T00:00:00+02:00'], true], [['issuer_shops' => ['sumu']], true]] as [$o, $on]) {
            $offers($o, $on);
            $this->refused($this->quote($this->token()));
        }
        $this->familyOn();
        Setting::current()->update(['family_enabled' => false]);
        $this->refused($this->quote($this->token()));
        Setting::current()->update(['family_enabled' => true]);
        config(['family.sign_key' => 'short']);
        $this->refused($this->quote(self::VECTOR));
        config(['family.sign_key' => self::SIGN_KEY]);
        $this->at(self::NOW + 24 * 3600 + 1);
        $this->refused($this->quote($this->token()));
    }

    public function test_the_amounts(): void
    {
        $a = fn ($type, $value, $total, $max = null) => FamilyOffers::amount(['type' => $type, 'value' => $value, 'max_discount' => $max], $total);
        $this->assertSame(50, $a('fixed', 50, 500));
        $this->assertSame(30, $a('fixed', 50, 30));
        $this->assertSame(68, $a('percent', 15, 450)); // 67.5
        $this->assertSame(60, $a('percent', 15, 450, 60));
        $this->assertSame(450, $a('percent', 100, 450));
        $this->assertSame(0, $a('gift', null, 450));
    }

    // ---------- using a code ----------

    public function test_an_order_takes_the_discount_the_bag_showed_and_the_deposit_after_it(): void
    {
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $q = $this->quote($token)->json();
        $this->assertSame(0, FamilyRedemption::count(), 'looking uses nothing up');
        $res = $this->order($token, $q['items_total'], $q['discount'])->assertCreated();
        $res->assertJsonPath('family_discount', 50)->assertJsonPath('total', 950)->assertJsonPath('deposit_due', $q['deposit_due'])->assertJsonPath('deposit_due', 475);
        $order = Order::withMoney()->first();
        $this->assertSame([950, 0, 50], [$order->total(), (int) $order->discount, (int) $order->family_discount]);
        $r = FamilyRedemption::first();
        $this->assertSame(['rafeeq', $order->id, 5, 2, 50, null], [$r->iss, $r->order_id, $r->offer_id, $r->rev, $r->amount, $r->gift_label]);
        $this->postJson('/api/track', ['code' => $order->code, 'phone' => '01012345678'])->assertJsonPath('balance', 950);

        $html = $this->actingAs(User::factory()->create())->get("/admin/orders/{$order->id}")->assertOk()->getContent();
        $this->assertStringContainsString('عائلة المتاجر', $html);
        $this->assertStringContainsString('كود من رفيق', $html);
    }

    public function test_a_gift_takes_nothing_off_and_is_written_on_the_order(): void
    {
        $this->price(1000);
        $this->familyOn(['offers' => ['enabled' => true, 'items' => [self::offer(['benefit' => ['type' => 'gift', 'value' => null, 'max_discount' => null, 'gift_label' => ['ar' => 'فاصل كتاب كروشيه', 'en' => 'A crochet bookmark']]])]]]);
        $token = $this->token();
        $this->quote($token)->assertOk()->assertJsonPath('discount', 0)->assertJsonPath('gift.en', 'A crochet bookmark');
        $this->order($token, 1000, 0)->assertCreated()->assertJsonPath('family_gift', 'فاصل كتاب كروشيه')->assertJsonPath('total', 1000);
        $this->assertSame('فاصل كتاب كروشيه', FamilyRedemption::first()->gift_label);
        $this->actingAs(User::factory()->create())->get('/admin/orders/'.Order::first()->id)->assertSee('هدية العائلة: فاصل كتاب كروشيه');
    }

    public function test_a_code_works_once_and_a_refused_code_makes_no_order(): void
    {
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $this->order($token)->assertCreated();
        $this->refused($this->quote($token));
        $this->refused($this->order($token));
        $this->assertSame(1, Order::count());

        // good in the bag, gone at the confirmation: the copy got old, the offer was switched off, the code ran out
        $token = $this->token();
        $this->quote($token)->assertOk();
        $this->familyOn(['offers' => ['enabled' => false] + self::snapshot()['offers']]);
        $this->refused($this->order($token));
        $this->familyOn();
        $this->at(self::PAYLOAD['exp'] + 1);
        $this->familyOn();
        $this->refused($this->order($token));
        $this->assertSame([1, 1], [Order::count(), FamilyRedemption::count()]);
        // and without the code the same bag goes through at its full price
        $this->order()->assertCreated()->assertJsonMissingPath('family_discount');
        $this->assertSame(1000, Order::withMoney()->latest('id')->first()->total());
    }

    public function test_an_order_is_never_saved_at_a_total_the_customer_did_not_see(): void
    {
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $this->order($token, 900, 50)->assertStatus(422)->assertJsonValidationErrors('family_total');
        $this->order($token, 1000, 60)->assertStatus(422)->assertJsonValidationErrors('family_total');
        $this->assertSame([0, 0], [Order::count(), FamilyRedemption::count()]);
        $this->order($token, 1000, 50)->assertCreated();
    }

    public function test_two_orders_at_the_same_moment_rest_on_the_unique_index(): void
    {
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $jti = FamilyToken::read($token)['jti'];
        $first = Order::factory()->create();
        // the other order commits after this one has already checked the code: only the index can stop it now
        Event::listen('eloquent.creating: '.FamilyRedemption::class, function () use ($jti, $first) {
            DB::table('family_redemptions')->insertOrIgnore(['iss' => 'rafeeq', 'jti' => $jti, 'order_id' => $first->id, 'offer_id' => 5, 'rev' => 2, 'amount' => 50]);
        });
        $this->refused($this->order($token));
        $this->assertSame(1, Order::count(), 'the second order is rolled back whole');
    }

    public function test_a_retry_of_the_same_click_gets_its_own_order_back(): void
    {
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $ref = ['client_ref' => (string) Str::uuid()];
        $code = $this->order($token, 1000, 50, $ref)->assertCreated()->json('code');
        $this->order($token, 1000, 50, $ref)->assertOk()->assertJsonPath('code', $code)->assertJsonPath('total', 950);
        $this->assertSame([1, 1], [Order::count(), FamilyRedemption::count()]);
    }

    public function test_custom_pieces_without_a_price_do_not_count(): void
    {
        $this->price(600);
        $this->familyOn();
        $custom = ['kind' => 'custom', 'qty' => 1, 'spec' => ['type' => 'bouquets', 'colors' => [], 'occ' => '', 'card' => '']];
        $this->order($this->token(), 600, 50, ['items' => [...$this->items(), $custom]])->assertCreated()->assertJsonPath('price_pending', true)->assertJsonPath('deposit_due', 275);
        // the admin prices it: the total grows, the discount stays what it was
        $order = Order::withMoney()->first();
        $order->items()->where('kind', 'custom')->update(['unit_price' => 400]);
        app(OrderRepricer::class)->sync($order, 600);
        $fresh = Order::withMoney()->first();
        $this->assertSame([950, Money::deposit(950, 50)], [$fresh->total(), $fresh->deposit_due]);
    }

    public function test_the_code_check_is_rate_limited_and_survives_nonsense(): void
    {
        $this->familyOn();
        $this->postJson('/api/family/quote', ['token' => ['x'], 'items' => 'y'])->assertStatus(422);
        for ($i = 0; $i < 19; $i++) {
            $this->postJson('/api/family/quote', ['token' => 'x', 'items' => $this->items()])->assertStatus(422);
        }
        $this->postJson('/api/family/quote', ['token' => 'x', 'items' => $this->items()])->assertStatus(429);
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (['x', ['token' => []], ['token' => 'x']] as $family) {
            $this->order(null, 0, 0, ['family' => $family])->assertStatus(422);
        }
    }

    // ---------- giving a code ----------

    /** @return array{Order, string} */
    private function issuer(int $price = 400, array $offer = []): Order
    {
        $this->price($price);
        $this->familyOn(['offers' => ['enabled' => true, 'items' => [self::offer($offer + ['id' => 6, 'issuer_shops' => ['florea'], 'redeem_shop' => 'rafeeq', 'past_revisions' => []])]]]);
        $this->order()->assertCreated();

        return Order::withMoney()->latest('id')->first();
    }

    private function track(Order $o): array
    {
        return $this->postJson('/api/track', ['code' => $o->code, 'phone' => $o->phone])->assertOk()->json();
    }

    public function test_a_code_comes_with_the_confirmed_deposit_and_stays_the_same(): void
    {
        $order = $this->issuer();
        $this->assertArrayNotHasKey('family', $this->track($order));
        app(OrderStatusChanger::class)->change($order, OrderStatus::DepositPaid, null);
        $shown = $this->track($order)['family'];
        $this->assertCount(1, $shown);
        $p = FamilyToken::read($shown[0]['token']);
        $this->assertSame(['florea', 'rafeeq', 6, 2, self::NOW, self::NOW + 14 * 86400], [$p['iss'], $p['aud'], $p['offer'], $p['rev'], $p['iat'], $p['exp']]);
        $this->assertSame('https://rafeeqbooks.com/#family='.$shown[0]['token'], $shown[0]['url']);
        $this->assertSame('هديتك من عائلتنا', $shown[0]['title']['ar']);
        // nothing about the customer or the order is inside
        $this->assertSame(array_keys(self::PAYLOAD), array_keys($p));

        // later steps, and going back and forth, never make a second one
        foreach ([OrderStatus::InProgress, OrderStatus::New, OrderStatus::DepositPaid, OrderStatus::Delivered] as $step) {
            app(OrderStatusChanger::class)->change($order, $step, null);
        }
        $this->assertSame($shown[0]['token'], $this->track($order)['family'][0]['token']);
        $this->assertSame(1, FamilyCode::count());
        app(OrderStatusChanger::class)->change($order, OrderStatus::Cancelled, null);
        $this->assertArrayNotHasKey('family', $this->track($order));
    }

    public function test_no_code_below_the_limit_for_another_shops_offer_or_with_the_family_off(): void
    {
        $confirm = function (Order $o) {
            app(OrderStatusChanger::class)->change($o, OrderStatus::DepositPaid, null);

            return FamilyCode::count();
        };
        $this->assertSame(0, $confirm($this->issuer(299)));
        $this->assertSame(0, $confirm($this->issuer(400, ['issuer_shops' => ['sumu']])));
        $this->assertSame(0, $confirm($this->issuer(400, ['enabled' => false])));
        $this->assertSame(0, $confirm($this->issuer(400, ['ends_at' => '2027-03-01T00:00:00+02:00'])));
        // a discount counts: 400 - 150 is under 300
        $o = $this->issuer();
        $o->update(['discount' => 150]);
        $this->assertSame(0, $confirm($o));
        $o = $this->issuer();
        config(['family.sign_key' => '']);
        $this->assertSame(0, $confirm($o));
        config(['family.sign_key' => self::SIGN_KEY]);
        $o = $this->issuer();
        Setting::current()->update(['family_enabled' => false]);
        $this->assertSame(0, $confirm($o));
    }

    public function test_a_code_given_on_the_order_itself_and_never_outlives_its_offer(): void
    {
        $this->price(400);
        $this->familyOn(['offers' => ['enabled' => true, 'items' => [self::offer(['id' => 6, 'issue_on' => 'placed', 'issuer_shops' => ['florea'], 'redeem_shop' => 'sumu', 'ends_at' => '2027-03-05T23:59:59+02:00'])]]]);
        $family = $this->order()->assertCreated()->json('family');
        $this->assertSame('sumu', $family[0]['shop']);
        $this->assertSame(strtotime('2027-03-05T23:59:59+02:00'), FamilyToken::read($family[0]['token'])['exp']);
        // switched off in the hub since: the code would be refused there, so it is not shown
        $order = Order::first();
        $this->familyOn(['offers' => ['enabled' => false, 'items' => []]]);
        $this->assertArrayNotHasKey('family', $this->track($order));
    }

    public function test_orders_and_codes_never_call_another_shop(): void
    {
        Http::fake();
        $order = $this->issuer();
        app(OrderStatusChanger::class)->change($order, OrderStatus::DepositPaid, null);
        $this->track($order);
        $this->price(1000);
        $this->familyOn();
        $token = $this->token();
        $this->quote($token)->assertOk();
        $this->order($token)->assertCreated();
        Http::assertNothingSent();
    }

    public function test_an_order_survives_a_broken_family(): void
    {
        $this->price(1000);
        $this->familyOn();
        DB::table('family_snapshots')->update(['data' => '{broken']);
        $this->order()->assertCreated();
        $this->assertNull(app(OrderPlacer::class)->place(['client_ref' => null, 'customer' => ['name' => 'س', 'phone' => '01012345678', 'governorate' => 'القاهرة'], 'items' => $this->items()], \App\Enums\OrderSource::Site)->familyRedemption);
    }
}
