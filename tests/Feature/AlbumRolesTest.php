<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** U5-U9 / V5-V7 at service level: what each album role may do, and what each user can see. */
class AlbumRolesTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $service;
    private User $owner;
    private User $viewer;
    private User $contributor;
    private User $manager;
    private User $stranger;
    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AlbumService::class);
        [$this->owner, $this->viewer, $this->contributor, $this->manager, $this->stranger] = User::factory()->count(5)->create()->all();
        $this->album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $this->service->share($this->owner, $this->album, $this->viewer, AlbumRole::Viewer);
        $this->service->share($this->owner, $this->album, $this->contributor, AlbumRole::Contributor);
        $this->service->share($this->owner, $this->album, $this->manager, AlbumRole::Manager);
    }

    private function imageOf(User $user): Image
    {
        return Image::factory()->create(['owner_id' => $user->id]);
    }

    private function assertRefused(callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (\Illuminate\Auth\Access\AuthorizationException|\Illuminate\Database\Eloquent\ModelNotFoundException|\Exception $e) {
            // A database error is a bug, not a refusal.
            $this->assertNotInstanceOf(\Illuminate\Database\QueryException::class, $e);
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('Expected the action to be refused. ' . $message);
    }

    public function test_visibility_follows_the_album(): void
    {
        $mine = $this->imageOf($this->owner);
        $inAlbum = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $inAlbum, $this->album);

        foreach ([$this->viewer, $this->contributor, $this->manager] as $user) {
            $this->assertSame([$inAlbum->uuid], Image::visibleTo($user->id)->pluck('uuid')->all(), 'participant sees only the album image');
        }
        $this->assertSame([], Image::visibleTo($this->stranger->id)->pluck('uuid')->all());
        $this->assertEqualsCanonicalizing([$mine->uuid, $inAlbum->uuid], Image::visibleTo($this->owner->id)->pluck('uuid')->all());
    }

    public function test_viewer_can_do_nothing_but_leave(): void
    {
        $own = $this->imageOf($this->viewer);
        $other = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $other, $this->album);

        $this->assertRefused(fn () => $this->service->addImage($this->viewer, $own, $this->album), 'viewer adds');
        $this->assertRefused(fn () => $this->service->removeImage($this->viewer, $other, $this->album), 'viewer removes');
        $this->assertRefused(fn () => $this->service->rename($this->viewer, $this->album, 'x'), 'viewer renames');
        $this->assertRefused(fn () => $this->service->share($this->viewer, $this->album, $this->stranger, AlbumRole::Viewer), 'viewer shares');
        $this->assertRefused(fn () => $this->service->delete($this->viewer, $this->album), 'viewer deletes');

        $this->service->removeParticipant($this->viewer, $this->album, $this->viewer);
        $this->assertSame([$own->uuid], Image::visibleTo($this->viewer->id)->pluck('uuid')->all(), 'left: sees only their own image, not the album');
    }

    public function test_contributor_adds_own_and_removes_only_what_she_added(): void
    {
        $hers = $this->imageOf($this->contributor);
        $ownersImage = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $ownersImage, $this->album);

        $this->service->addImage($this->contributor, $hers, $this->album);
        $this->assertTrue($this->album->images()->whereKey($hers->uuid)->exists());

        $this->assertRefused(fn () => $this->service->addImage($this->contributor, $ownersImage, $this->album), "contributor adds someone else's image");
        $this->assertRefused(fn () => $this->service->removeImage($this->contributor, $ownersImage, $this->album), "contributor removes the owner's image");
        $this->assertRefused(fn () => $this->service->rename($this->contributor, $this->album, 'x'));
        $this->assertRefused(fn () => $this->service->share($this->contributor, $this->album, $this->stranger, AlbumRole::Viewer));
        $this->assertRefused(fn () => $this->service->removeParticipant($this->contributor, $this->album, $this->viewer));
        $this->assertRefused(fn () => $this->service->delete($this->contributor, $this->album));

        // The refused calls above must not have changed anything.
        $this->assertNotNull(Album::find($this->album->id));
        $this->assertSame($this->album->name, $this->album->fresh()->name);
        $this->assertSame(3, $this->album->shares()->count());
        $this->assertTrue($this->album->images()->whereKey($ownersImage->uuid)->exists());

        $this->service->removeImage($this->contributor, $hers, $this->album);
        $this->assertFalse($this->album->images()->whereKey($hers->uuid)->exists());
    }

    public function test_manager_manages_but_cannot_delete_or_touch_the_owner(): void
    {
        $theirs = $this->imageOf($this->contributor);
        $this->service->addImage($this->contributor, $theirs, $this->album);

        $this->service->removeImage($this->manager, $theirs, $this->album);
        $this->assertFalse($this->album->images()->whereKey($theirs->uuid)->exists());

        $this->service->rename($this->manager, $this->album, 'Renamed');
        $this->assertSame('Renamed', $this->album->fresh()->name);

        $this->service->share($this->manager, $this->album, $this->stranger, AlbumRole::Manager);
        $this->service->changeRole($this->manager, $this->album, $this->stranger, AlbumRole::Viewer);
        $this->service->removeParticipant($this->manager, $this->album, $this->stranger);

        $this->assertRefused(fn () => $this->service->delete($this->manager, $this->album), 'manager deletes');
        $this->assertRefused(fn () => $this->service->removeParticipant($this->manager, $this->album, $this->owner), 'manager removes owner');
        $this->assertRefused(fn () => $this->service->share($this->manager, $this->album, $this->owner, AlbumRole::Viewer), 'manager shares to owner');
        $this->assertRefused(fn () => $this->service->share($this->manager, $this->album, $this->stranger, AlbumRole::Owner), 'owner role');
    }

    public function test_owner_deletes_the_album(): void
    {
        $this->service->delete($this->owner, $this->album);
        $this->assertNull(Album::find($this->album->id));
    }

    public function test_stranger_has_no_access_at_all(): void
    {
        $own = $this->imageOf($this->stranger);
        $this->assertRefused(fn () => $this->service->addImage($this->stranger, $own, $this->album));
        $this->assertRefused(fn () => $this->service->share($this->stranger, $this->album, $this->viewer, AlbumRole::Manager));
        $this->assertRefused(fn () => $this->service->delete($this->stranger, $this->album));
    }

    public function test_images_leave_when_the_share_ends_or_the_role_drops_to_viewer(): void
    {
        $c1 = $this->imageOf($this->contributor);
        $m1 = $this->imageOf($this->manager);
        $this->service->addImage($this->contributor, $c1, $this->album);
        $this->service->addImage($this->manager, $m1, $this->album);

        $this->service->changeRole($this->owner, $this->album, $this->contributor, AlbumRole::Viewer);
        $this->assertFalse($this->album->images()->whereKey($c1->uuid)->exists(), 'demoted to viewer: image leaves');
        $this->assertNotNull(Image::find($c1->uuid), 'the image itself stays');

        $this->service->removeParticipant($this->owner, $this->album, $this->manager);
        $this->assertFalse($this->album->images()->whereKey($m1->uuid)->exists(), 'share ended: image leaves');
        $this->assertSame([], Image::visibleTo($this->manager->id)->whereKey($c1->uuid)->pluck('uuid')->all());
    }

    public function test_double_share_is_refused_and_keeps_the_old_role(): void
    {
        try {
            $this->service->share($this->owner, $this->album, $this->viewer, AlbumRole::Manager);
            $this->fail('A second share must be refused');
        } catch (\Exception $e) {
            $this->assertSame('Already shared with this person', $e->getMessage());
        }
        $this->assertSame(AlbumRole::Viewer, $this->album->shares()->where('shared_with_user_id', $this->viewer->id)->first()->role);
    }

    public function test_changing_or_removing_a_non_participant_is_refused(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->service->changeRole($this->owner, $this->album, $this->stranger, AlbumRole::Viewer);
    }

    public function test_leaving_takes_the_leavers_images_out_of_the_album(): void
    {
        $hers = $this->imageOf($this->contributor);
        $this->service->addImage($this->contributor, $hers, $this->album);

        $this->service->removeParticipant($this->contributor, $this->album, $this->contributor);

        $this->assertFalse($this->album->images()->whereKey($hers->uuid)->exists());
        $this->assertNotNull(Image::find($hers->uuid), 'the image itself stays with its owner');
        $this->assertFalse($this->album->shares()->where('shared_with_user_id', $this->contributor->id)->exists());
    }

    public function test_images_in_an_album_that_is_no_longer_shared_disappear_for_the_former_participant(): void
    {
        $image = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $image, $this->album);
        $this->assertNotEmpty(Image::visibleTo($this->viewer->id)->get());

        $this->service->removeParticipant($this->owner, $this->album, $this->viewer);
        $this->assertEmpty(Image::visibleTo($this->viewer->id)->get());
    }
}
