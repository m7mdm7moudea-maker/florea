<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Services\CatalogExporter;
use App\Support\Ambience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** «أجواء الموسم»: off by default, only what is in looks.json can be chosen, and the store hears of it only when it is on. */
class AmbienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('florea:import-catalog');
    }

    private function form(array $change = []): array
    {
        return array_replace_recursive(Ambience::defaults(), ['mode' => 'auto'], $change);
    }

    public function test_it_is_off_until_the_owner_turns_it_on(): void
    {
        $this->assertSame('off', Ambience::normalize(null)['mode']);
        $this->assertNull($this->getJson('/api/catalog')->assertOk()->json('settings.ambience'));

        $this->actingAs(User::factory()->create());
        $this->put('/admin/ambience', $this->form())->assertRedirect('/admin/ambience')->assertSessionHasNoErrors();
        $this->assertSame('auto', $this->getJson('/api/catalog')->json('settings.ambience.mode'));
        $this->assertArrayNotHasKey('ambience', app(CatalogExporter::class)->toArray()['settings'], 'the backup of the repo stays as it was');

        $this->put('/admin/ambience', $this->form(['mode' => 'off']))->assertSessionHasNoErrors();
        $this->assertNull($this->getJson('/api/catalog')->json('settings.ambience'));
    }

    public function test_nothing_is_sent_when_it_has_no_place_to_show(): void
    {
        $this->assertNull(Ambience::forStore($this->form(['hero' => false, 'dividers' => false])));
        $this->assertNotNull(Ambience::forStore($this->form(['hero' => false])));
    }

    public function test_only_the_choices_on_the_page_are_accepted(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['mode', 'always'], ['fixed', 'halloween'], ['play', 'twice'], ['amount', 'storm'], ['seconds', 7], ['seconds', 61], ['clarity', 20], ['hero', 'maybe']] as [$key, $bad]) {
            $this->put('/admin/ambience', $this->form([$key => $bad]))->assertSessionHasErrors($key);
        }
        $this->put('/admin/ambience', $this->form(['looks' => ['winter' => 'lava']]))->assertSessionHasErrors('looks.winter');
        $this->put('/admin/ambience', $this->form(['looks' => ['winter' => 'off']]))->assertSessionHasNoErrors();
        $this->assertSame('off', Setting::current()->ambience['looks']['winter']);
    }

    public function test_the_page_shows_every_season_and_occasion_with_its_looks(): void
    {
        $this->actingAs(User::factory()->create());
        $page = $this->get('/admin/ambience')->assertOk();
        $this->assertCount(12, Ambience::items());
        foreach (Ambience::items() as $item) {
            $page->assertSee($item['name'])->assertSee('name="looks['.$item['key'].']"', false);
            $this->assertGreaterThanOrEqual(2, count($item['looks']), $item['key'].' has more than one look');
        }
        $this->get('/admin/more')->assertSee('أجواء الموسم');
    }

    public function test_guests_cannot_reach_it(): void
    {
        $this->assertStringContainsString('/admin/login', $this->get('/admin/ambience')->assertRedirect()->headers->get('Location'));
        $this->assertStringContainsString('/admin/login', $this->put('/admin/ambience', $this->form())->assertRedirect()->headers->get('Location'));
        $this->assertNull(Setting::current()->ambience);
    }

    public function test_an_old_setting_stays_valid_when_a_look_goes_away(): void
    {
        $s = Ambience::normalize(['mode' => 'fixed', 'fixed' => 'gone', 'looks' => ['winter' => 'gone', 'x' => 'y'], 'seconds' => 900, 'other' => 1]);
        $this->assertSame(['winter', 60], [$s['fixed'], $s['seconds']]);
        $this->assertSame(Ambience::items()[0]['looks'][0]['key'], $s['looks']['winter']);
        $this->assertArrayNotHasKey('x', $s['looks']);
        $this->assertArrayNotHasKey('other', $s);
    }

    public function test_what_falls_piles_up_unless_the_owner_says_no(): void
    {
        $this->assertTrue(Ambience::normalize(null)['pile']);
        $this->assertTrue(Ambience::normalize(['mode' => 'auto'])['pile']);
        $this->assertFalse(Ambience::normalize(['mode' => 'auto', 'pile' => false])['pile']);
    }
}
