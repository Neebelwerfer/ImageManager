<?php

namespace Tests\Feature;

use App\Exceptions\CategoryNameTaken;
use App\Livewire\Collection\Categories as CategoriesPage;
use App\Livewire\Manage\Categories as ManageCategories;
use App\Livewire\Modal\Image\CreateRelationClassification;
use App\Livewire\Modal\Manage\EditCollection;
use App\Livewire\Modal\Upload\CollectionSelection;
use App\Livewire\Modal\Upload\EditRelations;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\AssertsRefusals;
use Tests\TestCase;

/** M11 step 6c: one category name rule for create and rename (decision 1), the category cover (decision 3), paged and ordered lists (decision 6). */
class CategoryRulesTest extends TestCase
{
    use AssertsRefusals;
    use RefreshDatabase;

    private CategoryService $service;
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CategoryService::class);
        $this->me = User::factory()->create();
    }

    public function test_create_refuses_a_taken_name_instead_of_reusing_the_category(): void
    {
        $first = $this->service->create($this->me, 'Holiday');

        $this->assertRefused(CategoryNameTaken::class, fn () => $this->service->create($this->me, 'Holiday'));
        $this->assertSame([$first->id], ImageCategory::owned($this->me->id)->pluck('id')->all());
        $this->assertRefused(CategoryNameTaken::class, fn () => $this->service->create($this->me, 'holiday'), 'case is ignored');
        $this->assertRefused(CategoryNameTaken::class, fn () => $this->service->create($this->me, '  HOLIDAY '), 'spaces are ignored');
        $this->assertSame('Holiday', $first->fresh()->name);
        // Someone else's category of the same name is no clash: categories are private.
        $this->assertNotNull($this->service->create(User::factory()->create(), 'Holiday'));
    }

    public function test_create_and_rename_refuse_an_empty_name(): void
    {
        $this->assertRefusedWith(CategoryService::NAME_EMPTY_MESSAGE, fn () => $this->service->create($this->me, '   '));
        $category = $this->service->create($this->me, 'Holiday');
        $this->assertRefusedWith(CategoryService::NAME_EMPTY_MESSAGE, fn () => $this->service->rename($this->me, $category->id, ''));
        $this->assertSame('Holiday', $category->fresh()->name);
    }

    public function test_rename_follows_the_create_rule_and_only_for_the_owner(): void
    {
        $holiday = $this->service->create($this->me, 'Holiday');
        $this->service->create($this->me, 'Work');

        $this->assertRefused(CategoryNameTaken::class, fn () => $this->service->rename($this->me, $holiday->id, 'Work'));
        $this->service->rename($this->me, $holiday->id, 'Holiday'); // its own name is no clash
        $this->service->rename($this->me, $holiday->id, ' holiday '); // and neither is its own name in another case: it is saved trimmed
        $this->assertSame('holiday', $holiday->fresh()->name);
        $this->assertRefused(CategoryNameTaken::class, fn () => $this->service->rename($this->me, $holiday->id, 'WORK'), 'case is ignored');
        $this->service->rename($this->me, $holiday->id, 'Trips');
        $this->assertSame('Trips', $holiday->fresh()->name);

        $this->assertRefused(ModelNotFoundException::class, fn () => $this->service->rename(User::factory()->create(), $holiday->id, 'Mine now'));
        $this->assertSame('Trips', $holiday->fresh()->name);
    }

    public function test_the_rename_modal_shows_the_rule_and_saves_a_good_name(): void
    {
        $holiday = $this->service->create($this->me, 'Holiday');
        $this->service->create($this->me, 'Work');
        $modal = Livewire::actingAs($this->me)->test(EditCollection::class, ['collectionId' => $holiday->id, 'collectionType' => 'category']);

        $modal->set('name', '  ')->call('save')->assertHasErrors(['name' => 'Category name cannot be empty']);
        $modal->set('name', 'Work')->call('save')->assertHasErrors(['name' => 'Category already exists']);
        $this->assertSame('Holiday', $holiday->fresh()->name);

        $modal->set('name', 'Trips')->call('save')->assertHasNoErrors()->assertDispatched('collectionEdited');
        $this->assertSame('Trips', $holiday->fresh()->name);
    }

    public function test_every_create_path_keeps_its_own_words_for_a_taken_name(): void
    {
        $this->service->create($this->me, 'Holiday');

        Livewire::actingAs($this->me)->test(ManageCategories::class)->set('name', 'Holiday')->call('create')
            ->assertHasErrors(['name' => 'Category already exists']);
        Livewire::actingAs($this->me)->test(CreateRelationClassification::class, ['type' => 'category'])->set('name', 'Holiday')->call('save')
            ->assertHasErrors(['name' => 'Name already exists']);
        $this->actingAs($this->me);
        $this->assertSame(['error' => 'Category already exists'], (new CollectionSelection())->create('category', 'Holiday'));
        $this->assertSame(1, ImageCategory::owned($this->me->id)->count());
    }

    public function test_the_category_cover_changes_at_once_when_the_cover_image_leaves_the_category(): void
    {
        $category = $this->service->create($this->me, 'Holiday');
        [$first, $second] = Image::factory()->count(2)->create(['owner_id' => $this->me->id, 'category_id' => $category->id])->all();

        $page = Livewire::actingAs($this->me)->test(CategoriesPage::class);
        $cover = str_contains($page->html(), 'thumbnail/' . $first->uuid) ? $first : $second;
        $other = $cover->is($first) ? $second : $first;

        $this->service->removeImage($this->me, $cover->fresh());

        Livewire::actingAs($this->me)->test(CategoriesPage::class)
            ->assertSee('thumbnail/' . $other->uuid)->assertDontSee('thumbnail/' . $cover->uuid);
    }

    public function test_the_collection_categories_page_is_sorted_by_name_and_shows_a_category_made_in_its_modal(): void
    {
        $this->service->create($this->me, 'zebra');
        $this->service->create($this->me, 'Apple');

        $page = Livewire::actingAs($this->me)->test(CategoriesPage::class)->assertSeeInOrder(['Apple', 'zebra']);

        // The Create Category modal ends with 'folderChanged'; the page must re-read its list then.
        $this->service->create($this->me, 'Mango');
        $page->dispatch('folderChanged')->assertSeeInOrder(['Apple', 'Mango', 'zebra']);
    }

    public function test_creating_on_the_manage_categories_page_returns_to_the_first_page(): void
    {
        foreach (range(1, 51) as $number) {
            ImageCategory::factory()->create(['owner_id' => $this->me->id, 'name' => sprintf('Cat %02d', $number)]);
        }

        Livewire::actingAs($this->me)->test(\App\Livewire\Manage\Categories::class)
            ->call('gotoPage', 2)->set('name', 'Trips')->call('create')
            ->assertSet('paginators.page', 1);
    }

    public function test_the_manage_categories_page_is_sorted_by_name_and_has_the_paging_bar(): void
    {
        foreach (range(51, 1) as $number) {
            ImageCategory::factory()->create(['owner_id' => $this->me->id, 'name' => sprintf('Cat %02d', $number)]);
        }

        $page = Livewire::actingAs($this->me)->test(ManageCategories::class)
            ->assertSeeInOrder(['Cat 01', 'Cat 02', 'Cat 50'])->assertDontSee('Cat 51')->assertSee('Page 1 of 2');
        $page->call('nextPage')->assertSee('Cat 51')->assertDontSee('Cat 50');
    }

    public function test_the_details_category_picker_is_sorted_by_name(): void
    {
        foreach (['beta', 'Alpha', 'gamma'] as $name) {
            ImageCategory::factory()->create(['owner_id' => $this->me->id, 'name' => $name]);
        }

        Livewire::actingAs($this->me)->test(EditRelations::class, ['type' => 'category'])->assertSeeInOrder(['Alpha', 'beta', 'gamma']);
    }
}
