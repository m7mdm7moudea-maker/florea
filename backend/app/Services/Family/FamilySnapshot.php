<?php

namespace App\Services\Family;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * This store's copy of the hub's settings. Pages, the bag and orders read the copy only; the hub is asked behind a response,
 * by `php artisan family:sync`, or when the admin saves in the dashboard. A bad or failed answer never replaces a good copy.
 */
class FamilySnapshot
{
    private ?array $row = null;

    public function __construct(private FamilyHub $hub) {}

    /** The copy, or null when there is none, it is older than a day, or this store cannot use it (its own switch is off, a key is missing). */
    public function current(): ?array
    {
        if (! FamilyHub::ready() || ! \App\Models\Setting::current()->family_enabled) {
            return null;
        }
        $row = $this->row();
        $at = $row['fetched_at'];
        if ($at === null || $at->lt(CarbonImmutable::now()->subHours((int) config('family.max_age_hours')))) {
            return null;
        }

        return $row['data'];
    }

    /** @return array{data: ?array, fetched_at: ?CarbonImmutable, attempted_at: ?CarbonImmutable, error: ?string, shown_hash: ?string} */
    public function row(): array
    {
        if ($this->row !== null) {
            return $this->row;
        }
        $r = DB::table('family_snapshots')->find(1);
        $at = fn ($v) => $v ? CarbonImmutable::parse($v) : null;

        return $this->row = [
            'data' => $r && $r->data ? json_decode($r->data, true) : null,
            'fetched_at' => $at($r->fetched_at ?? null), 'attempted_at' => $at($r->attempted_at ?? null),
            'error' => $r->error ?? null, 'shown_hash' => $r->shown_hash ?? null,
        ];
    }

    public function due(): bool
    {
        if (! FamilyHub::ready() || ! \App\Models\Setting::current()->family_enabled) {
            return false;
        }
        $row = $this->row();
        $now = CarbonImmutable::now();

        return ($row['fetched_at'] === null || $row['fetched_at']->lte($now->subMinutes((int) config('family.refresh_minutes'))))
            && ($row['attempted_at'] === null || $row['attempted_at']->lte($now->subMinutes((int) config('family.retry_minutes'))));
    }

    /** Pulls a fresh copy. One pull at a time: when another is running this returns false at once. */
    public function sync(): bool
    {
        if (! FamilyHub::ready()) {
            return false;
        }

        return (bool) Cache::lock('family:sync', 30)->get(function () {
            try {
                $response = $this->hub->snapshot();
                $raw = $response->successful() ? FamilyHub::json($response) : null;
                if ($raw !== null && $this->store($raw)) {
                    return true;
                }
                $error = $response->successful() ? 'رد المحور شكله مش مفهوم' : 'المحور رد بـ '.$response->status();
            } catch (\Throwable) {
                $error = 'المحور مردّش';
            }
            $this->write(['attempted_at' => CarbonImmutable::now(), 'error' => $error]);

            return false;
        });
    }

    /** Keeps a snapshot the hub answered with (also the answer to a save). False when its shape is not the contract's. */
    public function store(array $raw): bool
    {
        $data = FamilyShape::snapshot($raw);
        if ($data === null) {
            return false;
        }
        $now = CarbonImmutable::now();
        $this->write(['version' => $data['version'], 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'fetched_at' => $now, 'attempted_at' => $now, 'error' => null]);

        return true;
    }

    public function shown(string $hash): void
    {
        $this->write(['shown_hash' => $hash]);
    }

    private function write(array $values): void
    {
        DB::table('family_snapshots')->updateOrInsert(['id' => 1], $values);
        $this->row = null;
    }
}
