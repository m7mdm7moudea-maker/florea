<?php

namespace Tests\Feature\Api;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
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
}
