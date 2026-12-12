<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private string $tok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tok = 'T'.str_repeat('x', 39);
        config(['florea.setup_token' => $this->tok]);
        RateLimiter::clear('x');
    }

    private function setupPayload(array $over = []): array
    {
        return array_merge([
            'token' => $this->tok, 'name' => 'Mohamed', 'email' => 'm@x.test',
            'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
        ], $over);
    }

    public function test_setup_shows_only_with_token_and_no_users(): void
    {
        $this->get('/admin/setup?token='.$this->tok)->assertOk()->assertSee('dir="rtl"', false);
        $this->get('/admin/setup?token=bad')->assertNotFound();
        $this->get('/admin/setup')->assertNotFound();
    }

    /** These pages stand outside the dashboard's layout, so they must link its stylesheet themselves. */
    public function test_the_sign_in_pages_are_styled_and_their_files_exist(): void
    {
        foreach (['/admin/login', '/admin/setup?token='.$this->tok] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('rel="stylesheet" href="'.url('admin/admin.css'), $html);
            preg_match_all('~(?:src|href)="'.preg_quote(url('/'), '~').'/([^"?]+)~', $html, $files);
            $this->assertGreaterThanOrEqual(9, count($files[1]));
            foreach ($files[1] as $file) {
                $this->assertFileExists(public_path($file));
            }
        }
    }

    public function test_setup_404_when_token_unset(): void
    {
        config(['florea.setup_token' => '']);
        $this->get('/admin/setup?token=')->assertNotFound();
        config(['florea.setup_token' => null]);
        $this->get('/admin/setup')->assertNotFound();
        $this->post('/admin/setup', $this->setupPayload(['token' => '']))->assertNotFound();
    }

    public function test_setup_creates_first_admin_then_closes(): void
    {
        $this->post('/admin/setup', $this->setupPayload())->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('long-enough-1', User::first()->password));

        $this->get('/admin/setup?token='.$this->tok)->assertNotFound();
        $this->post('/admin/setup', $this->setupPayload(['email' => 'o@x.test']))->assertNotFound();
        $this->assertSame(1, User::count());
    }

    public function test_setup_with_wrong_token_post_is_404_and_creates_nothing(): void
    {
        $this->post('/admin/setup', $this->setupPayload(['token' => 'bad']))->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_setup_requires_10_char_confirmed_password(): void
    {
        $this->post('/admin/setup', $this->setupPayload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors('password');
        $this->post('/admin/setup', $this->setupPayload(['password_confirmation' => 'different-123']))
            ->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_login_redirects_to_safe_next_only(): void
    {
        $u = User::factory()->create();
        $cred = ['email' => $u->email, 'password' => 'password'];

        $this->post('/admin/login?next=/admin/orders/5', $cred)->assertRedirect('/admin/orders/5');
        $this->post('/admin/logout');
        $this->post('/admin/login?next=//evil.example', $cred)->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->post('/admin/login?next=https://evil.example', $cred)->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->post('/admin/login?next=/admin/\\evil', $cred)->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->post('/admin/login?next=/adminx', $cred)->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->post('/admin/login', $cred + ['next' => '/admin/orders'])->assertRedirect('/admin/orders');
    }

    public function test_login_regenerates_session(): void
    {
        $u = User::factory()->create();
        $this->get('/admin/login');
        $before = session()->getId();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password']);
        $this->assertNotSame($before, session()->getId());
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $u = User::factory()->create();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_remember_sets_cookie(): void
    {
        $u = User::factory()->create();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password', 'remember' => '1'])
            ->assertCookie(Auth::guard()->getRecallerName());
    }

    public function test_login_throttles_after_5_failures(): void
    {
        $u = User::factory()->create();
        $bad = ['email' => $u->email, 'password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', $bad)->assertSessionHasErrors('email');
        }
        $res = $this->post('/admin/login', ['email' => $u->email, 'password' => 'password']);
        $res->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('محاولات', session('errors')->first('email'));
    }

    public function test_throttle_cannot_be_bypassed_by_varying_email_whitespace_or_case(): void
    {
        $u = User::factory()->create();
        foreach ([$u->email, $u->email.' ', ' '.$u->email, strtoupper($u->email), $u->email.'  '] as $e) {
            $this->post('/admin/login', ['email' => $e, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->post('/admin/login', ['email' => ' '.$u->email.' ', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_per_ip_limiter_blocks_rotating_emails(): void
    {
        $u = User::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $this->post('/admin/login', ['email' => "x$i@x.test", 'password' => 'wrong']);
        }
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_setup_lock_held_blocks_second_creation_and_leaves_one_admin(): void
    {
        $this->post('/admin/setup', $this->setupPayload())->assertRedirect('/admin');
        $lock = \Illuminate\Support\Facades\Cache::lock('florea-admin-setup', 10);
        $this->assertTrue($lock->get());
        auth()->logout();
        $this->post('/admin/setup', $this->setupPayload(['email' => 'second@x.test']))->assertNotFound();
        $lock->release();
        $this->assertSame(1, User::count());
    }

    public function test_logout_ends_session(): void
    {
        $this->actingAs(User::factory()->create())->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_guest_html_request_redirects_to_login_with_next(): void
    {
        $this->get('/admin/badge')->assertRedirect('/admin/login?next=%2Fadmin%2Fbadge');
    }

    public function test_guest_json_request_gets_401_with_login_url(): void
    {
        $this->getJson('/admin/badge')->assertStatus(401)
            ->assertJsonPath('login', '/admin/login?next=%2Fadmin%2Fbadge')
            ->assertJsonStructure(['message', 'login']);
    }

    public function test_guest_json_post_uses_same_host_referer_as_next(): void
    {
        Route::middleware(['web', 'auth'])->post('/admin/_probe', fn () => 'ok');
        $this->postJson('/admin/_probe', [], ['Referer' => 'http://localhost/admin/orders/new'])
            ->assertStatus(401)->assertJsonPath('login', '/admin/login?next=%2Fadmin%2Forders%2Fnew');
        $this->postJson('/admin/_probe', [], ['Referer' => 'https://evil.example/admin/x'])
            ->assertStatus(401)->assertJsonPath('login', '/admin/login?next=%2Fadmin');
    }

    public function test_admin_pages_are_noindex(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/admin')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->post('/admin/logout');
        $this->get('/admin/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/admin/setup?token='.$this->tok)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
