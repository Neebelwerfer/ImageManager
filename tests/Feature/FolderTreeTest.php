<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M5 V26-V28, V30: access through the root, rights per role, moving and deleting, demotion across the tree. */
class FolderTreeTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $service;
    private User $owner;
    private User $viewer;
    private User $contributor;
    private User $manager;
    private User $stranger;
    private Album $family;   // root
    private Album $y2025;    // Family / 2025
    private Album $holiday;  // Family / 2025 / Holiday

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AlbumService::class);
        [$this->owner, $this->viewer, $this->contributor, $this->manager, $this->stranger] = User::factory()->count(5)->create()->all();
        $this->family = $this->service->createRoot($this->owner, 'Family');
        $this->y2025 = $this->service->createSubfolder($this->owner, $this->family, '2025');
        $this->holiday = $this->service->createSubfolder($this->owner, $this->y2025, 'Holiday');
        $this->service->share($this->owner, $this->family, $this->viewer, AlbumRole::Viewer);
        $this->service->share($this->owner, $this->family, $this->contributor, AlbumRole::Contributor);
        $this->service->share($this->owner, $this->family, $this->manager, AlbumRole::Manager);
    }

    private function imageOf(User $user): Image
    {
        return Image::factory()->create(['owner_id' => $user->id]);
    }

    private function assertRefused(string $class, callable $action, string $why = ''): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $why . ' (got ' . $e::class . ': ' . $e->getMessage() . ')');

            return;
        }
        $this->fail('Expected ' . $class . '. ' . $why);
    }

    // ---- V26: sharing follows the root

    public function test_a_share_on_the_root_reaches_every_folder_and_image_of_the_tree_and_nobody_else(): void
    {
        $image = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $image, $this->holiday);

        foreach ([$this->viewer, $this->contributor, $this->manager] as $sharee) {
            $this->assertContains($image->uuid, Image::visibleTo($sharee->id)->pluck('uuid')->all());
            $this->assertEqualsCanonicalizing([$this->family->id, $this->y2025->id, $this->holiday->id], Album::accessibleBy($sharee->id)->pluck('id')->all());
        }
        $this->assertNotContains($image->uuid, Image::visibleTo($this->stranger->id)->pluck('uuid')->all());
        $this->assertSame([], Album::accessibleBy($this->stranger->id)->pluck('id')->all());
        $this->assertSame([$this->family->id], Album::accessibleBy($this->viewer->id)->roots()->pluck('id')->all(), 'the top-level list shows the root only');
    }

    public function test_unsharing_or_leaving_hides_the_whole_tree_at_once(): void
    {
        $image = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $image, $this->holiday);

        $this->service->removeParticipant($this->owner, $this->family, $this->viewer);
        $this->service->removeParticipant($this->contributor, $this->family, $this->contributor); // leaves

        foreach ([$this->viewer, $this->contributor] as $gone) {
            $this->assertNotContains($image->uuid, Image::visibleTo($gone->id)->pluck('uuid')->all());
            $this->assertSame([], Album::accessibleBy($gone->id)->pluck('id')->all());
            $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->createSubfolder($gone, $this->family, 'x'), 'no access = not found');
        }
    }

    public function test_another_tree_stays_invisible_and_images_filed_nowhere_stay_private(): void
    {
        $otherRoot = $this->service->createRoot($this->stranger, 'Private');
        $privateImage = $this->imageOf($this->stranger);
        $this->service->addImage($this->stranger, $privateImage, $otherRoot);
        $unfiled = $this->imageOf($this->owner);

        $this->assertNotContains($privateImage->uuid, Image::visibleTo($this->viewer->id)->pluck('uuid')->all());
        $this->assertNotContains($unfiled->uuid, Image::visibleTo($this->viewer->id)->pluck('uuid')->all());
        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->addImage($this->contributor, $this->imageOf($this->contributor), $otherRoot));
    }

    public function test_a_subfolder_cannot_be_shared_or_have_its_participants_changed(): void
    {
        $friend = User::factory()->create();

        $this->assertRefused(Exception::class, fn () => $this->service->share($this->owner, $this->y2025, $friend, AlbumRole::Viewer));
        $this->assertRefused(Exception::class, fn () => $this->service->changeRole($this->owner, $this->y2025, $this->viewer, AlbumRole::Manager));
        $this->assertRefused(Exception::class, fn () => $this->service->removeParticipant($this->owner, $this->y2025, $this->viewer));
        $this->assertSame(0, \App\Models\AlbumShare::where('album_id', $this->y2025->id)->count());
    }

    // ---- V27: roles inside a subfolder

    public function test_roles_inside_a_subfolder(): void
    {
        $mine = $this->imageOf($this->contributor);
        $viewersImage = $this->imageOf($this->viewer);

        $this->assertRefused(AuthorizationException::class, fn () => $this->service->addImage($this->viewer, $viewersImage, $this->holiday), 'viewer cannot add');
        $this->service->addImage($this->contributor, $mine, $this->holiday);
        $this->assertSame([$mine->uuid], $this->holiday->images()->pluck('images.uuid')->all());
        $this->assertRefused(AuthorizationException::class, fn () => $this->service->addImage($this->contributor, $this->imageOf($this->owner), $this->holiday), 'contributor adds only their own');

        foreach ([$this->viewer, $this->contributor] as $user) {
            $this->assertRefused(AuthorizationException::class, fn () => $this->service->createSubfolder($user, $this->holiday, 'Nope'));
            $this->assertRefused(AuthorizationException::class, fn () => $this->service->rename($user, $this->holiday, 'Renamed'));
            $this->assertRefused(AuthorizationException::class, fn () => $this->service->move($user, $this->holiday, $this->family));
            $this->assertRefused(AuthorizationException::class, fn () => $this->service->delete($user, $this->holiday));
        }
    }

    public function test_a_manager_shapes_the_whole_tree_and_new_subfolders_still_belong_to_the_tree_owner(): void
    {
        $made = $this->service->createSubfolder($this->manager, $this->family, 'By manager');
        $this->assertSame($this->owner->id, $made->owner_id, 'the stored owner is the tree owner, not the manager');
        $this->assertSame($this->family->id, $made->root_id);

        $this->service->rename($this->manager, $this->holiday, 'Summer'); // made by the owner
        $this->service->move($this->manager, $this->holiday, $this->family);
        $this->assertSame($this->family->id, $this->holiday->fresh()->parent_id);
        $this->service->delete($this->manager, $this->y2025);              // made by the owner
        $this->assertNull(Album::find($this->y2025->id));
        $this->assertSame('Summer', $this->holiday->fresh()->name, 'the moved folder survived its old parent');
    }

    public function test_only_the_owner_deletes_the_root_and_roots_are_not_renamed_by_strangers(): void
    {
        $this->assertRefused(AuthorizationException::class, fn () => $this->service->delete($this->manager, $this->family));
        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->rename($this->stranger, $this->family, 'Mine now'));
        $this->service->delete($this->owner, $this->family);
        $this->assertSame(0, Album::count());
    }

    // ---- V28: names, depth, moving, deleting

    public function test_sibling_names_are_unique_ignoring_case_but_the_same_name_elsewhere_is_fine(): void
    {
        $this->assertRefused(Exception::class, fn () => $this->service->createSubfolder($this->owner, $this->family, '2025'));
        $this->assertRefused(Exception::class, fn () => $this->service->createSubfolder($this->owner, $this->family, ' 2025 '));
        $this->assertRefused(Exception::class, fn () => $this->service->createRoot($this->owner, 'FAMILY'));
        $other = $this->service->createSubfolder($this->owner, $this->family, '2024');
        $this->assertRefused(Exception::class, fn () => $this->service->rename($this->owner, $other, '2025'));
        $this->service->rename($this->owner, $other, '2024'); // renaming to its own name is fine

        $this->assertNotNull($this->service->createSubfolder($this->owner, $other, '2025'), 'same name under another parent');
        $this->assertNotNull($this->service->createRoot($this->stranger, 'Family'), 'another owner may use the same root name');
        $this->assertRefused(Exception::class, fn () => $this->service->createRoot($this->owner, '   '));
    }

    public function test_depth_is_capped_on_create(): void
    {
        $folder = $this->holiday; // level 3
        foreach (range($this->holiday->depthLevel() + 1, Album::MAX_DEPTH_LEVELS) as $level) {
            $folder = $this->service->createSubfolder($this->owner, $folder, 'Level ' . $level);
        }
        $this->assertSame(Album::MAX_DEPTH_LEVELS, $folder->depthLevel());

        $this->assertRefused(Exception::class, fn () => $this->service->createSubfolder($this->owner, $folder, 'Too deep'));
    }

    public function test_move_rules(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $otherRoot = $this->service->createRoot($this->owner, 'Work');

        $this->service->move($this->owner, $this->holiday, $other);
        $this->assertSame($other->id, $this->holiday->fresh()->parent_id);
        $this->assertSame($this->family->id, $this->holiday->fresh()->root_id);

        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $this->y2025, $this->y2025), 'into itself');
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $other, $this->holiday), 'into a folder below it');
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $other, $otherRoot), 'into another tree');
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $this->family, $other), 'a root cannot become a subfolder');
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $otherRoot, $this->family));
    }

    public function test_move_refuses_a_name_clash_and_a_move_past_the_depth_cap_counts_the_folders_below(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $clash = $this->service->createSubfolder($this->owner, $other, '2025');
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $clash, $this->family), 'Family already has a 2025');

        // Family/Other/A/B/C is level 5; moving Family/2025 (with Holiday below, 2 levels) under C would reach level 7.
        $deep = $other;
        foreach (['A', 'B', 'C'] as $name) {
            $deep = $this->service->createSubfolder($this->owner, $deep, $name);
        }
        $this->assertSame(5, $deep->depthLevel());
        $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $this->y2025, $deep), 'subtree 2 levels + level 6 parent would be 8');
        $this->service->move($this->owner, $this->holiday, $deep); // a single folder at level 6 is allowed
        $this->assertSame(6, $this->holiday->fresh()->depthLevel());
    }

    public function test_delete_removes_subfolders_and_links_but_never_images_and_counts_for_the_confirm(): void
    {
        $image = $this->imageOf($this->owner);
        $this->service->addImage($this->owner, $image, $this->holiday);
        $this->service->addImage($this->owner, $image, $this->family);

        $this->assertSame(2, $this->service->subfolderCount($this->owner, $this->family));
        $this->assertSame(1, $this->service->subfolderCount($this->owner, $this->y2025));
        $this->assertSame(0, $this->service->subfolderCount($this->owner, $this->holiday));

        $this->service->delete($this->owner, $this->y2025);

        $this->assertNull(Album::find($this->holiday->id), 'subfolders go with it');
        $this->assertNotNull(Album::find($this->family->id));
        $this->assertSame([$this->family->id], \DB::table('album_images')->where('image_uuid', $image->uuid)->pluck('album_id')->all());
        $this->assertNotNull(Image::find($image->uuid));
    }

    // ---- V30: demotion and removal reach the whole tree

    public function test_demotion_removes_the_persons_images_from_every_folder_of_the_root_and_nothing_else(): void
    {
        $theirs1 = $this->imageOf($this->contributor);
        $theirs2 = $this->imageOf($this->contributor);
        $ownersImage = $this->imageOf($this->owner);
        $this->service->addImage($this->contributor, $theirs1, $this->family);
        $this->service->addImage($this->contributor, $theirs2, $this->holiday);
        $this->service->addImage($this->owner, $ownersImage, $this->holiday);
        $otherRoot = $this->service->createRoot($this->contributor, 'Mine');
        $this->service->addImage($this->contributor, $theirs1, $otherRoot);

        $this->service->changeRole($this->owner, $this->family, $this->contributor, AlbumRole::Viewer);

        $this->assertSame([], \DB::table('album_images')->whereIn('image_uuid', [$theirs1->uuid, $theirs2->uuid])->whereIn('album_id', [$this->family->id, $this->y2025->id, $this->holiday->id])->pluck('album_id')->all());
        $this->assertSame([$ownersImage->uuid], $this->holiday->images()->pluck('images.uuid')->all(), 'the owner\'s images stay');
        $this->assertSame([$theirs1->uuid], $otherRoot->images()->pluck('images.uuid')->all(), 'their own tree is not touched');
        $this->assertNotNull(Image::find($theirs1->uuid), 'the images themselves are untouched');
    }

    public function test_removing_a_manager_clears_their_images_in_the_whole_tree(): void
    {
        $image = $this->imageOf($this->manager);
        $this->service->addImage($this->manager, $image, $this->holiday);

        $this->service->removeParticipant($this->owner, $this->family, $this->manager);

        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $image->uuid)->count());
    }
}
