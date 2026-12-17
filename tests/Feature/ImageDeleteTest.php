<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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
        $service = app(ImageService::class);

        $this->assertTrue($service->canDeleteImage($owner, $image));
        $service->deleteImage($image);

        $this->assertTrue($image->fresh() === null || Image::withTrashed()->find($image->uuid)->trashed());
        $this->assertFalse(Storage::disk('local')->exists($image->getImagePath()));
        $this->assertFalse(Storage::disk('local')->exists($image->getThumbnailPath()));
    }

    public function test_stranger_may_not_delete(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);

        $this->assertFalse(app(ImageService::class)->canDeleteImage($stranger, $image));
        $this->assertSame($owner->id, $image->owner_id, 'check must not change the owner');
    }

    protected function tearDown(): void
    {
        foreach (Image::withTrashed()->get() as $image) {
            $this->deleteImageFiles($image);
        }
        parent::tearDown();
    }
}
