<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_photo_private(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $res = $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertCreated();

        $photo = $res->json('photo');
        $this->assertMatchesRegularExpression('#^pending/[A-Za-z0-9]{40}\.(jpg|png|webp)$#', $photo);
        Storage::disk('local')->assertExists('order-photos/'.$photo);
        Storage::disk('public')->assertMissing('order-photos/'.$photo);
        Storage::disk('public')->assertMissing($photo);
    }

    public function test_upload_rejects_big_or_non_image(): void
    {
        Storage::fake('local');
        $h = ['Accept' => 'application/json'];

        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')->size(6000)], $h)->assertStatus(422);
        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->create('a.jpg', 10, 'text/plain')], $h)->assertStatus(422);
        $this->post('/api/uploads', [], $h)->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploads_are_rate_limited(): void
    {
        Storage::fake('local');
        for ($i = 0; $i < 10; $i++) {
            $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertStatus(429);
    }

    public function test_uploads_have_daily_ip_and_global_caps(): void
    {
        Storage::fake('local');
        config(['florea.uploads.per_ip_per_day' => 2, 'florea.uploads.prune_lottery_percent' => 0]);
        $h = ['Accept' => 'application/json'];
        $up = fn () => $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], $h);
        $up()->assertCreated();
        $up()->assertCreated();
        $up()->assertStatus(429);
    }

    public function test_global_daily_cap(): void
    {
        Storage::fake('local');
        config(['florea.uploads.global_per_day' => 1, 'florea.uploads.prune_lottery_percent' => 0]);
        $h = ['Accept' => 'application/json'];
        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], $h)->assertCreated();
        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], $h)->assertStatus(429);
    }

    private function seedPending(string $name, int $daysOld): string
    {
        $path = 'order-photos/pending/'.$name;
        Storage::disk('local')->put($path, 'x');
        touch(Storage::disk('local')->path($path), now()->subDays($daysOld)->getTimestamp());

        return 'pending/'.$name;
    }

    public function test_prune_command_removes_only_old_unreferenced_files(): void
    {
        Storage::fake('local');
        $oldOrphan = $this->seedPending(str_repeat('a', 40).'.jpg', 5);
        $oldUsed = $this->seedPending(str_repeat('b', 40).'.jpg', 5);
        $fresh = $this->seedPending(str_repeat('c', 40).'.jpg', 1);
        $order = \App\Models\Order::factory()->create();
        $order->items()->create(['kind' => 'product', 'name_snapshot' => 'x', 'unit_price' => 1, 'qty' => 1, 'photo_path' => $oldUsed]);

        $this->artisan('florea:prune-uploads')->assertSuccessful();

        Storage::disk('local')->assertMissing('order-photos/'.$oldOrphan);
        Storage::disk('local')->assertExists('order-photos/'.$oldUsed);
        Storage::disk('local')->assertExists('order-photos/'.$fresh);
    }

    public function test_upload_lottery_prunes_old_orphans(): void
    {
        Storage::fake('local');
        config(['florea.uploads.prune_lottery_percent' => 100]);
        $orphan = $this->seedPending(str_repeat('d', 40).'.jpg', 9);

        $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();

        Storage::disk('local')->assertMissing('order-photos/'.$orphan);
    }

    public function test_pruner_failure_does_not_break_a_stored_upload(): void
    {
        Storage::fake('local');
        config(['florea.uploads.prune_lottery_percent' => 100]);
        $this->app->bind(\App\Services\UploadPruner::class, fn () => new class extends \App\Services\UploadPruner {
            public function prune(?int $days = null): int
            {
                throw new \RuntimeException('disk gone');
            }
        });

        $res = $this->post('/api/uploads', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();

        Storage::disk('local')->assertExists('order-photos/'.$res->json('photo'));
    }
}
