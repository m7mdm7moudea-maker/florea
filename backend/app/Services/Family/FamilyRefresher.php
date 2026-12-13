<?php

namespace App\Services\Family;

use App\Services\StorePages;
use App\Support\IndexNow;
use Illuminate\Support\Facades\Cache;

/** Pulls the copy when it is due, and rewrites the store's pages when what they show has changed (a save in the hub, or a date that passed). */
class FamilyRefresher
{
    public function __construct(private FamilySnapshot $snapshot, private FamilyView $view) {}

    public function run(bool $force = false): bool
    {
        $pulled = ($force || $this->snapshot->due()) && $this->snapshot->sync();
        $this->pages();

        return $pulled;
    }

    private function pages(): void
    {
        $row = $this->snapshot->row();
        // a store that never had anything to show has nothing to rewrite
        if (! config('florea.live_pages') || ($row['data'] === null && $row['shown_hash'] === null)) {
            return;
        }
        $hash = sha1((string) json_encode($this->view->forStore()));
        if ($hash === $row['shown_hash']) {
            return;
        }
        Cache::lock('family:pages', 120)->get(function () use ($hash) {
            IndexNow::submit(app(StorePages::class)->build((string) config('florea.store_dir'))['changed']);
            $this->snapshot->shown($hash);
        });
    }
}
