<?php

namespace Tests\Feature;

use App\Livewire\Modal\Upload\CollectionSelection;
use App\Models\Album;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M3 review round 1, item B: the upload page's category/album picker is sorted, paged and can create entries. */
class UploadCollectionSelectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function picker(): CollectionSelection
    {
        return Livewire::test(CollectionSelection::class)->instance();
    }

    private function names(array $result): array
    {
        return array_column($result['entries'], 'name');
    }

    public function test_entries_are_sorted_by_name_ignoring_case_and_paged_by_twelve(): void
    {
        // 13 categories in a scrambled order and mixed case: 12 on page 1, the last one on page 2.
        $names = ['mango', 'Apple', 'kiwi', 'Banana', 'cherry', 'Date', 'fig', 'Grape', 'lemon', 'Honeydew', 'iceberg', 'Jackfruit', 'zucchini'];
        foreach ($names as $name) {
            ImageCategory::factory()->create(['owner_id' => $this->user->id, 'name' => $name]);
        }
        $sorted = $names;
        usort($sorted, fn ($a, $b) => strcasecmp($a, $b));

        $first = $this->picker()->getEntries('category', 1);
        $second = $this->picker()->getEntries('category', 2);

        $this->assertSame(array_slice($sorted, 0, 12), $this->names($first));
        $this->assertSame([1, 2], [$first['page'], $first['pageCount']]);
        $this->assertSame(['zucchini'], $this->names($second));
        $this->assertSame([2, 2], [$second['page'], $second['pageCount']]);
    }

    public function test_pages_outside_the_range_land_on_the_first_or_last_page(): void
    {
        foreach (range(1, 13) as $i) {
            ImageCategory::factory()->create(['owner_id' => $this->user->id, 'name' => sprintf('category %02d', $i)]);
        }

        $this->assertSame(1, $this->picker()->getEntries('category', 0)['page']);
        $this->assertSame(1, $this->picker()->getEntries('category', -5)['page']);
        $tooFar = $this->picker()->getEntries('category', 99);
        $this->assertSame([2, ['category 13']], [$tooFar['page'], $this->names($tooFar)]);
    }

    public function test_no_entries_is_one_empty_page(): void
    {
        $this->assertSame(['entries' => [], 'page' => 1, 'pageCount' => 1], $this->picker()->getEntries('category', 1));
    }

    public function test_a_strangers_categories_and_albums_never_appear(): void
    {
        $stranger = User::factory()->create();
        ImageCategory::factory()->create(['owner_id' => $stranger->id, 'name' => 'their category']);
        Album::factory()->create(['owner_id' => $stranger->id, 'name' => 'their album']);
        $viewerAlbum = Album::factory()->create(['owner_id' => $stranger->id, 'name' => 'viewer album']);
        $contributorAlbum = Album::factory()->create(['owner_id' => $stranger->id, 'name' => 'contributor album']);
        app(AlbumService::class)->share($stranger, $viewerAlbum, $this->user, AlbumRole::Viewer);
        app(AlbumService::class)->share($stranger, $contributorAlbum, $this->user, AlbumRole::Contributor);
        ImageCategory::factory()->create(['owner_id' => $this->user->id, 'name' => 'mine']);

        $this->assertSame(['mine'], $this->names($this->picker()->getEntries('category', 1)));
        $this->assertSame(['contributor album'], array_column($this->picker()->getFolders(), 'name'), 'only folders the user may add to');
        $this->assertSame([], $this->picker()->getEntries('album', 1)['entries'], 'folders are not a paged list any more');
    }

    public function test_creating_a_category_returns_it_for_selection(): void
    {
        $result = $this->picker()->create('category', '  Holidays ');

        $category = ImageCategory::owned($this->user->id)->where('name', 'Holidays')->sole();
        $this->assertSame(['entry' => ['id' => $category->id, 'name' => 'Holidays']], $result);
    }

    public function test_creating_an_album_returns_it_for_selection_and_the_user_owns_it(): void
    {
        Livewire::test(CollectionSelection::class)->call('create', 'album', 'Summer')->assertHasNoErrors();

        $album = Album::where('name', 'Summer')->sole();
        $this->assertSame($this->user->id, $album->owner_id);
        $result = $this->picker()->create('album', 'Winter');
        $this->assertSame(['entry' => ['id' => Album::where('name', 'Winter')->sole()->id, 'name' => 'Winter', 'path' => 'Winter']], $result);
    }

    public function test_a_duplicate_name_is_refused_but_another_users_same_name_is_fine(): void
    {
        $stranger = User::factory()->create();
        ImageCategory::factory()->create(['owner_id' => $stranger->id, 'name' => 'Pets']);
        Album::factory()->create(['owner_id' => $stranger->id, 'name' => 'Pets']);

        $this->assertArrayHasKey('entry', $this->picker()->create('category', 'Pets'));
        $this->assertArrayHasKey('entry', $this->picker()->create('album', 'Pets'));
        $this->assertSame(['error' => 'Category already exists'], $this->picker()->create('category', 'Pets'));
        $this->assertSame(['error' => 'A folder named "Pets" already exists here'], $this->picker()->create('album', 'Pets'));
        $this->assertSame(1, ImageCategory::owned($this->user->id)->count());
        $this->assertSame(1, Album::owned($this->user->id)->count());
    }

    public function test_an_empty_name_is_refused(): void
    {
        $this->assertSame(['error' => 'The name is required.'], $this->picker()->create('category', '   '));
        $this->assertSame(0, ImageCategory::count());
    }

    public function test_the_picker_renders_paging_and_the_create_modal(): void
    {
        Livewire::test(CollectionSelection::class)
            ->assertSeeHtml('data-testid="collection-prev"')
            ->assertSeeHtml('data-testid="collection-next"')
            ->assertSee("modal('collection-create')", false)
            ->assertDontSee("'add-tag'", false);
    }
}
