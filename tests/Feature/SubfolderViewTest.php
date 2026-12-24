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

    private function uuids($page): array
    {
        return $page->instance()->images->pluck('uuid')->all();
    }

    public function test_this_folder_lists_only_its_own_images_and_cards_for_the_subfolders(): void
    {
        $own = $this->image($this->family);
        $this->image($this->y2025);
        $this->image($this->holiday);

        $page = $this->page($this->owner, $this->family);

        $this->assertSame([$own->uuid], $this->uuids($page));
        $page->assertSeeHtml('data-testid="subfolders-heading"')->assertSeeHtml('data-testid="images-heading"')
            ->assertSee('2025')->assertSee('Trips')->assertDontSeeHtml('data-testid="subfolder-label"');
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
            ->assertSeeHtml('data-testid="folder-card"')->assertSee('This folder has no images of its own.')
            ->assertDontSeeHtml('data-testid="images-heading"');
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
        $this->assertSame([], $page->instance()->subfolderLabels, 'it sits in the viewed folder itself');
    }

    public function test_labels_name_the_folder_the_image_really_sits_in_below_the_viewed_one(): void
    {
        $inHoliday = $this->image($this->holiday);
        $inTrips = $this->image($this->trips);
        $own = $this->image($this->family);
        // Filed deep and shallow below the viewed folder: the shallow one is the label.
        $twice = $this->image($this->holiday);
        $this->service->addImage($this->owner, $twice, $this->trips);

        $labels = $this->page($this->owner, $this->family, 'all')->instance()->subfolderLabels;

        $this->assertSame('2025 / Holiday', $labels[$inHoliday->uuid]);
        $this->assertSame('Trips', $labels[$inTrips->uuid]);
        $this->assertSame('Trips', $labels[$twice->uuid]);
        $this->assertArrayNotHasKey($own->uuid, $labels);
        $this->assertSame('Holiday', $this->page($this->owner, $this->y2025, 'all')->instance()->subfolderLabels[$inHoliday->uuid], 'the path starts below the viewed folder');
        $this->page($this->owner, $this->family, 'all')->assertSeeHtml('data-testid="subfolder-label"')->assertSee('2025 / Holiday');
    }

    public function test_paging_and_the_total_include_the_subfolder_images(): void
    {
        foreach (range(1, 13) as $ignored) $this->image($this->family);
        foreach (range(1, 14) as $ignored) $this->image($this->holiday);

        $own = $this->page($this->owner, $this->family)->instance()->images;
        $all = $this->page($this->owner, $this->family, 'all')->instance()->images;

        $this->assertSame(13, $own->total());
        $this->assertSame(27, $all->total());
        $this->assertSame(20, $all->count());
        $this->assertSame(2, $all->lastPage());
    }

    public function test_switching_view_goes_back_to_page_one_and_the_first_image(): void
    {
        foreach (range(1, 25) as $ignored) $this->image($this->holiday);

        $page = $this->page($this->owner, $this->family, 'all')->call('nextPage')->set('count', 3);
        $page->call('setSubfolderView', 'folder');

        $this->assertSame(1, $page->instance()->getPage());
        $this->assertSame(0, $page->get('count'));
    }

    public function test_search_always_covers_the_whole_tree_in_both_views_with_labels_and_without_cards(): void
    {
        $below = $this->image($this->holiday, 'beach');
        $own = $this->image($this->family, 'beach');
        $this->image($this->family, 'mountain');

        foreach (['folder', 'all'] as $view) {
            $page = $this->page($this->owner, $this->family, $view)->set('tags', 'bea');
            $this->assertEqualsCanonicalizing([$below->uuid, $own->uuid], $this->uuids($page), "view $view");
            $page->assertSeeHtml('data-testid="subfolder-label"')->assertDontSeeHtml('data-testid="subfolders-heading"');
            $this->assertSame('2025 / Holiday', $page->instance()->subfolderLabels[$below->uuid]);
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
                $this->assertSame($manages, $page->instance()->may(\App\Support\Enums\AlbumAbility::ManageFolders));
                $this->assertSame($manages, $page->instance()->mayDeleteFolder());
                $page->assertSeeHtml('data-testid="edit-folder"');
            }
            foreach (['', '?view=all'] as $query) {
                $this->actingAs($user)->get(route('collection.type.show', ['albums', $this->y2025->id]) . $query)->assertOk()
                    ->assertSeeInOrder(['data-testid="breadcrumb"', 'Folders', 'Family', 'data-testid="breadcrumb-current"', '2025'], false);
            }
            $this->assertSame($folder->instance()->albumRole, $all->instance()->albumRole);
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

    public function test_labels_cost_the_same_queries_however_many_images_come_from_subfolders(): void
    {
        $few = $this->service->createRoot($this->owner, 'Few');
        $many = $this->service->createRoot($this->owner, 'Many');
        $fewChild = $this->service->createSubfolder($this->owner, $few, 'Child');
        $manyChild = $this->service->createSubfolder($this->owner, $many, 'Child');
        foreach (range(1, 2) as $ignored) $this->image($fewChild);
        foreach (range(1, 18) as $ignored) $this->image($manyChild);

        $queries = fn (Album $folder) => (function () use ($folder) {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->page($this->owner, $folder, 'all')->html();
            $count = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $count;
        })();

        $this->assertLessThanOrEqual($queries($few), $queries($many) , '18 labelled images must not cost more queries than 2');
    }

    // ---- M9 review fixes

    public function test_ticks_do_not_stay_behind_when_the_page_view_or_search_changes(): void
    {
        foreach (range(1, 25) as $ignored) $this->image($this->holiday);
        $page = $this->page($this->owner, $this->family, 'all');
        $firstPage = $page->instance()->images->pluck('uuid')->all();
        $page->set('selectedImages', array_fill_keys($firstPage, true));

        $page->call('nextPage');
        $this->assertEmpty(array_intersect(array_keys($page->get('selectedImages')), $firstPage), 'page 1 ticks are gone on page 2');
        $this->assertNotContains(true, $page->get('selectedImages'));

        $page->set('selectedImages', array_fill_keys(array_keys($page->get('selectedImages')), true))->call('setSubfolderView', 'folder');
        $this->assertSame([], $page->get('selectedImages'), 'images no longer listed are not ticked');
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
    }}
