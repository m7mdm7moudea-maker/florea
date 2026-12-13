<?php

namespace Tests\Feature\Family;

use App\Models\Setting;
use App\Models\User;
use App\Services\Family\FamilySnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use FamilyFixtures, RefreshDatabase;

    private const STATE = 'https://rafeeqbooks.com/family/v1/admin/state';

    /** The hub's answers for this test; what was faked before is forgotten. */
    private function hub(array $answers): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->create(['name' => 'محمد']));
    }

    private function save(string $part, array $data, int $version = 12): TestResponse
    {
        return $this->admin()->putJson('/admin/family', ['part' => $part, 'base_version' => $version, 'data' => $data]);
    }

    private static function offerForm(array $over = []): array
    {
        return array_replace(['enabled' => true, 'issuer_shops' => ['rafeeq', 'florea'], 'redeem_shop' => 'florea', 'issue_on' => 'delivered', 'source_min_spend' => 300, 'redeem_min_spend' => 500, 'token_ttl_days' => 14,
            'starts_at' => '', 'ends_at' => '2027-03-31', 'title' => ['ar' => 'هديتك', 'en' => ''], 'terms' => ['ar' => 'شروط', 'en' => 'Terms'], 'benefit' => ['type' => 'percent', 'value' => 10, 'max_discount' => null, 'gift_label' => ['ar' => '', 'en' => '']]], $over);
    }

    public function test_the_screen_needs_an_admin_and_has_its_link(): void
    {
        foreach (['/admin/family', '/admin/family/products?shop=sumu'] as $url) {
            $this->get($url)->assertRedirect();
        }
        $this->putJson('/admin/family', [])->assertUnauthorized();
        $this->putJson('/admin/family/local', ['on' => 1])->assertUnauthorized();
        $this->admin()->get('/admin/more')->assertSee('/admin/family')->assertSee('عائلة المتاجر');
    }

    public function test_it_opens_with_what_the_hub_has(): void
    {
        $state = self::snapshot() + ['audit' => [['at' => '2027-03-01T10:00:00+02:00', 'shop' => 'sumu', 'actor' => 'منى', 'summary' => '</script><b>شغّلت الحملة']]];
        $this->hub([self::STATE => Http::response($state)]);
        $html = $this->admin()->get('/admin/family')->assertOk()->assertSee('docs/FAMILY.md')->getContent();
        $this->assertSame(1, preg_match('/id="family-data">(.*?)<\/script>/s', $html, $m));
        $boot = json_decode($m[1], true);
        $this->assertSame(12, $boot['state']['version']);
        $this->assertSame('منى', $boot['state']['audit'][0]['actor']);
        $this->assertStringNotContainsString('florea-api-key', $html);
        $this->assertStringNotContainsString(self::SIGN_KEY, $html);
    }

    public function test_it_says_in_plain_words_what_is_missing_or_down(): void
    {
        config(['family.key' => '']);
        $this->admin()->get('/admin/family')->assertOk()->assertSee('الربط لسه ناقص')->assertSee('FAMILY_KEY')->assertDontSee('id="family-data"', false);
        config(['family.key' => 'k', 'family.sign_key' => '']);
        $this->hub([self::STATE => Http::response(self::snapshot())]);
        $this->admin()->get('/admin/family')->assertSee('أكواد الهدايا واقفة')->assertSee('id="family-data"', false);
        foreach ([[fn () => throw new ConnectionException('x'), 'مش قادرين نوصل لرفيق'], [Http::response('', 500), 'مش قادرين نوصل لرفيق'], [Http::response('', 401), 'رفيق رفض المفتاح'], [Http::response(['x' => 1]), 'رفيق رد بشكل مش مفهوم']] as [$answer, $says]) {
            $this->hub([self::STATE => $answer]);
            $this->admin()->get('/admin/family')->assertOk()->assertSee($says)->assertDontSee('id="family-data"', false);
        }
    }

    public function test_the_stores_own_switch(): void
    {
        $this->hub(['https://rafeeqbooks.com/family/v1/snapshot.json' => Http::response(self::snapshot())]);
        $this->assertFalse((bool) Setting::current()->family_enabled, 'off until the owner says so');
        $this->admin()->putJson('/admin/family/local', ['on' => '1'])->assertOk();
        $this->getJson('/api/family')->assertJsonPath('on', true);
        $this->admin()->putJson('/admin/family/local', [])->assertOk();
        $this->getJson('/api/family')->assertExactJson(['on' => false]);
    }

    public function test_a_save_sends_one_part_in_the_contracts_shape_and_shows_at_once(): void
    {
        $this->familyOn();
        $after = self::snapshot(['version' => 13]);
        $after['campaign']['title'] = ['ar' => 'هدايا رمضان', 'en' => 'Ramadan gifts'];
        $this->hub([self::STATE => Http::response($after)]);
        $this->save('campaign', ['enabled' => true, 'slug' => 'ramadan', 'title' => ['ar' => ' هدايا رمضان ', 'en' => ''], 'blurb' => ['ar' => '', 'en' => ''], 'starts_at' => '2027-03-01', 'ends_at' => '2027-03-21', 'extra' => 'x',
            'picks' => [['product' => ['shop' => 'florea', 'id' => 'bouquet-rose', 'price' => 1, 'title' => ['ar' => 'x']]]]])->assertOk()->assertJsonPath('state.version', 13);
        Http::assertSent(function ($r) {
            $this->assertSame('PUT', $r->method());
            $this->assertTrue($r->hasHeader('Authorization', 'Bearer florea-api-key'));
            $this->assertSame(['base_version' => 12, 'actor' => 'محمد', 'campaign' => [
                'enabled' => true, 'slug' => 'ramadan', 'title' => ['ar' => 'هدايا رمضان', 'en' => 'هدايا رمضان'], 'blurb' => null,
                'starts_at' => '2027-03-01T00:00:00+02:00', 'ends_at' => '2027-03-21T23:59:59+02:00',
                'picks' => [['shop' => 'florea', 'product' => ['shop' => 'florea', 'id' => 'bouquet-rose']]],
            ]], $r->data());

            return true;
        });
        $this->assertSame(13, app(FamilySnapshot::class)->current()['version']);
        $this->getJson('/api/family')->assertJsonPath('campaign.title.ar', 'هدايا رمضان');
    }

    public function test_the_other_parts_shapes(): void
    {
        $sent = [];
        $this->hub([self::STATE => function ($r) use (&$sent) {
            $sent[] = $r->data();

            return Http::response(self::snapshot());
        }]);
        $this->save('strip', ['enabled' => false, 'shops_shown_on' => ['sumu', 'nobody'], 'title' => ['ar' => 'عائلتنا', 'en' => 'Us']])->assertOk();
        $this->save('matches', ['enabled' => true, 'items' => [['id' => 7, 'on_shop' => 'florea', 'on_type' => 'any', 'on_ref' => 'left over', 'label' => [], 'note' => ['ar' => 'n'], 'product' => ['shop' => 'sumu', 'id' => 'a']], ['on_shop' => 'florea', 'on_type' => 'category', 'on_ref' => 'bouquets', 'product' => ['shop' => 'rafeeq', 'id' => 'book-1']]]])->assertOk();
        $this->save('bundles', ['enabled' => true, 'items' => [['enabled' => true, 'title' => ['ar' => 'هدية'], 'parts' => [['qty' => 2, 'product' => ['shop' => 'florea', 'id' => 'bouquet-rose']]], 'offer_id' => 5]]])->assertOk();
        $this->save('offers', ['enabled' => true, 'items' => [self::offerForm(['id' => 5])]])->assertOk();

        $this->assertSame(['enabled' => false, 'shops_shown_on' => ['sumu'], 'title' => ['ar' => 'عائلتنا', 'en' => 'Us']], $sent[0]['strip']);
        $this->assertSame(['id' => 7, 'on_shop' => 'florea', 'on_type' => 'any', 'on_ref' => null, 'label' => ['ar' => 'يكمّل اختيارك', 'en' => 'Goes well with it'], 'note' => ['ar' => 'n', 'en' => 'n'], 'product' => ['shop' => 'sumu', 'id' => 'a']], $sent[1]['matches']['items'][0]);
        $this->assertArrayNotHasKey('id', $sent[1]['matches']['items'][1]);
        $b = $sent[2]['bundles']['items'][0];
        $this->assertMatchesRegularExpression('/^gift-\d{6}-\d{6}$/', $b['slug']);
        $this->assertSame([['shop' => 'florea', 'qty' => 2, 'product' => ['shop' => 'florea', 'id' => 'bouquet-rose']]], $b['parts']);
        $o = $sent[3]['offers']['items'][0];
        $this->assertSame(['rafeeq'], $o['issuer_shops'], 'a shop gives no codes for itself');
        $this->assertSame(['type' => 'percent', 'value' => 10, 'max_discount' => null, 'gift_label' => null], $o['benefit']);
        $this->assertSame('2027-03-31T23:59:59+02:00', $o['ends_at']);
    }

    public function test_mistakes_are_said_here_before_the_hub_is_asked(): void
    {
        $this->hub([]);
        $errors = fn (string $part, array $data) => array_keys($this->save($part, $data)->assertStatus(422)->json('errors'));
        $this->assertEqualsCanonicalizing(['title.ar', 'picks', 'ends_at'], $errors('campaign', ['enabled' => true, 'starts_at' => '2027-03-05', 'ends_at' => '2027-03-01']));
        $this->assertSame(['starts_at'], $errors('campaign', ['enabled' => false, 'starts_at' => '2027-02-31']));
        $this->assertEqualsCanonicalizing(['items.0.on_ref', 'items.0.product'], $errors('matches', ['enabled' => true, 'items' => [['on_type' => 'product', 'on_ref' => '']]]));
        $this->assertEqualsCanonicalizing(['items.0.title.ar', 'items.0.parts'], $errors('bundles', ['items' => [['parts' => []]]]));
        $this->assertEqualsCanonicalizing(['items.0.benefit.value', 'items.0.issuer_shops'], $errors('offers', ['items' => [self::offerForm(['issuer_shops' => ['florea'], 'benefit' => ['type' => 'percent', 'value' => 120]])]]));
        $this->save('shops', ['x' => 1])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_the_hubs_refusals_are_in_plain_arabic(): void
    {
        $strip = ['enabled' => true, 'shops_shown_on' => ['sumu'], 'title' => ['ar' => 'x']];
        $this->hub([self::STATE => Http::response(['message' => 'The given data was invalid.', 'errors' => ['strip.title.ar' => ['العنوان طويل.'], 'strip.shops_shown_on' => ['The field is invalid.']]], 422)]);
        $this->save('strip', $strip)->assertStatus(422)->assertJsonPath('message', 'ماتحفظش: فيه حاجة محتاجة تتظبط تحت.')
            ->assertExactJson(['message' => 'ماتحفظش: فيه حاجة محتاجة تتظبط تحت.', 'errors' => ['title.ar' => 'العنوان طويل.', 'shops_shown_on' => 'رفيق ماقبلش القيمة دي. راجعها.']]);
        $this->hub([self::STATE => Http::response(self::snapshot(['version' => 20]), 409)]);
        $res = $this->save('strip', $strip)->assertStatus(409)->assertJsonPath('state.version', 20);
        $this->assertStringContainsString('حد عدّل', $res->json('message'));
        foreach ([[Http::response('', 401), 502], [Http::response('', 500), 502], [fn () => throw new ConnectionException('x'), 503]] as [$answer, $status]) {
            $this->hub([self::STATE => $answer]);
            $this->assertStringStartsWith('ماتحفظش', $this->save('strip', $strip)->assertStatus($status)->json('message'));
        }
    }

    public function test_the_product_search_shows_only_a_shops_own_products(): void
    {
        $this->hub(['https://rafeeqbooks.com/family/v1/admin/products*' => Http::response(['shop' => 'sumu', 'products' => [self::product('sumu', 'a', 100), ['image' => 'https://evil.example/x.png'] + self::product('sumu', 'b', 100)]])]);
        $res = $this->admin()->getJson('/admin/family/products?shop=sumu&q='.urlencode('خمار'))->assertOk();
        $this->assertSame(['a'], array_column($res->json('products'), 'id'));
        $this->assertSame('sumu', $res->json('products.0.shop'));
        Http::assertSent(fn ($r) => $r['shop'] === 'sumu' && $r['q'] === 'خمار');
        $this->admin()->getJson('/admin/family/products?shop=nobody')->assertStatus(422);
        $this->hub(['*' => Http::response('', 500)]);
        $this->assertStringContainsString('سمو', strtr($this->admin()->getJson('/admin/family/products?shop=sumu')->assertStatus(502)->json('message'), ['ُ' => '']));
    }
}
