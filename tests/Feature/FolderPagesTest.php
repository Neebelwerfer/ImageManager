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
use Tests\Support\BuildsFamilyTree;
use Tests\TestCase;

/** M5 V31 (U21-U25): the Folders page, the folder page with breadcrumb and search, the folder modals, People on a subfolder. */
class FolderPagesTest extends TestCase
{
    use BuildsFamilyTree;
    use RefreshDatabase;

    private AlbumService $service;
    private User $owner;
    private User $viewer;
    private User $manager;
    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AlbumService::class);
        [$this->owner, $this->viewer, $this->manager, $this->stranger] = User::factory()->count(4)->create()->all();
        $this->buildFamilyTree($this->service, $this->owner);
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

    /** The ids the page's grid would list (the page's grid parameters sent to the list endpoint). */
    private function listed($page): array
    {
        return $this->getJson(route('grid.list', $page->viewData('gridConfig')['params']))->assertOk()->json('ids');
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

    public function test_folder_cards_show_their_cover_as_a_plain_lazy_image(): void
    {
        $cover = $this->taggedImage('beach', $this->family);

        $this->actingAs($this->owner)->get(route('collection.album'))->assertOk()
            ->assertSee('loading="lazy" decoding="async" src="' . url('thumbnail/' . $cover->uuid) . '"', false);
    }

    public function test_folders_page_draws_again_when_a_modal_changed_a_folder(): void
    {
        $page = Livewire::actingAs($this->owner)->test(FoldersPage::class)->assertDontSee('Brand New');
        // The browser sends the event only to components that say they listen to it.
        $this->assertContains('folderChanged', $page->effects['listeners'] ?? []);
        $this->service->createRoot($this->owner, 'Brand New');

        $page->dispatch('folderChanged')->assertSee('Brand New');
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

        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->holiday->id]))->assertOk()
            ->assertSeeInOrder(['data-testid="breadcrumb"', 'Family', '2025', 'data-testid="breadcrumb-current"', 'Holiday'], false);
        $this->assertStringNotContainsString('href="' . route('collection.album') . '"', $this->breadcrumbHtml($this->holiday), 'the breadcrumb starts at the root folder, not at Folders');
        $this->assertStringNotContainsString('/', trim(strip_tags($this->breadcrumbHtml($this->family))), 'a root folder has nothing before it');
        $this->assertSame([], $this->listed($page), '2025 holds no image itself');
        $this->assertSame([$inFamily->uuid], $this->listed($this->folderPage($this->owner, $this->family)));
        $this->assertSame([$inHoliday->uuid], $this->listed($this->folderPage($this->owner, $this->holiday)));
        $this->assertSame(['Family'], collect($page->instance()->breadcrumb)->pluck('name')->all());
    }

    /** The HTML of the breadcrumb bar of a folder page. */
    private function breadcrumbHtml(Album $folder): string
    {
        $html = $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $folder->id]))->getContent();
        $start = strpos($html, '>', strpos($html, 'data-testid="breadcrumb"')) + 1; // inside the bar, after its opening tag

        return substr($html, $start, strpos($html, '</nav>', $start) - $start);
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

        $page = $this->folderPage($this->owner, $this->family)->set('tags', 'bea')->call('filter');

        $this->assertEqualsCanonicalizing([$below->uuid, $same->uuid], $this->listed($page), 'this folder and everything below, not the other tree, not other tags');

        $deep = $this->folderPage($this->owner, $this->family)->set('tags', 'holi')->call('filter');
        $this->assertSame([], $this->listed($deep), 'no image carries that tag');

        $this->assertSame([$below->uuid], $this->listed($this->folderPage($this->owner, $this->y2025)->set('tags', 'bea')->call('filter')), 'a search from 2025 sees only below 2025');
    }

    public function test_clearing_the_search_returns_to_the_folders_own_images(): void
    {
        $this->taggedImage('beach', $this->holiday);

        $page = $this->folderPage($this->owner, $this->family)->set('tags', 'bea')->call('filter');
        $this->assertCount(1, $this->listed($page));
        $page->set('tags', '')->call('filter');

        $this->assertCount(0, $this->listed($page));
    }

    public function test_folder_buttons_follow_the_role(): void
    {
        $contributor = User::factory()->create();
        $this->service->share($this->owner, $this->family, $contributor, AlbumRole::Contributor);

        // One button in the folder row for everyone with access; what its modal offers depends on the role.
        foreach ([$this->owner, $this->manager, $contributor, $this->viewer] as $user) {
            $this->folderPage($user, $this->y2025)->assertSeeHtml('data-testid="edit-folder"')->assertSee('Manage folder');
        }

        // [rename form, Move to..., Delete, invite form on the root] per role, on the subfolder 2025 and on the root.
        $expected = [
            'owner' => [$this->owner, true, true, true, true],
            'manager' => [$this->manager, true, true, true, true],
            'contributor' => [$contributor, false, false, false, false],
            'viewer' => [$this->viewer, false, false, false, false],
        ];
        foreach ($expected as $role => [$user, $rename, $move, $delete, $invite]) {
            $sub = $this->manageModal($user, $this->y2025);
            $sub->assertSeeHtml('data-testid="people"');
            $this->assertSame($rename, str_contains($sub->html(), 'data-testid="folder-name-input"'), $role . ': rename');
            $this->assertSame($move, str_contains($sub->html(), 'data-testid="move-folder"'), $role . ': move');
            $this->assertSame($delete, str_contains($sub->html(), 'data-testid="edit-delete"'), $role . ': delete subfolder');

            $root = $this->manageModal($user, $this->family);
            $this->assertSame($invite, str_contains($root->html(), 'wire:submit.prevent="invite"'), $role . ': invite on the root');
            $this->assertSame($role === 'owner', str_contains($root->html(), 'data-testid="edit-delete"'), $role . ': only the owner deletes the root');
            $this->assertSame($role !== 'owner', str_contains($root->html(), 'Leave folder'), $role . ': everyone but the owner may leave');
        }
    }

    public function test_an_empty_folder_with_subfolders_points_to_them(): void
    {
        $this->folderPage($this->owner, $this->y2025)->assertSee('This folder has no images of its own.');
        $this->folderPage($this->owner, $this->holiday)->assertSee('No images in this folder yet.')->assertDontSee('no images of its own');
        $this->folderPage($this->owner, $this->y2025)->set('tags', 'nothing')->assertSee('No images match this search.')->assertDontSee('no images of its own');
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
            ->assertDontSee('>1<', false); // no counts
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

    public function test_the_page_has_an_endless_grid_not_a_paging_bar_and_tells_it_the_list(): void
    {
        foreach (range(1, 21) as $i) {
            $this->taggedImage('many', $this->family);
        }

        $page = $this->folderPage($this->owner, $this->family);

        $page->assertSeeHtml('data-grid-header')->assertSeeHtml('data-testid="grid-sentinel"')->assertSeeHtml('data-testid="single-view"')
            ->assertDontSeeHtml('data-testid="pagination"');
        $this->assertSame(['source' => 'album', 'id' => $this->family->id, 'tags' => '', 'view' => 'folder', 'sort' => 'taken', 'dir' => 'desc'], $page->viewData('gridConfig')['params']);
        $this->assertCount(21, $this->listed($page), 'all 21 are in the list; the browser draws them in chunks');
    }

    public function test_the_category_page_asks_for_its_category(): void
    {
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $page = Livewire::actingAs($this->owner)->test(FolderPage::class, ['collectionType' => 'categories', 'collectionID' => $category->id]);

        $this->assertSame(['source' => 'category', 'id' => $category->id, 'tags' => '', 'sort' => 'taken', 'dir' => 'desc'], $page->viewData('gridConfig')['params']);
    }

    public function test_text_typed_but_not_submitted_never_changes_what_the_grid_is_given(): void
    {
        // The search box travels with every request (a bulk action, a refresh). If the config attribute changed with it,
        // Alpine would build a new grid and the ticks and the scroll extent would be lost.
        $page = $this->folderPage($this->owner, $this->family);
        $first = $page->viewData('gridConfig')['params'];

        $page->set('tags', 'typed')->call('$refresh');
        $this->assertSame($first, $page->viewData('gridConfig')['params']);

        $page->call('filter');
        $this->assertSame('typed', $page->viewData('gridConfig')['params']['tags'], 'Search applies it');
    }

    public function test_a_search_or_a_change_makes_the_grid_reload(): void
    {
        $page = $this->folderPage($this->owner, $this->family)->set('tags', ' beach ')->call('filter');

        $page->assertDispatched('grid-reload', params: ['source' => 'album', 'id' => $this->family->id, 'tags' => 'beach', 'view' => 'folder', 'sort' => 'taken', 'dir' => 'desc'], clearSelection: true);
        $page->dispatch('imageDeleted', uuid: 'x')->assertDispatched('grid-reload', keepExtent: true);
    }

    /**
     * M11: after a change (bulk action, delete, folder change) every grid page reloads with the grid's OWN params. The page's
     * params would carry search text that was typed but not submitted, and the list would quietly turn into that search.
     */
    public function test_after_a_change_every_grid_page_reloads_with_the_grids_own_params(): void
    {
        $image = $this->taggedImage('beach', $this->family);
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $ownParams = fn (string $event, array $params) => !array_key_exists('params', $params) && $params['keepExtent'] === true && $params['clearSelection'] === true;

        $folder = $this->folderPage($this->owner, $this->family)->set('tags', 'typed but not searched');
        $folder->call('setCategoryOfSelected', [$image->uuid], $category->id)->assertDispatched('grid-reload', $ownParams);
        $folder->dispatch('imageDeleted', uuid: $image->uuid)->assertDispatched('grid-reload', $ownParams);
        $folder->dispatch('folderChanged')->assertDispatched('grid-reload', $ownParams);

        Livewire::actingAs($this->owner)->test(FolderPage::class, ['collectionType' => 'categories', 'collectionID' => $category->id])
            ->set('tags', 'typed')->call('setCategoryOfSelected', [$image->uuid], null)->assertDispatched('grid-reload', $ownParams);

        Livewire::actingAs($this->owner)->test(\App\Livewire\Collection\Images::class)
            ->set('tags', 'typed')->call('addSelectedToFolder', [$image->uuid], $this->y2025->id)->assertDispatched('grid-reload', $ownParams);

        $image->delete();
        Livewire::actingAs($this->owner)->test(\App\Livewire\Collection\Deleted::class)
            ->call('restore', [$image->uuid])->assertDispatched('grid-reload', $ownParams);

        // A submitted search is a new list: that one does send the page's params.
        $folder->call('filter')->assertDispatched('grid-reload', fn (string $event, array $params) => $params['params']['tags'] === 'typed but not searched');
    }
    public function test_back_goes_to_the_parent_folder_and_from_a_root_to_the_folders_page(): void
    {
        $this->folderPage($this->owner, $this->holiday)->call('goBack')->assertRedirect(route('collection.type.show', ['albums', $this->y2025->id]));
        $this->folderPage($this->owner, $this->family)->call('goBack')->assertRedirect(route('collection.album'));
    }

    public function test_up_is_an_in_app_navigation_not_a_full_page_load(): void
    {
        // The browser's navigation rule (resources/js/Images/NavigationRule.js) sees only in-app navigations through livewire:navigate.
        $this->assertTrue($this->folderPage($this->owner, $this->holiday)->call('goBack')->effects['redirectUsingNavigate'] ?? false);
        $this->assertTrue($this->folderPage($this->owner, $this->family)->call('goBack')->effects['redirectUsingNavigate'] ?? false);
    }

    // ---- Modals

    public function test_the_up_button_names_the_folder_above_and_a_root_goes_to_the_folders_page(): void
    {
        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->holiday->id]))->assertOk()
            ->assertSeeInOrder(['data-testid="back-button"', '↑', '2025'], false)->assertSee('Open 2025');
        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->family->id]))->assertOk()
            ->assertSeeInOrder(['data-testid="back-button"', '↑', 'Folders'], false)->assertSee('Open the Folders page');
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $this->actingAs($this->owner)->get(route('collection.type.show', ['categories', $category->id]))->assertOk()->assertDontSee('↑');
    }

    public function test_the_phone_folders_button_tells_the_list_which_folder_is_open(): void
    {
        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->y2025->id]))->assertOk()
            ->assertSee('folderId: ' . $this->y2025->id, false)->assertSee('Select Folder')->assertDontSee('>Folders</button>', false);
        Livewire::actingAs($this->owner)->test(\App\Livewire\Modal\Album\FolderBrowser::class, ['folderId' => $this->y2025->id])
            ->assertSeeHtml('data-testid="folder-picker"')->assertSeeHtml('hereId')->assertSee('Select Folder')->assertSee('(open now)', false);
        $this->assertMatchesRegularExpression('/hereId.{1,16}:' . $this->y2025->id . '\b/', Livewire::actingAs($this->owner)->test(\App\Livewire\Modal\Album\FolderBrowser::class, ['folderId' => $this->y2025->id])->html());
    }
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
        $owner->assertSeeHtml('Delete &quot;Family&quot; and its 2 subfolders? Images are not deleted.');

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
        $this->assertSame([$other->id], array_column($modal->viewData('targets'), 'id'), 'not Family (its parent now), not itself, not Holiday below it, not another tree');
        $modal->assertSee('Other')->assertDontSee('Holiday')->assertDontSee('Elsewhere')->assertDontSeeHtml('>2025<');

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

        $modal->assertSeeHtml('data-testid="people-through-root"')->assertSee('Shared through')->assertSee($this->viewer->email)
            ->assertDontSeeHtml('wire:submit.prevent="invite"')->assertDontSee('Leave folder');

        // A forged call is refused by the root-only rule itself (not by a missing share row on the subfolder).
        $modal->call('changeRole', $this->viewer->id, 'manager')->assertHasErrors(['email' => AlbumService::ROOT_ONLY_MESSAGE]);
        $this->assertSame(AlbumRole::Viewer, \App\Models\AlbumShare::where('album_id', $this->family->id)->where('shared_with_user_id', $this->viewer->id)->first()->role);

        // Even a stray share row on the subfolder (no rule writes one) must not be changeable or removable there.
        $stray = \App\Models\AlbumShare::create(['album_id' => $this->holiday->id, 'shared_with_user_id' => $this->stranger->id, 'role' => AlbumRole::Viewer]);
        $modal->call('changeRole', $this->stranger->id, 'manager')->assertHasErrors(['email' => AlbumService::ROOT_ONLY_MESSAGE]);
        $modal->call('remove', $this->stranger->id)->assertHasErrors(['email' => AlbumService::ROOT_ONLY_MESSAGE]);
        $this->assertSame(AlbumRole::Viewer, $stray->fresh()->role);
    }

    public function test_the_root_name_on_a_subfolder_links_to_the_root_for_owner_and_sharee(): void
    {
        $rootUrl = route('collection.type.show', ['albums', $this->family->id]);
        foreach ([$this->owner, $this->viewer] as $user) {
            Livewire::actingAs($user)->test(Participants::class, ['albumId' => $this->holiday->id])
                ->assertSeeHtml('data-testid="people-root-link"')->assertSeeHtml('href="' . $rootUrl . '"')->assertSeeHtml('wire:navigate')
                ->assertSeeHtml("Livewire.dispatch('closeModal')");
        }
        Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->family->id])->assertDontSeeHtml('data-testid="people-root-link"');
    }

    public function test_a_forged_leave_on_a_subfolder_gives_a_message_and_keeps_the_share(): void
    {
        Livewire::actingAs($this->viewer)->test(Participants::class, ['albumId' => $this->holiday->id])
            ->call('leave')->assertHasErrors(['email' => AlbumService::ROOT_ONLY_MESSAGE])->assertNoRedirect();
        $this->assertTrue(\App\Models\AlbumShare::where('album_id', $this->family->id)->where('shared_with_user_id', $this->viewer->id)->exists());

        Livewire::actingAs($this->owner)->test(Participants::class, ['albumId' => $this->family->id])
            ->call('leave')->assertHasErrors('email')->assertNoRedirect();

        Livewire::actingAs($this->viewer)->test(Participants::class, ['albumId' => $this->family->id])
            ->call('leave')->assertHasNoErrors()->assertRedirect(route('collection.album'));
        $this->assertFalse(\App\Models\AlbumShare::where('album_id', $this->family->id)->where('shared_with_user_id', $this->viewer->id)->exists());
    }

    // ---- The Manage folder / Edit category modal re-reads what it edits

    public function test_a_category_of_another_user_cannot_be_renamed_or_deleted_by_tampering(): void
    {
        $mine = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id, 'name' => 'Mine']);
        $theirs = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->stranger->id, 'name' => 'Theirs']);
        $modal = Livewire::actingAs($this->owner)->test(EditCollection::class, ['collectionId' => $mine->id, 'collectionType' => 'category']);

        foreach (['collectionID' => $theirs->id, 'collection' => $theirs, 'collectionType' => 'album'] as $property => $value) {
            try {
                $modal->set($property, $value);
            } catch (\Throwable) {
                // Refused outright (locked or no such public property): that is fine too.
            }
        }
        $modal->set('name', 'Hacked')->call('save');
        try {
            $modal->call('delete');
        } catch (\Throwable) {
        }

        $this->assertSame('Theirs', $theirs->fresh()?->name, 'the other user\'s category is untouched and still there');
        $this->assertNotNull(\App\Models\ImageCategory::find($theirs->id));
    }

    public function test_the_modal_says_so_when_the_folder_or_category_is_gone(): void
    {
        $modal = $this->manageModal($this->owner, $this->holiday);
        Album::whereKey($this->holiday->id)->delete(); // deleted in another tab

        $modal->call('delete')->assertHasErrors(['name' => 'This folder no longer exists.'])->assertSee('This folder no longer exists.')->assertNotDispatched('closeModal');
        $modal->set('name', 'Again')->call('save')->assertHasErrors(['name' => 'This folder no longer exists.']);

        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id, 'name' => 'Cats']);
        $edit = Livewire::actingAs($this->owner)->test(EditCollection::class, ['collectionId' => $category->id, 'collectionType' => 'category']);
        $category->delete();
        $edit->set('name', 'Dogs')->call('save')->assertHasErrors(['name' => 'This category no longer exists.']);
    }

    // ---- Image Details: adding to a folder and showing where an image is filed

    public function test_details_add_to_folder_ignores_a_viewer_only_tree_and_a_strangers_folder(): void
    {
        $image = Image::factory()->create(['owner_id' => $this->viewer->id]);
        $own = $this->service->createRoot($this->viewer, 'My own');
        $strangers = $this->service->createRoot($this->stranger, 'Private');
        $details = Livewire::actingAs($this->viewer)->test(\App\Livewire\Modal\Image\Details::class, ['imageUuid' => $image->uuid]);

        $details->call('albumSelected', $this->holiday->id)->call('albumSelected', $strangers->id);
        $this->assertSame(0, \DB::table('album_images')->where('image_uuid', $image->uuid)->count(), 'a viewer may not file into the tree, nobody into a stranger\'s folder');

        $details->call('albumSelected', $own->id);
        $this->assertSame([$own->id], \DB::table('album_images')->where('image_uuid', $image->uuid)->pluck('album_id')->all(), 'their own folder works');
    }

    public function test_details_lists_folders_by_their_full_path_and_says_folder(): void
    {
        $image = $this->taggedImage('beach', $this->holiday);
        $other = $this->service->createSubfolder($this->owner, $this->family, 'Other');
        $twin = $this->service->createSubfolder($this->owner, $other, 'Holiday');
        $this->service->addImage($this->owner, $image, $twin);

        Livewire::actingAs($this->owner)->test(\App\Livewire\Modal\Image\Details::class, ['imageUuid' => $image->uuid])
            ->assertSee('Family / 2025 / Holiday')->assertSee('Family / Other / Holiday')
            ->assertSeeHtml('title="Remove from folder"')->assertDontSee('Remove from album');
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

    /** Queries made while rendering, for comparing two pages that differ only in how deep their folders sit. */
    private function queriesFor(callable $render): int
    {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $render();
        $count = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        return $count;
    }

    public function test_folder_paths_cost_the_same_queries_however_deep_the_folders_sit(): void
    {
        // Two owners with five matching folders each: one flat (all children of the root), one a chain six levels deep.
        [$flatOwner, $deepOwner] = User::factory()->count(2)->create()->all();
        $flatRoot = $this->service->createRoot($flatOwner, 'Root');
        $deep = $this->service->createRoot($deepOwner, 'Root');
        foreach (range(1, 5) as $i) {
            $this->service->createSubfolder($flatOwner, $flatRoot, 'Match ' . $i);
            $deep = $this->service->createSubfolder($deepOwner, $deep, 'Match ' . $i);
        }

        $search = fn (User $user) => fn () => Livewire::actingAs($user)->test(FoldersPage::class, ['name' => 'match']);
        $this->assertSame($this->queriesFor($search($flatOwner)), $this->queriesFor($search($deepOwner)), 'Folders page search');
        Livewire::actingAs($deepOwner)->test(FoldersPage::class, ['name' => 'match'])->assertSee('Root / Match 1 / Match 2 / Match 3 / Match 4');

        $manage = fn (User $user) => fn () => $this->actingAs($user)->get(route('manage.albums'))->assertOk();
        $this->assertSame($this->queriesFor($manage($flatOwner)), $this->queriesFor($manage($deepOwner)), 'Manage folders page');
    }

    public function test_old_album_wording_is_gone_from_the_screens(): void
    {
        $this->actingAs($this->owner)->get(route('collection'))->assertOk()->assertSee('Unsorted only (not in any folder)')->assertDontSee('not in any album');
        $this->actingAs($this->owner)->get(route('upload'))->assertOk()
            ->assertDontSee('Remove album', false)->assertDontSee("' albums'", false)->assertSee("'Remove folder '", false);
    }
}
