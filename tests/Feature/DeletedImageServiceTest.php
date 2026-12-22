<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\ImageTraits;
use App\Models\Tags;
use App\Models\Traits;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\DeletedImageService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M4 U17-U20 at service level: who can list, restore and delete deleted images, and what a restore brings back. */
class DeletedImageServiceTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    private DeletedImageService $service;
    private User $owner;
    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DeletedImageService::class);
        $this->owner = User::factory()->create();
        $this->stranger = User::factory()->create();
    }

    private function deletedImage(User $owner, int $hoursAgo = 1): Image
    {
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        $this->writeImageFiles($image);
        $image->delete();
        Image::withTrashed()->whereKey($image->uuid)->update(['deleted_at' => now()->subHours($hoursAgo)]);

        return $image;
    }

    public function test_lists_only_my_deleted_images_inside_the_grace_period_newest_first(): void
    {
        $older = $this->deletedImage($this->owner, 5);
        $newer = $this->deletedImage($this->owner, 1);
        $this->deletedImage($this->owner, Image::SOFT_DELETE_GRACE_DAYS * 24 + 1); // past the limit
        $this->deletedImage($this->stranger, 1);
        Image::factory()->create(['owner_id' => $this->owner->id]); // not deleted

        $this->assertSame([$newer->uuid, $older->uuid], $this->service->listFor($this->owner)->pluck('uuid')->all());
        $this->assertSame([], $this->service->listFor(User::factory()->create())->pluck('uuid')->all());
    }

    public function test_the_grace_limit_is_exact_with_a_frozen_clock(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
        try {
            $image = Image::factory()->create(['owner_id' => $this->owner->id]);
            $image->delete();
            $limit = now()->subDays(Image::SOFT_DELETE_GRACE_DAYS);

            Image::withTrashed()->whereKey($image->uuid)->update(['deleted_at' => $limit->copy()->addSecond()]);
            $this->assertSame([$image->uuid], $this->service->listFor($this->owner)->pluck('uuid')->all(), 'one second inside the limit: restorable');
            $this->assertSame([], Image::pastGracePeriod()->pluck('uuid')->all());

            Image::withTrashed()->whereKey($image->uuid)->update(['deleted_at' => $limit]);
            $this->assertSame([], $this->service->listFor($this->owner)->pluck('uuid')->all(), 'exactly at the limit: no longer restorable');
            $this->assertSame([$image->uuid], Image::pastGracePeriod()->pluck('uuid')->all(), '...and ready for the purge, never both');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_an_image_restored_in_between_is_never_force_deleted(): void
    {
        $image = $this->deletedImage($this->owner, 1);
        $this->assertCount(1, $this->service->listFor($this->owner)->get());

        $this->service->restore($this->owner, [$image->uuid]);

        $this->assertFalse(Image::forceDeleteIfStillDeleted($image->uuid), 'Delete now after a restore removes nothing');
        $this->assertSame(0, $this->service->deleteNow($this->owner, [$image->uuid]));
        $this->assertNotNull(Image::find($image->uuid));
        $this->assertTrue(Storage::disk('local')->exists($image->getImagePath()), 'files of the live image are untouched');

        // The purge and the admin loop go through the same check.
        $old = $this->deletedImage($this->owner, Image::SOFT_DELETE_GRACE_DAYS * 24 * 60 + 5);
        $this->assertTrue(Image::forceDeleteIfStillDeleted($old->uuid, pastGracePeriodOnly: true), 'past the limit: removed');
        $young = $this->deletedImage($this->owner, 5);
        $this->assertFalse(Image::forceDeleteIfStillDeleted($young->uuid, pastGracePeriodOnly: true), 'a purge never removes an image still inside the grace period');
        $this->assertNotNull(Image::withTrashed()->find($young->uuid));
    }

    public function test_removing_for_good_clears_the_cached_thumbnail(): void
    {
        $image = $this->deletedImage($this->owner, 1);
        Cache::put('thumbnail-' . $image->uuid, 'old bytes', 3600);

        $this->service->deleteNow($this->owner, [$image->uuid]);

        $this->assertFalse(Cache::has('thumbnail-' . $image->uuid));
    }

    public function test_ids_beyond_the_cap_are_ignored(): void
    {
        $image = $this->deletedImage($this->owner, 1);
        $junk = array_map(fn () => (string) Str::uuid(), range(1, 1000));

        $this->assertSame(0, $this->service->restore($this->owner, [...$junk, $image->uuid])['restored'], 'the 1001st id is past the cap');
        $this->assertSame(1, $this->service->restore($this->owner, [$image->uuid, ...$junk])['restored']);
    }

    public function test_restore_brings_back_category_tags_and_albums_i_can_still_use(): void
    {
        $category = ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $tag = Tags::factory()->create();
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $image = Image::factory()->create(['owner_id' => $this->owner->id, 'category_id' => $category->id]);
        $image->tags()->attach($tag->id, ['added_by' => $this->owner->id]);
        app(AlbumService::class)->addImage($this->owner, $image, $album);
        $image->delete();

        $this->assertNull(Image::find($image->uuid));
        $result = $this->service->restore($this->owner, [$image->uuid]);

        $this->assertSame(['restored' => 1, 'dropped_albums' => []], $result);
        $restored = Image::find($image->uuid);
        $this->assertNotNull($restored);
        $this->assertSame($category->id, $restored->category_id);
        $this->assertSame([$tag->id], $restored->tags()->pluck('tags.id')->all());
        $this->assertSame([$album->id], $restored->albums()->pluck('albums.id')->all());
        $this->assertContains($image->uuid, Image::visibleTo($this->owner->id)->pluck('uuid')->all());
    }

    public function test_demotion_while_an_image_is_deleted_removes_its_link_at_once_so_restore_has_nothing_to_drop(): void
    {
        $albumOwner = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $albumOwner->id, 'name' => 'Holiday']);
        $albums = app(AlbumService::class);
        $albums->share($albumOwner, $album, $this->owner, AlbumRole::Contributor);
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $albums->addImage($this->owner, $image, $album);
        $image->delete();

        // M5 review: the demotion clears the person's trashed images too, not only live ones.
        $albums->changeRole($albumOwner, $album, $this->owner, AlbumRole::Viewer);
        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $image->uuid)->count(), 'the link goes with the demotion');

        $result = $this->service->restore($this->owner, [$image->uuid]);

        $this->assertSame(['restored' => 1, 'dropped_albums' => []], $result);
        $this->assertNotNull(Image::find($image->uuid), 'the image itself is back');
    }

    public function test_restore_still_drops_a_left_over_link_the_person_may_no_longer_use_and_names_it(): void
    {
        $albumOwner = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $albumOwner->id, 'name' => 'Holiday']);
        $albums = app(AlbumService::class);
        $albums->share($albumOwner, $album, $this->owner, AlbumRole::Viewer);
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $image->delete();
        // A link left from before the demotion cleanup reached trashed images (written directly: no rule allows it now).
        \DB::table('album_images')->insert(['album_id' => $album->id, 'image_uuid' => $image->uuid, 'added_by' => $this->owner->id]);

        $result = $this->service->restore($this->owner, [$image->uuid]);

        $this->assertSame(['restored' => 1, 'dropped_albums' => ['Holiday']], $result);
        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $image->uuid)->count());
    }

    public function test_restore_into_a_subfolder_follows_the_role_on_its_root(): void
    {
        $albumOwner = User::factory()->create();
        $albums = app(AlbumService::class);
        $root = $albums->createRoot($albumOwner, 'Family');
        $sub = $albums->createSubfolder($albumOwner, $root, '2025');
        $albums->share($albumOwner, $root, $this->owner, AlbumRole::Contributor);

        $kept = Image::factory()->create(['owner_id' => $this->owner->id]);
        $albums->addImage($this->owner, $kept, $sub);
        $kept->delete();
        $this->assertSame(['restored' => 1, 'dropped_albums' => []], array_intersect_key($this->service->restore($this->owner, [$kept->uuid]), ['restored' => 1, 'dropped_albums' => 1]));
        $this->assertSame(1, \DB::table('album_images')->where('image_uuid', $kept->uuid)->count(), 'a contributor keeps the subfolder link');

        $dropped = Image::factory()->create(['owner_id' => $this->owner->id]);
        $dropped->delete();
        $albums->changeRole($albumOwner, $root, $this->owner, AlbumRole::Viewer);
        // A left-over link (the demotion itself now clears trashed images too), written directly.
        \DB::table('album_images')->insert(['album_id' => $sub->id, 'image_uuid' => $dropped->uuid, 'added_by' => $this->owner->id]);
        $result = $this->service->restore($this->owner, [$dropped->uuid]);
        $this->assertSame(['Family / 2025'], $result['dropped_albums'], 'the full path, since two folders may share a name');
        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $dropped->uuid)->count());
    }

    public function test_restore_after_the_album_was_deleted_and_after_a_contributor_stays_contributor(): void
    {
        $albumOwner = User::factory()->create();
        $keptAlbum = Album::factory()->create(['owner_id' => $albumOwner->id, 'name' => 'Kept']);
        $goneAlbum = Album::factory()->create(['owner_id' => $this->owner->id]);
        $albums = app(AlbumService::class);
        $albums->share($albumOwner, $keptAlbum, $this->owner, AlbumRole::Contributor);
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $albums->addImage($this->owner, $image, $keptAlbum);
        $albums->addImage($this->owner, $image, $goneAlbum);
        $image->delete();
        $albums->delete($this->owner, $goneAlbum);

        $result = $this->service->restore($this->owner, [$image->uuid]);

        $this->assertSame([], $result['dropped_albums']);
        $this->assertSame([$keptAlbum->id], Image::find($image->uuid)->albums()->pluck('albums.id')->all());
    }

    public function test_restore_ignores_other_peoples_live_unknown_and_expired_images_and_is_safe_twice(): void
    {
        $theirs = $this->deletedImage($this->stranger, 1);
        $live = Image::factory()->create(['owner_id' => $this->owner->id]);
        $expired = $this->deletedImage($this->owner, Image::SOFT_DELETE_GRACE_DAYS * 24 + 2);
        $mine = $this->deletedImage($this->owner, 2);

        $result = $this->service->restore($this->owner, [$theirs->uuid, $live->uuid, $expired->uuid, 'not-a-uuid', $mine->uuid]);
        $this->assertSame(1, $result['restored']);
        $this->assertTrue(Image::withTrashed()->find($theirs->uuid)->trashed(), 'someone else\'s image stays deleted');
        $this->assertTrue(Image::withTrashed()->find($expired->uuid)->trashed());

        $this->assertSame(0, $this->service->restore($this->owner, [$mine->uuid])['restored'], 'second time: nothing to do');
    }

    public function test_restore_backfills_traits_made_while_the_image_was_deleted(): void
    {
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $old = Traits::factory()->create(['owner_id' => $this->owner->id, 'default' => '3']);
        ImageTraits::create(['image_uuid' => $image->uuid, 'trait_id' => $old->id, 'owner_id' => $this->owner->id, 'value' => '7']);
        $image->delete();
        $made = Traits::factory()->create(['owner_id' => $this->owner->id, 'default' => '4']);
        $someoneElses = Traits::factory()->create(['owner_id' => $this->stranger->id]);

        $this->service->restore($this->owner, [$image->uuid]);

        $values = ImageTraits::where('image_uuid', $image->uuid)->pluck('value', 'trait_id')->all();
        $this->assertSame([$old->id => '7', $made->id => '4'], $values, 'kept value stays, new trait gets its default, others\' traits are not added');
        $this->assertArrayNotHasKey($someoneElses->id, $values);
    }

    public function test_delete_now_removes_rows_and_files_for_my_deleted_images_only(): void
    {
        $mine = $this->deletedImage($this->owner, 1);
        $theirs = $this->deletedImage($this->stranger, 1);
        $live = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->writeImageFiles($live);

        $this->assertSame(1, $this->service->deleteNow($this->owner, [$mine->uuid, $theirs->uuid, $live->uuid, 'junk']));

        $this->assertNull(Image::withTrashed()->find($mine->uuid));
        foreach ([$mine->getImagePath(), $mine->getThumbnailPath(), $mine->getOriginalImagePath()] as $path) {
            $this->assertFalse(Storage::disk('local')->exists($path));
        }
        $this->assertNotNull(Image::withTrashed()->find($theirs->uuid), 'another user\'s deleted image is untouched');
        $this->assertTrue(Storage::disk('local')->exists($theirs->getImagePath()));
        $this->assertNotNull(Image::find($live->uuid), 'a live image is never deleted this way');
        $this->assertSame(0, $this->service->deleteNow($this->owner, [$mine->uuid]), 'twice is harmless');
    }
}
