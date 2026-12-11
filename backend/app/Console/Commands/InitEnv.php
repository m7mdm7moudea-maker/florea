<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/**
 * Runs in the cPanel deploy (.cpanel.yml) before migrate: generates APP_KEY and SETUP_TOKEN on the server
 * when they are empty, so no secret ever passes through git or chat. Never prints or overwrites a value.
 */
class InitEnv extends Command
{
    protected $signature = 'florea:init-env {--path= : Env file to fill (default: base_path(\'.env\'))}';

    protected $description = 'Generate APP_KEY and SETUP_TOKEN in .env when they are empty';

    public function handle(): int
    {
        $path = (string) ($this->option('path') ?: base_path('.env'));
        if (! is_file($path)) {
            $this->error("ملف .env مش موجود ({$path}). اعمله من .env.production.example على السيرفر الأول.");

            return self::FAILURE;
        }

        $contents = (string) file_get_contents($path);
        $filled = [];
        foreach ([
            'APP_KEY' => fn () => 'base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher'))),
            'SETUP_TOKEN' => fn () => Str::random(40),
        ] as $key => $make) {
            if ($this->isEmpty($contents, $key)) {
                $contents = $this->set($contents, $key, $make());
                $filled[] = $key;
            }
        }

        if ($filled) {
            file_put_contents($path, $contents, LOCK_EX);
        }
        @chmod($path, 0600); // no-op on Windows
        $this->info($filled ? 'اتولّد: '.implode(', ', $filled) : 'مفيش حاجة محتاجة تتولّد.');

        return self::SUCCESS;
    }

    /** A key is "empty" when absent or set to nothing (KEY=, KEY="", KEY=''). */
    private function isEmpty(string $contents, string $key): bool
    {
        if (! preg_match('/^'.preg_quote($key, '/').'=(.*?)\r?$/m', $contents, $m)) {
            return true;
        }

        return in_array(trim($m[1]), ['', '""', "''"], true);
    }

    private function set(string $contents, string $key, string $value): string
    {
        $pattern = '/^'.preg_quote($key, '/').'=.*?(\r?)$/m';
        if (preg_match($pattern, $contents)) {
            return (string) preg_replace_callback($pattern, fn ($m) => $key.'='.$value.$m[1], $contents, 1);
        }
        $sep = $contents === '' || str_ends_with($contents, "\n") ? '' : "\n";

        return $contents.$sep.$key.'='.$value."\n";
    }
}
