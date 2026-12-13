<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoresSwitcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_links_the_other_stores_and_marks_this_one(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get('/admin/more')->assertOk()->assertSee('متاجري')->getContent();

        $this->assertStringContainsString('href="https://rafeeqbooks.com/admin" target="_blank" rel="noopener"', $html);
        $this->assertStringContainsString('href="https://sumuhijab.com/admin" target="_blank" rel="noopener"', $html);
        $this->assertStringContainsString('href="https://florea-admin.rafeeqbooks.com" aria-current="page"', $html);
    }

    public function test_the_links_come_from_config(): void
    {
        config(['florea.stores.sumu.url' => 'https://example.test/admin']);
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertOk()->assertSee('https://example.test/admin', false)->assertDontSee('sumuhijab.com', false);
    }

    public function test_guests_do_not_see_it(): void
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('متاجري');
    }
}
