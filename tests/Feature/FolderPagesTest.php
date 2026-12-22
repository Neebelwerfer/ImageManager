<?php

namespace Tests\Feature;

use App\Livewire\Collection\Albums as FoldersPage;
use App\Livewire\Collection\Show\Collection as FolderPage;
use App\Livewire\Modal\Album\MoveFolder;
use App\Livewire\Modal\Album\Participants;
use App\Livewire\Modal\Image\CreateRelationClassification;
use App\Livewire\Modal\Manage\EditCollection;
use App\Models\Album;
use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M5 V31 (U21-U25): the Folders page, the folder page with breadcrumb and search, the folder modals, People on a subfolder. */
class FolderPagesTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $service;
    private User $owner;
    private User $viewer;
    private User $manager;
    private User $stranger;
    private Album $family;
    private Album $y2025;
    private Album $holiday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->service = app(AlbumService::class);
        [$this->owner, $this->viewer, $this->manager, $this->stranger] = User::factory()->count(4)->create()->all();
        $this->family = $this->service->createRoot($this->owner, 'Family');
        $this->y2025 = $this->service->createSubfolder($this->owner, $this->family, '2025');
        $this->holiday = $this->service->createSubfolder($this->owner, $this->y2025, 'Holiday');
        $this->service->share($this->owner, $this->family, $this->viewer, AlbumRole::Viewer);
        $this->service->share($this->owner, $this->family, $this->manager, AlbumRole::Manager);
    }

    private function taggedImage(string $tag, Album $into): Image
    {
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $image->tags()->attach(Tags::firstOrCreate(['name' => $tag]), ['added_by' => $this->owner->id]);
        $this->service->addImage($this->owner, $image, $into);

        return $image;
    }

    private function folderPage(User $user, Album $folder)
    {
        return Livewire::actingAs($user)->test(FolderPage::class, ['collectionType' => 'albums', 'collectionID' => $folder->id]);
    }

    // ---- Folders page

    public function test_folders_page_lists_roots_with_counts_and_not_subfolders(): void
    {
        $this->taggedImage('beach', $this->family);
        $this->service->createRoot($this->owner, 'Work');

        $page = Livewire::actingAs($this->owner)->test(FoldersPage::class);

        $page->assertSeeInOrder(['Family', '1 folder · 1 image'])->assertSee('Work')->assertSee('0 folders · 0 images')
            ->assertDontSee('2025')->assertDontSee('Holiday');
    }

    public function test_a_sharee_sees_the_shared_root_under_shared_with_me_and_a_stranger_sees_nothing(): void
    {
        Livewire::actingAs($this->viewer)->test(FoldersPage::class)->assertSee('Shared with me')->assertSee('Family')->assertSee('shared by ' . $this->owner->name);
        Livewire::actingAs($this->stranger)->test(FoldersPage::class)->assertDontSee('Family')->assertSee('No folders found');
    }

    public function test_folder_name_search_finds_subfolders_at_any_depth_with_their_path_and_only_in_reachable_trees(): void
    {
        $private = $this->service->createRoot($this->owner, 'Private');
        $this->service->createSubfolder($this->owner, $private, 'Holiday secrets');

        $found = Livewire::actingAs($this->viewer)->test(FoldersPage::class)->set('name', 'holi');
        $found->assertSee('Holiday')->assertSee('Family / 2025')->assertDontSee('Holiday secrets');

        Livewire::actingAs($this->owner)->test(FoldersPage::class)->set('name', 'holi')->assertSee('Holiday secrets')->assertSee('Holiday');
    }

    public function test_search_wildcards_are_taken_literally(): void
    {
        Livewire::actingAs($this->owner)->test(FoldersPage::class)->set('name', '%')->assertSee('No folders found');
    }

    // ---- Folder page

    public function test_folder_page_shows_breadcrumb_and_only_its_own_images(): void
    {
        $inFamily = $this->taggedImage('familytag', $this->family);
        $inHoliday = $this->taggedImage('deep', $this->holiday);

        $page = $this->folderPage($this->owner, $this->y2025);

        $page->assertDontSeeHtml('data-testid="folder-card"'); // subfolders live in the left tree, not in the image grid
        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->holiday->id]))->assertOk()
            ->assertSeeInOrder(['data-testid="breadcrumb"', 'Folders', 'Family', '2025', 'data-testid="breadcrumb-current"', 'Holiday'], false);
        $this->assertSame([], $page->instance()->images->pluck('uuid')->all(), '2025 holds no image itself');
        $this->assertSame([$inFamily->uuid], $this->folderPage($this->owner, $this->family)->instance()->images->pluck('uuid')->all());
        $this->assertSame([$inHoliday->uuid], $this->folderPage($this->owner, $this->holiday)->instance()->images->pluck('uuid')->all());
        $this->assertSame(['Family'], collect($page->instance()->breadcrumb)->pluck('name')->all());
    }

    public function test_a_sharee_reads_every_folder_of_the_tree_and_a_stranger_gets_404(): void
    {
        $this->taggedImage('deep', $this->holiday);

        $this->actingAs($this->viewer)->get(route('collection.type.show', ['albums', $this->holiday->id]))->assertOk()->assertSee('Holiday');
        $this->actingAs($this->stranger)->get(route('collection.type.show', ['albums', $this->holiday->id]))->assertNotFound();
    }

    public function test_search_inside_a_folder_covers_subfolder_names_and_tagged_images_below_and_nothing_outside(): void
    {
        $below = $this->taggedImage('beach', $this->holiday);
        $same = $this->taggedImage('beach', $this->family);
        $other = $this->service->createRoot($this->owner, 'Other');
        $this->taggedImage('beach', $other);
        $sibling = $this->service->createSubfolder($this->owner, $this->family, 'Beach trips');
        $this->taggedImage('mountain', $sibling);

        $page = $this->folderPage($this->owner, $this->family)->set('tags', 'bea');

        $this->assertEqualsCanonicalizing([$below->uuid, $same->uuid], $page->instance()->images->pluck('uuid')->all(), 'this folder and everything below, not the other tree, not other tags');

        $deep = $this->folderPage($this->owner, $this->family)->set('tags', 'holi');
        $this->assertSame([], $deep->instance()->images->pluck('uuid')->all(), 'no image carries that tag');

        $this->assertSame([$below->uuid], $this->folderPage($this->owner, $this->y2025)->set('tags', 'bea')->instance()->images->pluck('uuid')->all(), 'a search from 2025 sees only below 2025');
    }

    public function test_clearing_the_search_returns_to_the_folders_own_images(): void
    {
        $this->taggedImage('beach', $this->holiday);

        $page = $this->folderPage($this->owner, $this->family)->set('tags', 'bea');
        $this->assertCount(1, $page->instance()->images);
        $page->set('tags', '');

        $this->assertCount(0, $page->instance()->images);
    }

    public function test_folder_buttons_follow_the_role_and_are_the_same_in_the_toolbar(): void
    {
        // One button in the folder row for everyone with access; moving, renaming, people and delete live in its modal.
        foreach ([$this->owner, $this->manager, $this->viewer] as $user) {
            $this->folderPage($user, $this->y2025)->assertSeeHtml('data-testid="edit-folder"')->assertSee('Manage folder')->assertSeeHtml('data-testid="toolbar-collection"')
                ->assertDontSeeHtml('data-testid="move-folder"')->assertDontSeeHtml('data-testid="people-button"');
        }
    }

    public function test_search_and_select_sit_in_the_bar_right_above_the_grid(): void
    {
        $page = $this->folderPage($this->owner, $this->family);

        $page->assertSeeHtml('data-testid="toolbar-grid"')->assertSeeHtml('data-testid="select-images"')->assertSeeHtml('data-testid="folder-search"');
        $html = $page->html();
        $this->assertGreaterThan(strpos($html, 'data-testid="toolbar-collection"'), strpos($html, 'data-testid="toolbar-grid"'), 'the search bar comes after the folder row, directly above the grid');
        $this->assertStringNotContainsString('data-testid="select-images"', substr($html, strpos($html, 'data-testid="toolbar-images"'), strpos($html, 'data-testid="toolbar-collection"') - strpos($html, 'data-testid="toolbar-images"')));
    }

    // ---- The folder tree in the left bar

    private function treeOn(User $user, string $url)
    {
        return $this->actingAs($user)->get($url);
    }

    private function folderUrl(Album $folder, string $query = ''): string
    {
        return route('collection.type.show', ['albums', $folder->id]) . $query;
    }

    public function test_the_tree_lists_every_folder_of_the_reachable_trees_and_marks_the_open_one(): void
    {
        $this->taggedImage('beach', $this->holiday);
        $work = $this->service->createRoot($this->owner, 'Work');

        $page = $this->treeOn($this->owner, $this->folderUrl($this->holiday));

        $page->assertOk()->assertSeeHtml('data-testid="folder-tree"')->assertSeeInOrder(['Family', '2025', 'Holiday', 'Work'])
            ->assertDontSeeHtml('data-testid="tree-new-folder"')->assertDontSee('>1<', false); // no top button, no counts
        $this->assertSame(1, substr_count($page->getContent(), 'font-semibold" style="padding-left'), 'only the open folder is highlighted');
    }

    public function test_the_tree_shows_a_shared_tree_to_a_sharee_and_never_a_strangers_folders(): void
    {
        $secret = $this->service->createRoot($this->stranger, 'Secret place');

        $page = $this->treeOn($this->viewer, $this->folderUrl($this->y2025));

        $page->assertSeeHtml('data-testid="folder-tree"')->assertSee('Holiday')->assertDontSee('Secret place')
            ->assertDontSeeHtml('data-testid="tree-add-folder"'); // a viewer cannot shape the tree
        $manager = $this->treeOn($this->manager, $this->folderUrl($this->y2025));
        $this->assertSame(3, substr_count($manager->getContent(), 'data-testid="tree-add-folder"'), 'a + on Family, 2025 and Holiday');
        $this->assertSame(3, substr_count($this->treeOn($this->owner, $this->folderUrl($this->y2025))->getContent(), 'data-testid="tree-add-folder"'));
    }

    public function test_the_tree_is_on_the_folders_page_and_not_on_other_pages(): void
    {
        $this->treeOn($this->owner, route('collection.album'))->assertSeeHtml('data-testid="folder-tree"')->assertSee('Family');
        $this->treeOn($this->owner, route('collection'))->assertOk()->assertDontSeeHtml('data-testid="folder-tree"');
        $this->treeOn($this->owner, route('collection.category'))->assertOk()->assertDontSeeHtml('data-testid="folder-tree"');
    }

    public function test_no_plus_on_the_deepest_level_and_the_plus_opens_the_create_modal_for_that_folder(): void
    {
        $folder = $this->holiday;
        foreach (range($this->holiday->depthLevel() + 1, Album::MAX_DEPTH_LEVELS) as $level) {
            $folder = $this->service->createSubfolder($this->owner, $folder, 'Level ' . $level);
        }

        $html = $this->treeOn($this->owner, $this->folderUrl($folder))->getContent();

        $this->assertSame(Album::MAX_DEPTH_LEVELS - 1, substr_count($html, 'data-testid="tree-add-folder"'), 'six levels, the sixth cannot hold a subfolder');
        $this->assertStringContainsString("'parentId': {$this->holiday->id}", $html);
    }

    public function test_a_search_narrows_the_tree_to_the_matching_branches_below_the_open_folder(): void
    {
        $this->service->createSubfolder($this->owner, $this->family, 'Unrelated');
        $this->service->createSubfolder($this->owner, $this->y2025, 'Beach day');

        $plain = $this->treeOn($this->owner, $this->folderUrl($this->family));
        $plain->assertSee('Unrelated')->assertSee('Beach day');

        $narrowed = $this->treeOn($this->owner, $this->folderUrl($this->family, '?tags=BEACH'));
        $narrowed->assertSee('Beach day')->assertSee('2025')->assertDontSee('Unrelated')->assertDontSee('Holiday');
    }

    public function test_the_page_tells_the_tree_when_a_search_is_run(): void
    {
        $this->folderPage($this->owner, $this->family)->set('tags', 'holi')->call('filter')->assertDispatched('folderSearchChanged', text: 'holi');
    }

    // ---- Paging

    public function test_the_paging_bar_is_at_the_bottom_with_short_text_and_hidden_for_one_page(): void
    {
        foreach (range(1, 21) as $i) {
            $this->taggedImage('many', $this->family);
        }

        $page = $this->folderPage($this->owner, $this->family);
        $page->assertSeeHtml('data-testid="pagination-status"')->assertSee('Page 1 of 2')->assertDontSee('Showing');
        $page->call('nextPage')->assertSee('Page 2 of 2');

        $this->folderPage($this->owner, $this->y2025)->assertDontSeeHtml('data-testid="pagination"');
    }

    public function test_back_goes_to_the_parent_folder_and_from_a_root_to_the_folders_page(): void
    {
        $this->folderPage($this->owner, $this->holiday)->call('goBack')->assertRedirect(route('collection.type.show', ['albums', $this->y2025->id]));
        $this->folderPage($this->owner, $this->family)->call('goBack')->assertRedirect(route('collection.album'));
    }

    // ---- Modals

    public function test_new_folder_modal_creates_under_the_parent_and_shows_the_clash_message(): void
    {
        $modal = Livewire::actingAs($this->manager)->test(CreateRelationClassification::class, ['type' => 'album', 'parentId' => $this->y2025->id])->set('name', 'Autumn')->call('save');
        $modal->assertHasNoErrors();
        $made = Album::where('name', 'Autumn')->firstOrFail();
        $this->assertSame([$this->y2025->id, $this->family->id, $this->owner->id], [$made->parent_id, $made->root_id, $made->owner_id]);

        Livewire::actingAs($this->owner)->test(CreateRelationClassification::class, ['type' => 'album', 'parentId' => $this->y2025->id])->set('name', 'AUTUMN')->call('save')->assertHasErrors('name');
        Livewire::actingAs($this->viewer)->test(CreateRelationClassification::class, ['type' => 'album', 'parentId' => $this->y2025->id])->set('name', 'Nope')->call('save')->assertHasErrors('name');
        $this->assertSame(0, Album::where('name', 'Nope')->count());
    }

    public function test_new_top_level_folder_goes_through_the_service_rules(): void
    {
        Livewire::actingAs($this->owner)->test(CreateRelationClassification::class, ['type' => 'album'])->set('name', 'family')->call('save')->assertHasErrors('name');
        Livewire::actingAs($this->owner)->test(CreateRelationClassification::class, ['type' => 'album'])->set('name', 'Friends')->call('save')->assertHasNoErrors();
        $this->assertNull(Album::where('name', 'Friends')->first()->parent_id);
    }

    public function test_edit_modal_shows_how_many_subfolders_go_with_a_delete_and_who_may_delete(): void
    {
        $owner = Livewire::actingAs($this->owner)->test(EditCollection::class, ['collectionId' => $this->family->id, 'collectionType' => 'album']);
        $owner->assertSeeHtml('Delete &quot;Family&quot; and its 2 subfolders? Images stay in your library.');

        $managerOnSub = Livewire::actingAs($this->manager)->test(EditCollection::class, ['collectionId' => $this->y2025->id, 'collectionType' => 'album']);
        $managerOnSub->assertSeeHtml('and its 1 subfolder?')->assertSeeHtml('data-testid="edit-delete"');
        Livewire::actingAs($this->manager)->test(EditCollection::class, ['collectionId' => $this->family->id, 'collectionType' => 'album'])->assertDontSeeHtml('data-testid="edit-delete"');
    }

    public function test_edit_modal_deletes_a_subfolder_for_a_manager_and_reports_a_rename_clash(): void
    {
        $this->service->createSubfolder($this->owner, $this->y2025, 'Autumn');
        $modal = Livewire::actingAs($this->manager)->test(EditCollection::class, ['collectionId' => $this->holiday->id, 'collectionType' => 'album']);
        $modal->set('name', 'autumn')->call('save')->assertHasErrors('name');
        $this->assertSame('Holiday', $this->holiday->fresh()->name);

        $modal->call('delete');
        $this->assertNull(Album::find($this->holiday->id));
        $this->assertNotNull(Album::find($this->y2025->id));
    }

    private function manageModal(User $user, Album $folder)
    {
        return Livewire::actingAs($user)->test(EditCollection::class, ['collectionId' => $folder->id, 'collectionType' => 'album']);
    }

    public function test_manage_folder_modal_holds_rename_people_and_delete_for_a_manager(): void
    {
        $modal = $this->manageModal($this->manager, $this->y2025);

        $modal->assertSee('Manage folder')->assertSeeHtml('data-testid="folder-name-input"')->assertSeeHtml('data-testid="folder-save"')
            ->assertSeeHtml('data-testid="people"')->assertSee($this->viewer->email)->assertSeeHtml('data-testid="people-through-root"')->assertSeeHtml('data-testid="edit-delete"');
        $modal->set('name', 'Renamed')->call('save')->assertHasNoErrors()->assertDispatched('folderChanged');
        $this->assertSame('Renamed', $this->y2025->fresh()->name);
    }

    public function test_move_to_is_in_the_manage_modal_for_subfolders_of_owner_and_manager_only(): void
    {
        $this->manageModal($this->owner, $this->y2025)->assertSeeHtml('data-testid="move-folder"');
        $this->manageModal($this->manager, $this->y2025)->assertSeeHtml('data-testid="move-folder"');
        $this->manageModal($this->viewer, $this->y2025)->assertDontSeeHtml('data-testid="move-folder"');
        $this->manageModal($this->owner, $this->family)->assertDontSeeHtml('data-testid="move-folder"'); // roots stay roots
    }

    public function test_manage_folder_modal_on_a_root_lets_the_owner_invite_and_delete_but_a_manager_neither_delete(): void
    {
        $this->manageModal($this->owner, $this->family)->assertSeeHtml('wire:submit.prevent="invite"')->assertSeeHtml('data-testid="edit-delete"')->assertDontSee('Leave folder');
        $this->manageModal($this->manager, $this->family)->assertSeeHtml('wire:submit.prevent="invite"')->assertDontSeeHtml('data-testid="edit-delete"')->assertSee('Leave folder');
    }

    public function test_a_viewer_sees_the_people_and_can_leave_but_not_rename_or_delete(): void
    {
        $modal = $this->manageModal($this->viewer, $this->family);

        $modal->assertSeeHtml('data-testid="people"')->assertSee($this->owner->email)->assertSee('Leave folder')
            ->assertDontSeeHtml('data-testid="folder-name-input"')->assertDontSeeHtml('data-testid="folder-save"')->assertDontSeeHtml('data-testid="edit-delete"')->assertDontSeeHtml('wire:submit.prevent="invite"');
        $modal->set('name', 'Hacked')->call('save')->assertHasErrors('name');
        $this->assertSame('Family', $this->family->fresh()->name);
    }

    public function test_move_modal_lists_the_tree_without_the_folder_itself_and_its_descendants_and_moves(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $this->service->createRoot($this->owner, 'Elsewhere');

        $modal = Livewire::actingAs($this->owner)->test(MoveFolder::class, ['folderId' => $this->y2025->id]);
        $modal->assertSee('Family')->assertSee('Other')->assertDontSee('Holiday')->assertDontSee('Elsewhere')->assertDontSeeHtml('>2025<');

        $modal->call('moveTo', $other->id)->assertHasNoErrors()->assertRedirect(route('collection.type.show', ['albums', $this->y2025->id]));
        $this->assertSame($other->id, $this->y2025->fresh()->parent_id);
    }

    public function test_move_modal_reports_a_refused_move_and_refuses_viewers(): void
    {
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $this->service->createSubfolder($this->owner, $other, '2025'); // clash after the move

        Livewire::actingAs($this->owner)->test(MoveFolder::class, ['folderId' => $this->y2025->id])->call('moveTo', $other->id)->assertHasErrors('move');
        $this->assertSame($this->family->id, $this->y2025->fresh()->parent_id);

        Livewire::actingAs($this->viewer)->test(MoveFolder::class, ['folderId' => $this->y2025->id])->call('moveTo', $other->id)->assertHasErrors('move');
        $this->assertSame($this->family->id, $this->y2025->fresh()->parent_id);
    }

    public function test_people_on_a_subfolder_is_read_only_and_names_the_root(): void
    {
        $modal = Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->holiday->id]);

        $modal->assertSeeHtml('data-testid="people-through-root"')->assertSee('Shared through Family')->assertSee($this->viewer->email)
            ->assertDontSeeHtml('wire:submit.prevent="invite"')->assertDontSee('Leave folder');
        $modal->call('changeRole', $this->viewer->id, 'manager');
        $this->assertSame(AlbumRole::Viewer, \App\Models\AlbumShare::where('album_id', $this->family->id)->where('shared_with_user_id', $this->viewer->id)->first()->role);
    }

    public function test_people_on_a_root_still_works_and_the_sidebar_says_folders(): void
    {
        Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->family->id])->assertSeeHtml('wire:submit.prevent="invite"')->assertDontSeeHtml('data-testid="people-through-root"');
        $this->actingAs($this->owner)->get(route('collection.album'))->assertOk()->assertSee('Folders')->assertDontSee('>Albums<', false);
    }

    public function test_manage_page_lists_every_owned_folder_with_its_path(): void
    {
        $this->actingAs($this->owner)->get(route('manage.albums'))->assertOk()->assertSee('Family')->assertSee('Holiday')->assertSee('Family / 2025 /');
    }
}
