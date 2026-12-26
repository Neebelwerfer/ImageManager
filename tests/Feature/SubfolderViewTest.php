<?php

namespace Tests\Feature;

use App\Livewire\Collection\Show\Collection as FolderPage;
use App\Models\Album;
use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M9 T9.4: the folder page lists the folder's own images ("This folder") or also everything below it ("With subfolders"). */
class SubfolderViewTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $service;
    private User $owner;
    private User $viewer;
    private User $stranger;
    private Album $family;
    private Album $y2025;
    private Album $holiday;
    private Album $trips;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->service = app(AlbumService::class);
        [$this->owner, $this->viewer, $this->stranger] = User::factory()->count(3)->create()->all();
        $this->family = $this->service->createRoot($this->owner, 'Family');
        $this->y2025 = $this->service->createSubfolder($this->owner, $this->family, '2025');
        $this->holiday = $this->service->createSubfolder($this->owner, $this->y2025, 'Holiday');
        $this->trips = $this->service->createSubfolder($this->owner, $this->family, 'Trips');
        $this->service->share($this->owner, $this->family, $this->viewer, AlbumRole::Viewer);
    }

    private function image(Album $into, string $tag = 'photo'): Image
    {
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $image->tags()->attach(Tags::firstOrCreate(['name' => $tag]), ['added_by' => $this->owner->id]);
        $this->service->addImage($this->owner, $image, $into);

        return $image;
    }

    private function page(User $user, Album $folder, string $view = 'folder')
    {
        return Livewire::actingAs($user)->test(FolderPage::class, ['collectionType' => 'albums', 'collectionID' => $folder->id])
            ->call('setSubfolderView', $view);
    }

    /** The ids the page's grid would ask for: the page says which list (its grid parameters), the list endpoint answers. */
    private function uuids($page): array
    {
        return $this->getJson(route('grid.list', $page->viewData('gridConfig')['params']))->assertOk()->json('ids');
    }

    /** The subfolder labels the grid gets with the cards of these images (only images with a label are in the answer). */
    private function labels($page, array $uuids): array
    {
        $cards = $this->getJson(route('grid.cards', $page->viewData('gridConfig')['params'] + ['ids' => $uuids]))->assertOk()->json('cards');

        return collect($cards)->filter(fn ($card) => $card['label'] !== null)->pluck('label', 'uuid')->all();
    }

    public function test_this_folder_lists_only_its_own_images_and_cards_for_the_subfolders(): void
    {
        $own = $this->image($this->family);
        $this->image($this->y2025);
        $this->image($this->holiday);

        $page = $this->page($this->owner, $this->family);

        $this->assertSame([$own->uuid], $this->uuids($page));
        $page->assertSeeHtml('data-testid="subfolders-heading"')->assertSeeHtml('data-testid="images-heading"')
            ->assertSee('2025')->assertSee('Trips');
        $this->assertSame([], $this->labels($page, [$own->uuid]));
        $this->assertSame(['2025', 'Trips'], $page->instance()->subfolders->pluck('name')->all());
    }

    public function test_the_cards_show_the_same_counts_as_the_folders_page(): void
    {
        $this->image($this->y2025);
        $this->image($this->y2025);

        $card = $this->page($this->owner, $this->family)->instance()->subfolders->firstWhere('id', $this->y2025->id);

        $this->assertSame(2, $card->images_count);
        $this->assertSame(1, $card->children_count);
    }

    public function test_an_empty_folder_with_two_subfolders_shows_them_and_says_so(): void
    {
        $this->image($this->y2025);
        $this->image($this->trips);

        $this->page($this->owner, $this->family)
            ->assertSeeHtml('data-testid="folder-card"')->assertSee('This folder has no images of its own.');
    }

    public function test_a_folder_without_subfolders_shows_no_cards_and_the_plain_empty_text(): void
    {
        $this->page($this->owner, $this->holiday)->assertDontSeeHtml('data-testid="subfolders-heading"')->assertSee('No images in this folder yet.');
    }

    public function test_with_subfolders_lists_everything_below_at_every_depth_without_cards(): void
    {
        // A chain down to the deepest level the tree allows.
        $deepest = $this->holiday;
        $images = [$this->image($this->family), $this->image($this->y2025), $this->image($this->holiday), $this->image($this->trips)];
        for ($level = 4; $level <= Album::MAX_DEPTH_LEVELS; $level++) {
            $deepest = $this->service->createSubfolder($this->owner, $deepest, "Level $level");
            $images[] = $this->image($deepest);
        }
        $outside = $this->image($this->service->createRoot($this->owner, 'Other'));

        $page = $this->page($this->owner, $this->family, 'all');

        $this->assertEqualsCanonicalizing(collect($images)->pluck('uuid')->all(), $this->uuids($page));
        $this->assertNotContains($outside->uuid, $this->uuids($page));
        $page->assertDontSeeHtml('data-testid="subfolders-heading"')->assertDontSeeHtml('data-testid="folder-card"');
        $this->assertSame(Album::MAX_DEPTH_LEVELS, $deepest->fresh()->depthLevel(), 'the chain reached the deepest level');
    }

    public function test_an_image_in_a_folder_and_its_subfolder_shows_once_and_without_a_label(): void
    {
        $both = $this->image($this->family);
        $this->service->addImage($this->owner, $both, $this->holiday);

        $page = $this->page($this->owner, $this->family, 'all');

        $this->assertSame([$both->uuid], $this->uuids($page));
        $this->assertSame([], $this->labels($page, [$both->uuid]), 'it sits in the viewed folder itself');
    }

    public function test_labels_name_the_folder_the_image_really_sits_in_below_the_viewed_one(): void
    {
        $inHoliday = $this->image($this->holiday);
        $inTrips = $this->image($this->trips);
        $own = $this->image($this->family);
        // Filed deep and shallow below the viewed folder: the shallow one is the label.
        $twice = $this->image($this->holiday);
        $this->service->addImage($this->owner, $twice, $this->trips);
        $all = [$inHoliday->uuid, $inTrips->uuid, $own->uuid, $twice->uuid];

        $labels = $this->labels($this->page($this->owner, $this->family, 'all'), $all);

        $this->assertSame('2025 / Holiday', $labels[$inHoliday->uuid]);
        $this->assertSame('Trips', $labels[$inTrips->uuid]);
        $this->assertSame('Trips', $labels[$twice->uuid]);
        $this->assertArrayNotHasKey($own->uuid, $labels);
        $this->assertSame('Holiday', $this->labels($this->page($this->owner, $this->y2025, 'all'), $all)[$inHoliday->uuid], 'the path starts below the viewed folder');
    }

    public function test_the_total_includes_the_subfolder_images(): void
    {
        foreach (range(1, 13) as $ignored) $this->image($this->family);
        foreach (range(1, 14) as $ignored) $this->image($this->holiday);

        $total = fn (string $view) => $this->getJson(route('grid.list', $this->page($this->owner, $this->family, $view)->viewData('gridConfig')['params']))->json('total');

        $this->assertSame(13, $total('folder'));
        $this->assertSame(27, $total('all'));
    }

    public function test_switching_view_makes_the_grid_start_again_with_the_new_view_and_no_ticks(): void
    {
        $page = $this->page($this->owner, $this->family, 'all')->call('setSubfolderView', 'folder');

        $page->assertDispatched('grid-reload', params: ['source' => 'album', 'id' => $this->family->id, 'tags' => '', 'view' => 'folder'], clearSelection: true);
    }

    public function test_search_always_covers_the_whole_tree_in_both_views_with_labels_and_without_cards(): void
    {
        $below = $this->image($this->holiday, 'beach');
        $own = $this->image($this->family, 'beach');
        $this->image($this->family, 'mountain');

        foreach (['folder', 'all'] as $view) {
            $page = $this->page($this->owner, $this->family, $view)->set('tags', 'bea')->call('filter');
            $this->assertEqualsCanonicalizing([$below->uuid, $own->uuid], $this->uuids($page), "view $view");
            $page->assertDontSeeHtml('data-testid="subfolders-heading"');
            $this->assertSame('2025 / Holiday', $this->labels($page, [$below->uuid, $own->uuid])[$below->uuid]);
        }
    }

    public function test_the_switch_changes_only_the_image_list_not_the_folder_or_the_rights(): void
    {
        $this->image($this->holiday);
        foreach ([[$this->owner, true], [$this->viewer, false]] as [$user, $manages]) {
            $folder = $this->page($user, $this->y2025, 'folder');
            $all = $this->page($user, $this->y2025, 'all');

            foreach ([$folder, $all] as $page) {
                $this->assertSame($this->y2025->id, $page->instance()->album->id);
                $this->assertSame($this->family->id, $page->instance()->parentFolderId);
                $this->assertSame(['Family'], collect($page->instance()->breadcrumb)->pluck('name')->all());
                // The Delete button of the Manage folder modal is what a person may really do here.
                $modal = Livewire::actingAs($user)->test(\App\Livewire\Modal\Manage\EditCollection::class, ['collectionId' => $this->y2025->id, 'collectionType' => 'album']);
                $this->assertSame($manages, $modal->instance()->mayDelete());
                $page->assertSeeHtml('data-testid="edit-folder"');
            }
            foreach (['', '?view=all'] as $query) {
                $this->actingAs($user)->get(route('collection.type.show', ['albums', $this->y2025->id]) . $query)->assertOk()
                    ->assertSeeInOrder(['data-testid="breadcrumb"', 'Family', 'data-testid="breadcrumb-current"', '2025'], false);
            }
        }
    }

    public function test_the_view_is_in_the_address_and_anything_but_all_means_this_folder(): void
    {
        $own = $this->image($this->family);
        $below = $this->image($this->holiday);

        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->family->id]) . '?view=all')->assertOk()->assertSee('Holiday');
        $page = Livewire::actingAs($this->owner)->test(FolderPage::class, ['collectionType' => 'albums', 'collectionID' => $this->family->id])->set('subfolderView', 'banana');
        $this->assertSame([$own->uuid], $this->uuids($page));
        $this->assertNotContains($below->uuid, $this->uuids($page));
        $page->call('setSubfolderView', 'banana')->assertSet('subfolderView', 'folder');
        $page->call('setSubfolderView', 'all')->assertSet('subfolderView', 'all');
    }

    public function test_rights_follow_the_root_for_the_with_subfolders_view(): void
    {
        $below = $this->image($this->holiday);

        $this->assertSame([$below->uuid], $this->uuids($this->page($this->viewer, $this->family, 'all')));
        $this->actingAs($this->stranger)->get(route('collection.type.show', ['albums', $this->family->id]) . '?view=all')->assertNotFound();
    }

    public function test_the_switch_is_on_folder_pages_only(): void
    {
        $this->actingAs($this->owner)->get(route('collection.type.show', ['albums', $this->family->id]))->assertOk()
            ->assertSeeHtml('data-testid="subfolder-view-switch"')->assertSee('This folder')->assertSee('With subfolders');
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->owner->id]);
        $this->actingAs($this->owner)->get(route('collection.type.show', ['categories', $category->id]))->assertOk()->assertDontSeeHtml('data-testid="subfolder-view-switch"');
    }

    public function test_many_subfolders_are_cut_off_with_a_line_that_says_so(): void
    {
        $count = FolderPage::SUBFOLDER_CARDS_MAX + 3;
        foreach (range(1, $count) as $number) $this->service->createSubfolder($this->owner, $this->trips, sprintf('Sub %02d', $number));

        $page = $this->page($this->owner, $this->trips);

        $page->assertSeeHtml('data-testid="subfolders-more"')->assertSee("of $count subfolders");
        $this->assertSame(FolderPage::SUBFOLDER_CARDS_MAX, substr_count($page->html(), 'data-testid="folder-card"'));
    }


    // ---- M9 review fixes

    public function test_asking_for_the_view_the_page_already_has_reloads_nothing(): void
    {
        // The browser re-applies a remembered view after Back; that must not throw the grid away.
        $page = Livewire::actingAs($this->owner)->test(FolderPage::class, ['collectionType' => 'albums', 'collectionID' => $this->family->id]);

        $page->call('setSubfolderView', 'folder')->assertNotDispatched('grid-reload');
        $page->call('setSubfolderView', 'all')->assertDispatched('grid-reload');
        $page->call('setSubfolderView', 'all')->assertSet('subfolderView', 'all');
    }

    public function test_a_new_search_or_view_clears_the_ticks_in_the_browser(): void
    {
        $page = $this->page($this->owner, $this->family, 'all');

        $page->set('tags', 'beach')->call('filter')->assertDispatched('grid-reload', clearSelection: true);
        $page->call('setSubfolderView', 'folder')->assertDispatched('grid-reload', clearSelection: true);
    }

    public function test_the_lists_are_newest_first_with_a_fixed_order_so_pages_never_repeat_or_skip(): void
    {
        $images = collect(range(1, 5))->map(fn () => $this->image($this->family));
        // Two share a time (ties go by id), the others are out of insertion order.
        $times = ['2026-01-03 10:00:00', '2026-01-01 10:00:00', '2026-01-02 10:00:00', '2026-01-02 10:00:00', '2026-01-04 10:00:00'];
        $images->each(fn ($image, $i) => $image->forceFill(['created_at' => $times[$i]])->saveQuietly());
        $expected = Image::whereIn('uuid', $images->pluck('uuid'))->orderByDesc('created_at')->orderByDesc('uuid')->pluck('uuid')->all();

        $this->assertSame($expected, $this->uuids($this->page($this->owner, $this->family)));
        $this->assertSame($expected, $this->uuids($this->page($this->owner, $this->family, 'all')));

        // A change to an image (a bulk edit rewrites its row) must not move it in the list.
        $images[0]->update(['category_id' => null]);
        $images[0]->touch();
        $this->assertSame($expected, $this->uuids($this->page($this->owner, $this->family)));
    }
    public function test_a_very_long_selection_is_looked_up_in_chunks(): void
    {
        $mine = Image::factory()->create(['owner_id' => $this->owner->id]);
        $ids = array_map(fn () => (string) \Illuminate\Support\Str::uuid(), range(1, 1300));
        $ids[700] = $mine->uuid;

        $result = app(\App\Services\BulkImageService::class)->setCategory($this->owner, $ids, null);

        $this->assertSame(1, $result['changed'] + $result['unchanged']);
        $this->assertSame(1299, $result['skipped']);
    }

    public function test_the_select_folder_tree_is_drawn_again_when_a_folder_is_created(): void
    {
        $page = Livewire::actingAs($this->owner)->test(\App\Livewire\Modal\Album\FolderBrowser::class, ['folderId' => $this->family->id]);
        $page->assertDontSee('Brand New');

        $this->service->createSubfolder($this->owner, $this->family, 'Brand New');
        $page->dispatch('folderChanged')->assertSee('Brand New')->assertSet('treeVersion', 1);
    }
}
