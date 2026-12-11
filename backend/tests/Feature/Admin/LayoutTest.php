<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_is_arabic_rtl_with_arabic_logo_only(): void
    {
        $html = $this->actingAs(User::factory()->create())->get('/admin/more')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html);
        $this->assertStringContainsString('admin/logo-ar.svg', $html);
        $this->assertDoesNotMatchRegularExpression('/logo\/en|en\.svg|bilingual/', $html);
        foreach (['النهارده', 'الطلبات', 'المنتجات', 'المزيد'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertMatchesRegularExpression('/admin\.css\?v=\d+/', $html);
        $this->assertMatchesRegularExpression('/admin\.js\?v=\d+/', $html);
        $this->assertStringContainsString('name="csrf-token"', $html);
    }

    public function test_more_page_links_and_logout(): void
    {
        $html = $this->actingAs(User::factory()->create())->get('/admin/more')->assertOk()->getContent();

        foreach (['/admin/categories', '/admin/settings', '/admin/theme', '/admin/catalog-backup'] as $href) {
            $this->assertStringContainsString('href="'.url($href).'"', $html);
        }
        $this->assertStringContainsString('action="'.url('/admin/logout').'"', $html);
        $this->assertStringContainsString('تسجيل الخروج', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_more_requires_login(): void
    {
        $this->get('/admin/more')->assertRedirect();
    }

    public function test_admin_tokens_match_store_tokens(): void
    {
        $names = ['plum', 'ink', 'mauve', 'rose', 'blush', 'lilac', 'ivory', 'paper', 'cream', 'olive', 'muted', 'line', 'success', 'error', 'focus'];
        $store = $this->tokens((string) file_get_contents(base_path('../assets/css/style.css')), $names);
        $admin = $this->tokens((string) file_get_contents(public_path('admin/admin.css')), $names);

        $this->assertCount(count($names), $store);
        $this->assertSame($store, $admin);
    }

    public function test_empty_state_partial_has_text_and_cta(): void
    {
        $html = view('admin.partials.empty-state', ['text' => 'لسه مفيش منتجات', 'cta' => 'زوّد منتج', 'href' => '/admin/products/create'])->render();

        $this->assertStringContainsString('لسه مفيش منتجات', $html);
        $this->assertStringContainsString('زوّد منتج', $html);
        $this->assertStringContainsString('href="/admin/products/create"', $html);
    }

    public function test_status_badge_shows_word_and_tone(): void
    {
        $html = view('admin.partials.status-badge', ['status' => 'ready'])->render();
        $this->assertStringContainsString('badge--olive', $html);
        $this->assertStringContainsString('جاهز', $html);
        $x = \Illuminate\Support\Facades\Blade::render('<x-status-badge status="cancelled" />');
        $this->assertStringContainsString('badge--error', $x);
        $this->assertStringContainsString('اتلغى', $x);
    }

    public function test_admin_js_handles_expired_sessions_and_offline(): void
    {
        $js = (string) file_get_contents(public_path('admin/admin.js'));
        $this->assertMatchesRegularExpression('/401/', $js);
        $this->assertMatchesRegularExpression('/419/', $js);
        $this->assertStringContainsString('fa-draft:', $js);
        $this->assertStringContainsString('ماقدرناش نحفظ، النت ممكن يكون فصل', $js);
        $this->assertStringContainsString('رجّعنالك اللي كنت كاتبه', $js);
    }

    /** @return array<string, string> */
    private function tokens(string $css, array $names): array
    {
        $out = [];
        foreach ($names as $n) {
            if (preg_match('/--'.$n.':\s*(#[0-9A-Fa-f]{3,8})\b/', $css, $m)) {
                $out[$n] = strtolower($m[1]);
            }
        }

        return $out;
    }
}
