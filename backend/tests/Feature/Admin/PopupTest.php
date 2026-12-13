<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class PopupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    private function form(array $over = []): array
    {
        return array_merge([
            'on' => '1', 'style' => 'list', 'product' => 'set-rose-letter',
            'title_ar' => 'وايت فرايداي 🤍', 'title_en' => 'White Friday 🤍',
            'lines_ar' => "بوكيه وميدالية حرف بـ٥٨٠ بدل ٦٣٠\n\n  شحن على حسب المحافظة  \n",
            'lines_en' => "Bouquet and letter keyring, EGP 580 instead of 630\n",
            'cta_ar' => 'شوف العروض', 'cta_en' => 'See the offers', 'link' => '#shop',
            'start' => '2026-12-01', 'end' => '2026-12-31',
        ], $over);
    }

    private function popup(): array
    {
        return $this->getJson('/api/catalog')->json('settings.popup');
    }

    private function order(): Order
    {
        $this->postJson('/api/orders', [
            'client_ref' => (string) Str::uuid(),
            'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => 'set-rose-letter', 'qty' => 1]],
            'website' => '',
        ])->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    public function test_default_is_todays_photo_popup_and_the_order_charges_its_price(): void
    {
        $p = $this->popup();
        $this->assertTrue($p['on']);
        $this->assertSame('photo', $p['style']);
        $this->assertSame('set-rose-letter', $p['product']);
        $offer = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'set-rose-letter');
        $this->assertSame([580, 630], [$offer['price'], $offer['old']]);
        $this->assertSame(580, $this->order()->items()->first()->unit_price);
    }

    public function test_ending_the_offer_on_the_product_ends_the_price_and_the_popup(): void
    {
        // the popup reads its prices from the product: no old price, no popup (offer.js); the order charges the new price
        Product::find('set-rose-letter')->update(['price' => 630, 'old_price' => null]);
        $offer = collect($this->getJson('/api/catalog')->json('products'))->firstWhere('id', 'set-rose-letter');
        $this->assertNull($offer['old']);
        $this->assertSame(630, $this->order()->items()->first()->unit_price);

        Product::find('set-rose-letter')->update(['visible' => false]);
        $this->assertNotContains('set-rose-letter', collect($this->getJson('/api/catalog')->json('products'))->pluck('id'));
    }

    public function test_admin_saves_a_list_popup_and_the_store_reads_it(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/popup')->assertOk()->assertSee('نافذة العروض')->assertSee('كل سطر لازم يطابق سعر أو عرض حقيقي');
        $before = $this->popup()['version'];

        $this->put('/admin/popup', $this->form())->assertRedirect('/admin/popup');

        $p = $this->popup();
        $this->assertSame('list', $p['style']);
        $this->assertSame('وايت فرايداي 🤍', $p['title']['ar']);
        $this->assertSame(['بوكيه وميدالية حرف بـ٥٨٠ بدل ٦٣٠', 'شحن على حسب المحافظة'], $p['lines']['ar']);
        $this->assertSame(['#shop', '2026-12-01', '2026-12-31'], [$p['link'], $p['start'], $p['end']]);
        $this->assertNotSame($before, $p['version']);
        $this->assertSame(580, Product::find('set-rose-letter')->price); // the lines are words: no price changed

        $this->put('/admin/popup', $this->form())->assertRedirect();
        $this->assertSame($p['version'], $this->popup()['version']); // same content, same version: not shown again
    }

    public function test_the_popup_can_be_switched_off(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/admin/popup', $this->form(['on' => null, 'style' => 'photo']))->assertRedirect();
        $this->assertFalse($this->popup()['on']);
        $this->assertFalse(Setting::current()->popup['on']);
    }

    public function test_the_form_refuses_what_the_store_could_not_show(): void
    {
        $this->actingAs(User::factory()->create());
        $bad = [
            ['title_ar' => ''],
            ['lines_ar' => ''],
            ['lines_ar' => implode("\n", range(1, 7))],
            ['lines_ar' => str_repeat('ا', 121)],
            ['link' => 'javascript:alert(1)'],
            ['link' => '//evil.example'],
            ['link' => 'http://example.com'],
            ['cta_ar' => ''],
            ['end' => '2026-11-01'],
            ['style' => 'banner'],
            ['style' => 'photo', 'product' => 'nope'],
        ];
        foreach ($bad as $over) {
            $this->put('/admin/popup', $this->form($over))->assertSessionHasErrors();
        }
        $this->assertSame('photo', $this->popup()['style']);
    }

    public function test_only_admins_reach_it(): void
    {
        $this->get('/admin/popup')->assertRedirect();
        $this->put('/admin/popup', $this->form())->assertRedirect();
        $this->assertSame('photo', $this->popup()['style']);
    }
}
