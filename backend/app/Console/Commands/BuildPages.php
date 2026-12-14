<?php

namespace App\Console\Commands;

use App\Services\StorePages;
use App\Support\IndexNow;
use Illuminate\Console\Command;
use Throwable;

class BuildPages extends Command
{
    protected $signature = 'florea:build-pages {--dir= : Folder that holds product.html (default: the store)}';

    protected $description = 'Write the store\'s product pages, sitemap.xml and llms.txt from the catalog';

    public function handle(StorePages $pages): int
    {
        $result = $pages->build($this->option('dir') ?: config('florea.store_dir'));
        $this->info("{$result['pages']} product page(s), {$result['collections']} category and occasion page(s), {$result['guides']} guide(s), ".count($result['changed'])." changed, {$result['removed']} removed.");

        try {
            IndexNow::submit($result['changed']);
        } catch (Throwable $e) { // a search engine being away must not fail a deploy
            $this->warn('IndexNow: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
