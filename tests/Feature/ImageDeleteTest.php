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

    public function test_owner_may_delete_and_files_stay_for_the_grace_period(): void
    {
        $owner = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        $this->writeImageFiles($image);
        $service = app(ImageService::class);

        $this->assertTrue($service->canDeleteImage($owner, $image));
        $service->deleteImage($image);

        $this->assertTrue(Image::withTrashed()->find($image->uuid)->trashed());
        $this->assertTrue(Storage::disk('local')->exists($image->getImagePath()), 'files kept during grace period');
        $this->assertTrue(Storage::disk('local')->exists($image->getThumbnailPath()));
    }

    public function test_only_images_past_the_grace_period_are_purged_and_then_files_go(): void
    {
        $owner = User::factory()->create();
        $fresh = Image::factory()->create(['owner_id' => $owner->id]);
        $old = Image::factory()->create(['owner_id' => $owner->id]);
        $this->writeImageFiles($fresh);
        $this->writeImageFiles($old);
        $fresh->delete();
        $old->delete();
        Image::withTrashed()->whereKey($fresh->uuid)->update(['deleted_at' => now()->subDays(Image::SOFT_DELETE_GRACE_DAYS)->addMinutes(5)]);
        Image::withTrashed()->whereKey($old->uuid)->update(['deleted_at' => now()->subDays(Image::SOFT_DELETE_GRACE_DAYS)->subMinutes(5)]);

        $this->assertSame([$old->uuid], Image::pastGracePeriod()->pluck('uuid')->all());
        $this->assertSame(1, Image::purgeExpired());

        $this->assertNull(Image::withTrashed()->find($old->uuid));
        $this->assertFalse(Storage::disk('local')->exists($old->getImagePath()));
        $this->assertFalse(Storage::disk('local')->exists($old->getThumbnailPath()));
        $this->assertTrue(Storage::disk('local')->exists($fresh->getImagePath()), 'still inside the grace period');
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
