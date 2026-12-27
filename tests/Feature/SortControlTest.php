<?php

namespace Tests\Feature;

use App\Livewire\Collection\Images;
use App\Livewire\Collection\Show\Collection;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\AlbumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M14 U58: the sort control on the Images, folder and category pages. */
class SortControlTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
    }

    public function test_the_images_page_defaults_to_newest_taken_and_keeps_the_defaults_out_of_the_address(): void
    {
        $page = Livewire::actingAs($this->me)->test(Images::class);

        $this->assertSame('taken', $page->get('sort'));
        $this->assertSame('desc', $page->get('dir'));
        $this->assertSame(['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'taken', 'dir' => 'desc'], $page->viewData('gridConfig')['params']);
        $page->assertSeeHtml('data-testid="sort-by"')->assertSeeHtml('data-testid="sort-direction"');
    }

    public function test_changing_the_sort_reloads_the_grid_from_the_top_with_the_new_params(): void
    {
        Livewire::actingAs($this->me)->test(Images::class)
            ->set('sort', 'rating')
            ->assertDispatched('grid-reload', params: ['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'rating', 'dir' => 'desc'], clearSelection: false)
            ->call('toggleDirection')
            ->assertSet('dir', 'asc')
            ->assertDispatched('grid-reload', params: ['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'rating', 'dir' => 'asc'], clearSelection: false)
            ->call('toggleDirection')
            ->assertSet('dir', 'desc');
    }

    public function test_choosing_my_rating_always_starts_with_the_highest_first(): void
    {
        Livewire::actingAs($this->me)->test(Images::class)
            ->call('toggleDirection')->assertSet('dir', 'asc')
            ->set('sort', 'rating')
            ->assertSet('dir', 'desc')
            ->assertDispatched('grid-reload', params: ['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'rating', 'dir' => 'desc'], clearSelection: false);
    }

    public function test_an_unknown_sort_in_the_address_is_cleaned_in_the_page_too(): void
    {
        $page = Livewire::actingAs($this->me)->withQueryParams(['sort' => 'size', 'dir' => 'up'])->test(Images::class);

        $this->assertSame('taken', $page->get('sort'));
        $this->assertSame('desc', $page->get('dir'));
        $this->assertSame('taken', $page->viewData('gridConfig')['params']['sort']);
        $this->assertSame('desc', $page->viewData('gridConfig')['params']['dir']);
    }

    public function test_a_hand_edited_address_with_lists_does_not_crash_the_page(): void
    {
        $this->actingAs($this->me)->get('/collection/images?sort[]=x&dir[]=y')->assertOk();
        $page = Livewire::actingAs($this->me)->withQueryParams(['sort' => ['x'], 'dir' => ['y']])->test(Images::class);
        $this->assertSame(['taken', 'desc'], [$page->get('sort'), $page->get('dir')]);
    }

    public function test_a_sort_change_keeps_the_search_the_grid_was_given_and_ignores_unsubmitted_text(): void
    {
        Livewire::actingAs($this->me)->test(Images::class)
            ->set('tags', 'typed but not submitted')
            ->set('sort', 'added')
            ->assertDispatched('grid-reload', params: ['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'added', 'dir' => 'desc'], clearSelection: false);
    }

    public function test_the_remembered_choice_is_applied_in_one_reload_and_junk_falls_back_to_the_defaults(): void
    {
        Livewire::actingAs($this->me)->test(Images::class)
            ->call('applySort', 'rating', 'asc')
            ->assertSet('sort', 'rating')->assertSet('dir', 'asc')
            ->assertDispatched('grid-reload', params: ['source' => 'images', 'tags' => '', 'unsorted' => false, 'shared' => false, 'sort' => 'rating', 'dir' => 'asc'], clearSelection: false)
            ->call('applySort', 'size', 'up')
            ->assertSet('sort', 'taken')->assertSet('dir', 'desc');
    }

    public function test_the_sort_control_gets_the_servers_own_lists_for_the_browser_to_check_against(): void
    {
        $html = Livewire::actingAs($this->me)->test(Images::class)->html();

        $this->assertStringContainsString('sortChoice(false, ', $html);
        foreach ([...\App\Support\ImageSort::SORTS, ...\App\Support\ImageSort::DIRECTIONS] as $value) {
            $this->assertStringContainsString($value, $html);
        }
    }

    public function test_a_chosen_sort_in_the_address_is_used_on_first_load(): void
    {
        $page = Livewire::actingAs($this->me)->withQueryParams(['sort' => 'added', 'dir' => 'asc'])->test(Images::class);

        $this->assertSame('added', $page->viewData('gridConfig')['params']['sort']);
        $this->assertSame('asc', $page->viewData('gridConfig')['params']['dir']);
    }

    public function test_the_folder_and_category_pages_have_the_control_and_pass_the_sort_on(): void
    {
        $folder = app(AlbumService::class)->createRoot($this->me, 'Trip');
        $category = ImageCategory::create(['name' => 'Trips', 'owner_id' => $this->me->id]);

        $folderPage = Livewire::actingAs($this->me)->test(Collection::class, ['collectionType' => 'albums', 'collectionID' => $folder->id]);
        $categoryPage = Livewire::actingAs($this->me)->test(Collection::class, ['collectionType' => 'categories', 'collectionID' => $category->id]);

        foreach ([$folderPage, $categoryPage] as $page) {
            $page->assertSeeHtml('data-testid="sort-by"')->call('toggleDirection')
                ->assertSet('dir', 'asc')->assertDispatched('grid-reload', clearSelection: false);
            $this->assertSame('asc', $page->viewData('gridConfig')['params']['dir']);
        }
    }
}
