<?php

namespace Tests\Feature;

use Tests\TestCase;

class HostingTest extends TestCase
{
    public function test_health_route_is_up(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_root_redirects_to_admin(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_public_htaccess_survives_parent_store_htaccess(): void
    {
        $h = file_get_contents(public_path('.htaccess'));
        // the store's ~/florea/.htaccess leaks DirectoryIndex index.html and ErrorDocument 404 /index.html
        $this->assertStringContainsString('DirectoryIndex index.php', $h);
        $this->assertStringContainsString('ErrorDocument 404 default', $h);
        $this->assertStringContainsString('AddHandler application/x-httpd-ea-php83 .php .php8 .phtml', $h);
        $this->assertMatchesRegularExpression('/RewriteCond %\{HTTPS\} !=on/', $h);
    }

    public function test_timezone_is_cairo(): void
    {
        $this->assertSame('Africa/Cairo', config('app.timezone'));
    }
}
