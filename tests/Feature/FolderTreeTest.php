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

    /** Refused by exactly this rule: a refusal for another reason fails the test. */
    private function assertRefusedWith(string $message, callable $action, string $why = ''): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertSame($message, $e->getMessage(), $why . ' (got ' . $e::class . ')');

            return;
        }
        $this->fail('Expected the refusal "' . $message . '". ' . $why);
    }

    /** Lets a test prove the service alone keeps the name rule (RefreshDatabase rolls the drop back). */
    private function dropSiblingNameIndex(): void
    {
        \DB::statement('DROP INDEX IF EXISTS albums_sibling_name_unique');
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

        $this->assertRefusedWith(AlbumService::ROOT_ONLY_MESSAGE, fn () => $this->service->share($this->owner, $this->y2025, $friend, AlbumRole::Viewer));
        $this->assertRefusedWith(AlbumService::ROOT_ONLY_MESSAGE, fn () => $this->service->changeRole($this->owner, $this->y2025, $this->viewer, AlbumRole::Manager));
        $this->assertRefusedWith(AlbumService::ROOT_ONLY_MESSAGE, fn () => $this->service->removeParticipant($this->owner, $this->y2025, $this->viewer));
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
        $this->assertRefusedWith(AlbumService::nameTakenMessage('2025'), fn () => $this->service->createSubfolder($this->owner, $this->family, '2025'));
        $this->assertRefusedWith(AlbumService::nameTakenMessage('2025'), fn () => $this->service->createSubfolder($this->owner, $this->family, ' 2025 '));
        $this->assertRefusedWith(AlbumService::nameTakenMessage('FAMILY'), fn () => $this->service->createRoot($this->owner, 'FAMILY'));
        $other = $this->service->createSubfolder($this->owner, $this->family, '2024');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('2025'), fn () => $this->service->rename($this->owner, $other, '2025'));
        $this->service->rename($this->owner, $other, '2024'); // renaming to its own name is fine

        $this->assertNotNull($this->service->createSubfolder($this->owner, $other, '2025'), 'same name under another parent');
        $this->assertNotNull($this->service->createRoot($this->stranger, 'Family'), 'another owner may use the same root name');
        $this->assertRefusedWith('Folder name cannot be empty', fn () => $this->service->createRoot($this->owner, '   '));
    }

    public function test_without_the_database_index_the_service_alone_refuses_a_case_insensitive_clash_everywhere(): void
    {
        $this->dropSiblingNameIndex();
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $clash = $this->service->createSubfolder($this->owner, $other, 'holiday');

        $this->assertRefusedWith(AlbumService::nameTakenMessage('FAMILY'), fn () => $this->service->createRoot($this->owner, 'FAMILY'), 'createRoot');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('HOLIDAY'), fn () => $this->service->createSubfolder($this->owner, $this->y2025, 'HOLIDAY'), 'createSubfolder');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('oTHER'), fn () => $this->service->rename($this->owner, $this->y2025, 'oTHER'), 'rename');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('holiday'), fn () => $this->service->move($this->owner, $clash, $this->y2025), 'move');
        $this->assertSame(1, Album::where('parent_id', $this->y2025->id)->count());
    }

    public function test_names_that_only_look_different_in_hidden_ways_clash(): void
    {
        $this->dropSiblingNameIndex();
        $nfc = "Caf\u{00E9}";        // é as one code point
        $nfd = "Cafe\u{0301}";       // e + combining accent
        $cafe = $this->service->createSubfolder($this->owner, $this->family, $nfc);

        $this->assertRefusedWith(AlbumService::nameTakenMessage($nfc), fn () => $this->service->createSubfolder($this->owner, $this->family, $nfd), 'NFD is stored and compared as NFC');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('family'), fn () => $this->service->createRoot($this->owner, "family\u{00A0}"), 'a trailing no-break space is trimmed');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('Family'), fn () => $this->service->createRoot($this->owner, "\u{2003}Family\t"), 'other spaces and controls are trimmed');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('Family'), fn () => $this->service->createRoot($this->owner, "Fam\u{200B}ily"), 'a zero-width space is removed');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('Family'), fn () => $this->service->createRoot($this->owner, "\u{FEFF}Family"), 'a byte order mark is removed');
        $this->assertRefusedWith('Folder name cannot be empty', fn () => $this->service->createRoot($this->owner, "\u{200B}\u{00A0}"));

        $made = $this->service->createSubfolder($this->owner, $this->y2025, "Fam\u{200D}ily\u{00A0}");
        $this->assertSame('Family', $made->fresh()->name, 'the cleaned form is what is stored');
        $this->assertSame($nfc, $cafe->fresh()->name);
    }

    public function test_a_name_stored_before_the_cleaning_rules_still_counts_as_taken(): void
    {
        $this->dropSiblingNameIndex();
        Album::whereKey($this->holiday->id)->update(['name' => "Holiday\u{00A0}"]); // an old row

        $this->assertRefusedWith(AlbumService::nameTakenMessage('holiday'), fn () => $this->service->createSubfolder($this->owner, $this->y2025, 'holiday'));
    }

    // ---- Tree changes are judged on current data (M5 review round 1)

    public function test_move_judges_the_folder_by_its_current_name_not_the_loaded_model(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $this->service->createSubfolder($this->owner, $other, 'Holiday');
        $stale = Album::find($this->holiday->id);
        Album::whereKey($this->holiday->id)->update(['name' => 'Autumn']); // renamed in another tab

        $this->service->move($this->owner, $stale, $other);

        $this->assertSame($other->id, $this->holiday->fresh()->parent_id, 'no clash with Other/Holiday: the folder is called Autumn now');
        $this->assertSame('Autumn', $this->holiday->fresh()->name);
    }

    public function test_move_judges_the_depth_by_where_the_target_is_now(): void
    {
        $deep = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        foreach (['P', 'Q', 'R'] as $name) {
            $deep = $this->service->createSubfolder($this->owner, $deep, $name); // R is level 5
        }
        $target = $this->service->createSubfolder($this->owner, $this->family, 'Target'); // level 2 when loaded
        $stale = Album::find($target->id);
        Album::whereKey($target->id)->update(['parent_id' => $deep->id]); // moved to level 6 in another tab

        $this->assertRefusedWith(AlbumService::TOO_DEEP_MESSAGE, fn () => $this->service->move($this->owner, $this->y2025, $stale), '2025 + Holiday under a level 6 folder would reach level 8');
        $this->assertSame($this->family->id, $this->y2025->fresh()->parent_id);
    }

    public function test_rename_checks_the_siblings_of_the_current_parent(): void
    {
        $this->dropSiblingNameIndex();
        $stale = Album::find($this->holiday->id);
        Album::whereKey($this->holiday->id)->update(['parent_id' => $this->family->id]); // moved in another tab

        $this->assertRefusedWith(AlbumService::nameTakenMessage('2025'), fn () => $this->service->rename($this->owner, $stale, '2025'), 'Holiday now sits next to 2025');
        $this->assertSame('Holiday', $this->holiday->fresh()->name);
    }

    public function test_a_folder_deleted_meanwhile_is_not_found_by_rename_create_or_move(): void
    {
        $stale = Album::find($this->holiday->id);
        Album::whereKey($this->holiday->id)->delete();

        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->rename($this->owner, $stale, 'X'));
        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->createSubfolder($this->owner, $stale, 'X'));
        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->move($this->owner, $stale, $this->family));
    }

    public function test_a_new_root_and_its_root_id_are_written_together(): void
    {
        // The model sets root_id right after the insert; a failure there must not leave a folder without a root.
        Album::created(function (Album $album) {
            if ($album->name === 'Crash') throw new \RuntimeException('crash after the insert');
        });

        $this->assertRefused(\RuntimeException::class, fn () => $this->service->createRoot($this->owner, 'Crash'));
        $this->assertSame(0, Album::where('name', 'Crash')->count(), 'the insert was rolled back with it');
        $this->assertSame(0, Album::whereNull('root_id')->count());
    }

    public function test_depth_is_capped_on_create(): void
    {
        $folder = $this->holiday; // level 3
        foreach (range($this->holiday->depthLevel() + 1, Album::MAX_DEPTH_LEVELS) as $level) {
            $folder = $this->service->createSubfolder($this->owner, $folder, 'Level ' . $level);
        }
        $this->assertSame(Album::MAX_DEPTH_LEVELS, $folder->depthLevel());

        $this->assertRefusedWith(AlbumService::TOO_DEEP_MESSAGE, fn () => $this->service->createSubfolder($this->owner, $folder, 'Too deep'));
    }

    public function test_move_rules(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $otherRoot = $this->service->createRoot($this->owner, 'Work');

        $this->service->move($this->owner, $this->holiday, $other);
        $this->assertSame($other->id, $this->holiday->fresh()->parent_id);
        $this->assertSame($this->family->id, $this->holiday->fresh()->root_id);

        $this->assertRefusedWith(AlbumService::INTO_ITSELF_MESSAGE, fn () => $this->service->move($this->owner, $this->y2025, $this->y2025), 'into itself');
        $this->assertRefusedWith(AlbumService::INTO_ITSELF_MESSAGE, fn () => $this->service->move($this->owner, $other, $this->holiday), 'into a folder below it (Holiday sits in Other now)');
        $this->assertRefusedWith('A folder can only be moved inside its own tree', fn () => $this->service->move($this->owner, $other, $otherRoot), 'into another tree');
        $this->assertRefusedWith('A root folder cannot be moved', fn () => $this->service->move($this->owner, $this->family, $other), 'a root cannot become a subfolder');
        $this->assertRefusedWith('A root folder cannot be moved', fn () => $this->service->move($this->owner, $otherRoot, $this->family));
    }

    public function test_move_to_offers_exactly_the_targets_the_move_rules_allow(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $deep = $other;
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $deep = $this->service->createSubfolder($this->owner, $deep, $name); // Other/A/B/C/D: D is level 6
        }
        $levelOf = fn (Album $folder) => $folder->fresh()->depthLevel();

        // 2025 carries Holiday (one level below), so it fits under folders of level 4 at most.
        $targets = $this->service->movableTargets($this->owner, $this->y2025);
        $expected = Album::where('root_id', $this->family->id)->get()
            ->filter(fn (Album $f) => !in_array($f->id, [$this->family->id, $this->y2025->id, $this->holiday->id], true) && $levelOf($f) <= 4)
            ->pluck('id')->sort()->values()->all();
        $this->assertSame($expected, collect($targets)->sort()->values()->all(), 'not the parent, not itself or below, not too deep');
        $this->assertNotContains($this->family->id, $targets, 'the current parent is not offered');

        // Everything not offered (apart from the current parent, a no-op) is refused by move() itself.
        foreach (Album::where('root_id', $this->family->id)->pluck('id') as $id) {
            if (in_array($id, $targets, true) || $id === $this->family->id) continue;
            $this->assertRefused(Exception::class, fn () => $this->service->move($this->owner, $this->y2025, $id), 'folder ' . $id . ' is not offered, so it must be refused');
        }
        $this->assertSame($this->family->id, $this->y2025->fresh()->parent_id);
        $this->service->move($this->owner, $this->y2025, $targets[0]);
        $this->assertSame($targets[0], $this->y2025->fresh()->parent_id, 'an offered target is accepted');

        $this->assertSame([], $this->service->movableTargets($this->owner, $this->family), 'a root has nowhere to go');
        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->movableTargets($this->stranger, $this->holiday));
    }

    public function test_move_refuses_a_name_clash_and_a_move_past_the_depth_cap_counts_the_folders_below(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $clash = $this->service->createSubfolder($this->owner, $other, '2025');
        $this->assertRefusedWith(AlbumService::nameTakenMessage('2025'), fn () => $this->service->move($this->owner, $clash, $this->family), 'Family already has a 2025');

        // Family/Other/A/B/C is level 5; moving Family/2025 (with Holiday below, 2 levels) under C would reach level 7.
        $deep = $other;
        foreach (['A', 'B', 'C'] as $name) {
            $deep = $this->service->createSubfolder($this->owner, $deep, $name);
        }
        $this->assertSame(5, $deep->depthLevel());
        $this->assertRefusedWith(AlbumService::TOO_DEEP_MESSAGE, fn () => $this->service->move($this->owner, $this->y2025, $deep), 'subtree 2 levels under a level 5 parent would reach 7');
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

    public function test_removing_a_contributor_also_clears_their_trashed_images_in_subfolders(): void
    {
        $image = $this->imageOf($this->contributor);
        $this->service->addImage($this->contributor, $image, $this->holiday);
        $image->delete(); // in Recently deleted, link kept for a restore

        $this->service->removeParticipant($this->owner, $this->family, $this->contributor);

        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $image->uuid)->count(), 'a restore must not bring the link back');
    }
}
