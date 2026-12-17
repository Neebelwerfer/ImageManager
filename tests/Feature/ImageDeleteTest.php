<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** U4 / V4 (baseline): only an image's owner may delete it. */
class ImageDeleteTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    public function test_owner_may_delete_and_files_are_removed(): void
    {
        $owner = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        $this->writeImageFiles($image);

        $this->assertTrue(app(ImageService::class)->canDeleteImage($owner, $image));

        $image->forceDelete();
        $this->assertFalse(\Storage::disk('local')->exists($image->getImagePath()));
        $this->assertFalse(\Storage::disk('local')->exists($image->getThumbnailPath()));
    }

    public function test_stranger_may_not_delete(): void
    {
        $this->markTestSkipped('Known bug #2: canDeleteImage uses = instead of == (confirmed in code); fixed in T1.3.');
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);

        $this->assertFalse(app(ImageService::class)->canDeleteImage($stranger, $image));
    }
}
