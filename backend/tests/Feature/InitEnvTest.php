<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class InitEnvTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'florea-env-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function values(): array
    {
        $out = [];
        foreach (file($this->file, FILE_IGNORE_NEW_LINES) as $line) {
            if (str_contains($line, '=')) {
                [$k, $v] = explode('=', $line, 2);
                $out[$k] = $v;
            }
        }

        return $out;
    }

    public function test_init_env_fills_only_empty_values(): void
    {
        file_put_contents($this->file, "APP_NAME=Florea\nAPP_KEY=\nSETUP_TOKEN=\nDB_PASSWORD=keep\n");

        $code = Artisan::call('florea:init-env', ['--path' => $this->file]);
        $first = file_get_contents($this->file);
        $v = $this->values();

        $this->assertSame(0, $code);
        $this->assertStringStartsWith('base64:', $v['APP_KEY']);
        $this->assertSame(40, strlen($v['SETUP_TOKEN']));
        $this->assertSame('keep', $v['DB_PASSWORD']);
        $this->assertSame('Florea', $v['APP_NAME']);

        $output = Artisan::output();
        $this->assertStringNotContainsString($v['APP_KEY'], $output);
        $this->assertStringNotContainsString($v['SETUP_TOKEN'], $output);
        $this->assertStringNotContainsString('keep', $output);

        // second run changes nothing and prints no secret either
        Artisan::call('florea:init-env', ['--path' => $this->file]);
        $this->assertSame($first, file_get_contents($this->file));
        $this->assertStringNotContainsString($v['APP_KEY'], Artisan::output());
    }

    public function test_init_env_appends_missing_keys(): void
    {
        file_put_contents($this->file, "APP_NAME=Florea\n");

        Artisan::call('florea:init-env', ['--path' => $this->file]);
        $v = $this->values();

        $this->assertStringStartsWith('base64:', $v['APP_KEY']);
        $this->assertSame(40, strlen($v['SETUP_TOKEN']));
    }

    public function test_init_env_keeps_existing_values_and_comments(): void
    {
        file_put_contents($this->file, "# note\nAPP_KEY=base64:abc\nSETUP_TOKEN=tok\n");

        Artisan::call('florea:init-env', ['--path' => $this->file]);

        $this->assertSame("# note\nAPP_KEY=base64:abc\nSETUP_TOKEN=tok\n", file_get_contents($this->file));
    }

    public function test_init_env_fails_without_env_file(): void
    {
        $missing = $this->file.'-nope';

        $this->assertSame(1, Artisan::call('florea:init-env', ['--path' => $missing]));
        $this->assertFileDoesNotExist($missing);
        $this->assertStringContainsString('.env', Artisan::output());
    }
}
