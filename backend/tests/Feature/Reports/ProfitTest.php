<?php

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Reports\Kit\Brand;
use App\Reports\OrderInvoice;
use App\Reports\Period;
use App\Reports\ProfitFigures;
use App\Services\CatalogExporter;
use App\Services\CatalogImporter;
use App\Services\StorePages;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** What a product costs the shop: how the profit comes out of it, and that nobody outside the dashboard ever sees it. */
class ProfitTest extends TestCase
{
    use RefreshDatabase;

    private const COST = 13717;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow('2026-12-14 13:00:00');
        CarbonImmutable::setTestNow('2026-12-14 13:00:00');
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param list<array{0: ?int, 1: int, 2: ?int}> $items price, pieces, cost */
    private function order(string $code, array $items, array $over = []): Order
    {
        $o = Order::factory()->create($over + ['code' => $code]);
        foreach ($items as $n => [$price, $qty, $cost]) {
            $o->items()->create(['kind' => 'product', 'product_id' => null, 'name_snapshot' => 'منتج '.$n, 'unit_price' => $price, 'qty' => $qty, 'unit_cost' => $cost]);
        }

        return $o;
    }

    private function figures(): ProfitFigures
    {
        return new ProfitFigures(Period::of('month'));
    }

    private function body(string $product): array
    {
        return ['client_ref' => (string) Str::uuid(), 'customer' => ['name' => 'سلمى', 'phone' => '01012345678', 'governorate' => 'القاهرة'],
            'items' => [['kind' => 'product', 'product_id' => $product, 'qty' => 1, 'unit_cost' => 1]]];
    }

    public function test_profit_is_the_pieces_less_discount_and_cost(): void
    {
        $this->order('FL-0001', [[500, 2, 200], [300, 1, 100]], ['shipping_fee' => 80, 'discount' => 100, 'family_discount' => 30]);
        $f = $this->figures();

        $this->assertSame([1300, 130, 500], [$f->totals['revenue'], $f->totals['discount'], $f->totals['cost']]);
        $this->assertSame(670, ProfitFigures::profit($f->totals)); // shipping is in neither side
        $this->assertSame(57.3, ProfitFigures::margin($f->totals)); // 670 of 1170
        $this->assertSame(1250, $f->totals['sales']); // the whole order, as the Today card says it
        $this->assertSame(670, array_sum(array_map(ProfitFigures::profit(...), $f->products)));
        $this->assertSame(670, array_sum(array_map(ProfitFigures::profit(...), $f->buckets)));
    }

    public function test_pieces_without_a_cost_stay_out_with_their_share_of_the_discount(): void
    {
        $this->order('FL-0001', [[600, 1, 250], [400, 1, null]], ['discount' => 100]);
        $t = $this->figures()->totals;

        $this->assertSame([600, 60, 250, 1, 400], [$t['revenue'], $t['discount'], $t['cost'], $t['missing'], $t['missing_revenue']]);
        $this->assertSame(290, ProfitFigures::profit($t));
        $this->get('/admin/profit')->assertOk()->assertSee('من غير تكلفة')->assertSee('٢٩٠ ج.م');
    }

    public function test_the_shares_of_a_discount_add_up_to_it(): void
    {
        $this->order('FL-0001', [[333, 1, 1], [333, 1, 1], [334, 1, 1]], ['discount' => 100]);
        $this->assertSame(100, $this->figures()->totals['discount']);
    }

    public function test_cancelled_orders_unknown_prices_and_other_months_stay_out(): void
    {
        $this->order('FL-0001', [[500, 1, 200]]);
        $this->order('FL-0002', [[500, 1, 200]], ['status' => 'cancelled']);
        $this->order('FL-0003', [[null, 1, 200]], ['price_pending' => true]);
        $this->order('FL-0004', [[500, 1, 200]], ['created_at' => '2026-11-30 23:59:59']);
        $this->assertSame([1, 300], [$this->figures()->totals['orders'], ProfitFigures::profit($this->figures()->totals)]);
    }

    public function test_a_loss_is_said_as_a_loss(): void
    {
        $this->order('FL-0001', [[100, 1, 250]]);
        $this->get('/admin/profit')->assertOk()->assertSee('−١٥٠ ج.م');
        $this->get('/admin/reports/profit?format=pdf')->assertOk();
    }

    public function test_an_order_keeps_the_cost_of_its_day(): void
    {
        Artisan::call('florea:import-catalog');
        $p = Product::factory()->create(['id' => 'tulip', 'price' => 500, 'cost' => 200]);
        $this->postJson('/api/orders', $this->body('tulip'))->assertCreated();
        $p->update(['cost' => 350]);
        $this->postJson('/api/orders', $this->body('tulip'))->assertCreated();

        $this->assertSame([200, 350], OrderItem::orderBy('id')->pluck('unit_cost')->all());
    }

    public function test_the_product_form_saves_the_cost_and_takes_arabic_digits(): void
    {
        $p = Product::factory()->create();
        $form = fn ($cost) => ['name_ar' => $p->name_ar, 'name_en' => $p->name_en, 'desc_ar' => 'و', 'desc_en' => 'd', 'category_id' => $p->category_id, 'price' => 500, 'lead_days' => 3, 'visible' => 1, 'cost' => $cost];
        $this->put("/admin/products/{$p->id}", $form('٢٤٠'))->assertSessionHasNoErrors();
        $this->assertSame(240, $p->fresh()->cost);
        $this->get("/admin/products/{$p->id}/edit")->assertOk()->assertSee('التكلفة')->assertSee('value="240"', false);
        $this->put("/admin/products/{$p->id}", $form('-5'))->assertSessionHasErrors('cost');
        $this->put("/admin/products/{$p->id}", $form(''))->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->cost);
    }

    public function test_the_cost_of_one_item_can_be_typed_on_its_order(): void
    {
        $o = $this->order('FL-0001', [[500, 1, null]]);
        $i = $o->items()->first();
        $this->patch("/admin/orders/{$o->id}/items/{$i->id}", ['unit_price' => 500, 'qty' => 1, 'unit_cost' => '١٥٠'])->assertSessionHasNoErrors();
        $this->assertSame(150, $i->fresh()->unit_cost);
    }

    public function test_old_items_take_todays_cost_only_where_they_have_none(): void
    {
        $p = Product::factory()->create(['id' => 'tulip', 'cost' => 200]);
        $o = $this->order('FL-0001', [[500, 3, null], [500, 1, 90]]);
        $o->items()->update(['product_id' => $p->id]);
        $other = $this->order('FL-0002', [[500, 1, null]]);

        $this->get('/admin/profit')->assertOk()->assertSee('احسب ٣ قطع قديمة بتكلفة النهارده');
        $this->post('/admin/profit/costs')->assertRedirect()->assertSessionHas('status', 'اتحسبت تكلفة 3 قطع من الطلبات القديمة.');
        $this->assertSame([200, 90], $o->items()->orderBy('id')->pluck('unit_cost')->all());
        $this->assertNull($other->items()->first()->unit_cost);
    }

    public function test_cost_never_leaves_the_dashboard(): void
    {
        Artisan::call('florea:import-catalog');
        Product::query()->update(['cost' => self::COST]);
        $this->assertArrayNotHasKey('cost', Product::first()->toArray());
        $o = $this->order('FL-0001', [[500, 1, self::COST]], ['phone' => '01012345678']);
        $this->assertArrayNotHasKey('unit_cost', $o->items()->first()->toArray());

        $public = [
            'catalog.json' => app(CatalogExporter::class)->toJson(),
            'api catalog' => $this->getJson('/api/catalog')->assertOk()->getContent(),
            'api family' => $this->getJson('/api/family')->getContent(),
            'backup' => $this->get('/admin/catalog-backup')->assertOk()->streamedContent(),
            'track' => $this->postJson('/api/track', ['code' => 'FL-0001', 'phone' => '01012345678'])->assertOk()->getContent(),
            'new order' => $this->postJson('/api/orders', $this->body('bouquet-tulip'))->assertCreated()->getContent(),
            'share' => $this->get('/p/bouquet-tulip')->assertOk()->getContent(),
            'invoice' => view('report.invoice', OrderInvoice::data(Order::withMoney()->with('items')->find($o->id)) + ['brand' => Brand::current()])->render(),
        ];

        // the store's static pages, built the way the server builds them
        $dir = storage_path('framework/testing/cost-'.getmypid());
        foreach (['product.html', 'en/product.html', 'index.html', 'faq/index.html'] as $file) {
            File::ensureDirectoryExists(dirname("{$dir}/{$file}"));
            File::copy(base_path('../'.$file), "{$dir}/{$file}");
        }
        try {
            app(StorePages::class)->build($dir);
            foreach (File::allFiles($dir) as $file) {
                $public[$file->getRelativePathname()] = $file->getContents();
            }
        } finally {
            File::deleteDirectory($dir);
        }

        $this->assertGreaterThan(Product::count(), count($public));
        foreach ($public as $where => $text) {
            foreach ([(string) self::COST, '13,717', '"cost"', 'unit_cost'] as $secret) {
                $this->assertFalse(str_contains($text, $secret), "{$secret} is in {$where}");
            }
        }
    }

    public function test_importing_the_catalog_keeps_the_costs(): void
    {
        $p = Product::factory()->create(['id' => 'tulip', 'price' => 500, 'cost' => 210]);
        $catalog = app(CatalogExporter::class)->toArray();
        $catalog['products'][0]['price'] = 550;
        app(CatalogImporter::class)->import($catalog);
        $this->assertSame([550, 210], [$p->fresh()->price, $p->fresh()->cost]);
    }
}
