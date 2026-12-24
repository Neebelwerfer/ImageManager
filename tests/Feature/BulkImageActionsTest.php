<?php

namespace Tests\Feature;

use App\Support\Enums\AlbumRole;
use App\Livewire\Collection\Images;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\BulkImageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M9 T9.2 / V50: Change Category and Add To Folder on the selected images of the Images page. */
class BulkImageActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $me;
    private User $other;
    private BulkImageService $bulk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->other = User::factory()->create();
        $this->bulk = app(BulkImageService::class);
    }

    private function myImages(int $count): array
    {
        return Image::factory()->count($count)->create(['owner_id' => $this->me->id])->all();
    }

    private function uuids(array $images): array
    {
        return array_map(fn ($i) => $i->uuid, $images);
    }

    public function test_a_category_is_set_on_every_selected_image(): void
    {
        $images = $this->myImages(3);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);

        $result = $this->bulk->setCategory($this->me, $this->uuids($images), $category->id);

        $this->assertSame(['changed' => 3, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0], $result);
        foreach ($images as $image) {
            $this->assertSame($category->id, $image->fresh()->category_id);
        }
    }

    public function test_none_clears_the_category_and_counts_images_that_had_none_as_unchanged(): void
    {
        [$withCategory, $without] = $this->myImages(2);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $withCategory->update(['category_id' => $category->id]);

        $result = $this->bulk->setCategory($this->me, $this->uuids([$withCategory, $without]), null);

        $this->assertSame(1, $result['changed']);
        $this->assertSame(1, $result['unchanged']);
        $this->assertNull($withCategory->fresh()->category_id);
    }

    public function test_an_image_that_already_has_the_category_is_unchanged(): void
    {
        [$image] = $this->myImages(1);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $image->update(['category_id' => $category->id]);

        $result = $this->bulk->setCategory($this->me, [$image->uuid], $category->id);

        $this->assertSame(['changed' => 0, 'unchanged' => 1, 'skipped' => 0, 'failed' => 0], $result);
    }

    public function test_someone_elses_category_is_refused_and_nothing_changes(): void
    {
        [$image] = $this->myImages(1);
        $theirs = ImageCategory::factory()->create(['owner_id' => $this->other->id]);

        $this->expectException(ModelNotFoundException::class);
        try {
            $this->bulk->setCategory($this->me, [$image->uuid], $theirs->id);
        } finally {
            $this->assertNull($image->fresh()->category_id);
        }
    }

    public function test_images_of_others_and_deleted_images_are_skipped_not_changed(): void
    {
        [$mine, $deleted] = $this->myImages(2);
        $deleted->delete();
        $notMine = Image::factory()->create(['owner_id' => $this->other->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);

        $result = $this->bulk->setCategory($this->me, [$mine->uuid, $deleted->uuid, $notMine->uuid, 'no-such-uuid'], $category->id);

        $this->assertSame(['changed' => 1, 'unchanged' => 0, 'skipped' => 3, 'failed' => 0], $result);
        $this->assertNull($notMine->fresh()->category_id);
        $this->assertNull(Image::withTrashed()->find($deleted->uuid)->category_id);
    }

    public function test_images_are_added_to_a_folder_and_keep_their_other_folders(): void
    {
        [$a, $b] = $this->myImages(2);
        $old = Album::factory()->create(['owner_id' => $this->me->id]);
        $old->images()->attach($a, ['added_by' => $this->me->id]);
        $target = Album::factory()->create(['owner_id' => $this->me->id]);

        $result = $this->bulk->addToFolder($this->me, $this->uuids([$a, $b]), $target->id);

        $this->assertSame(2, $result['changed']);
        $this->assertEqualsCanonicalizing($this->uuids([$a, $b]), $target->images()->pluck('images.uuid')->all());
        $this->assertSame([$old->id, $target->id], $a->albums()->orderBy('albums.id')->pluck('albums.id')->all());
    }

    public function test_an_image_already_in_the_folder_is_unchanged(): void
    {
        [$a, $b] = $this->myImages(2);
        $target = Album::factory()->create(['owner_id' => $this->me->id]);
        $target->images()->attach($a, ['added_by' => $this->me->id]);

        $result = $this->bulk->addToFolder($this->me, $this->uuids([$a, $b]), $target->id);

        $this->assertSame(['changed' => 1, 'unchanged' => 1, 'skipped' => 0, 'failed' => 0], $result);
        $this->assertSame(2, $target->images()->count());
    }

    public function test_a_viewer_folder_and_a_folder_of_a_stranger_are_refused(): void
    {
        [$image] = $this->myImages(1);
        $viewerFolder = Album::factory()->create(['owner_id' => $this->other->id]);
        app(AlbumService::class)->share($this->other, $viewerFolder, $this->me, AlbumRole::Viewer);
        $strangerFolder = Album::factory()->create(['owner_id' => $this->other->id]);

        foreach ([$viewerFolder, $strangerFolder] as $folder) {
            try {
                $this->bulk->addToFolder($this->me, [$image->uuid], $folder->id);
                $this->fail('expected a refusal');
            } catch (AuthorizationException) {
                $this->assertSame(0, $folder->images()->count());
            }
        }
    }

    public function test_a_contributor_folder_accepts_my_images_but_not_images_of_others(): void
    {
        [$mine] = $this->myImages(1);
        $theirImage = Image::factory()->create(['owner_id' => $this->other->id]);
        $folder = Album::factory()->create(['owner_id' => $this->other->id]);
        app(AlbumService::class)->share($this->other, $folder, $this->me, AlbumRole::Contributor);

        $result = $this->bulk->addToFolder($this->me, [$mine->uuid, $theirImage->uuid], $folder->id);

        $this->assertSame(1, $result['changed']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame([$mine->uuid], $folder->images()->pluck('images.uuid')->all());
    }

    public function test_a_failing_image_is_counted_and_does_not_stop_the_others(): void
    {
        [$a, $b] = $this->myImages(2);
        $target = Album::factory()->create(['owner_id' => $this->me->id]);
        $albums = $this->createMock(AlbumService::class);
        $albums->method('addImage')->willReturnCallback(function ($user, $image) {
            if ($image->uuid === $this->failingUuid) {
                throw new \RuntimeException('boom');
            }
        });
        $this->failingUuid = $a->uuid;
        $bulk = new BulkImageService(app(\App\Services\CategoryService::class), $albums);

        $result = $bulk->addToFolder($this->me, $this->uuids([$a, $b]), $target->id);

        $this->assertSame(1, $result['changed']);
        $this->assertSame(1, $result['failed']);
    }

    private string $failingUuid = '';

    public function test_the_summary_names_only_the_counts_that_are_not_zero(): void
    {
        $text = BulkImageService::summary(['changed' => 1, 'unchanged' => 2, 'skipped' => 3, 'failed' => 0], 'added to the folder', 'already in the folder');

        $this->assertSame('1 image added to the folder. 2 images already in the folder. 3 skipped (not yours, or deleted).', $text['message']);
        $this->assertSame('success', $text['kind']);
        $this->assertSame('error', BulkImageService::summary(['changed' => 1, 'unchanged' => 0, 'skipped' => 0, 'failed' => 1], 'x', 'y')['kind']);
        $this->assertSame('info', BulkImageService::summary(['changed' => 0, 'unchanged' => 1, 'skipped' => 0, 'failed' => 0], 'x', 'y')['kind']);
    }

    public function test_the_page_action_changes_only_the_given_images_and_sends_a_toast(): void
    {
        [$a, $b, $c] = $this->myImages(3);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);

        Livewire::actingAs($this->me)->test(Images::class)
            ->call('setCategoryOfSelected', [$a->uuid, $b->uuid], $category->id)
            ->assertDispatched('toast', message: '2 images moved to the category.', kind: 'success');

        $this->assertSame($category->id, $a->fresh()->category_id);
        $this->assertSame($category->id, $b->fresh()->category_id);
        $this->assertNull($c->fresh()->category_id);
    }

    public function test_the_page_action_adds_the_ticked_images_to_a_folder_and_refuses_a_foreign_folder(): void
    {
        [$a, $b] = $this->myImages(2);
        $mine = Album::factory()->create(['owner_id' => $this->me->id]);
        $foreign = Album::factory()->create(['owner_id' => $this->other->id]);

        Livewire::actingAs($this->me)->test(Images::class)
            ->call('addSelectedToFolder', [$a->uuid], $mine->id)
            ->assertDispatched('toast', message: '1 image added to the folder.', kind: 'success')
            ->call('addSelectedToFolder', [$b->uuid], $foreign->id)
            ->assertDispatched('toast', message: 'You may not add images to that folder.', kind: 'error');

        $this->assertSame([$a->uuid], $mine->images()->pluck('images.uuid')->all());
        $this->assertSame(0, $foreign->images()->count());
    }

    public function test_with_nothing_ticked_the_page_says_so_and_changes_nothing(): void
    {
        $this->myImages(2);
        $mine = Album::factory()->create(['owner_id' => $this->me->id]);

        Livewire::actingAs($this->me)->test(Images::class)
            ->call('addSelectedToFolder', [], $mine->id)
            ->assertDispatched('toast', message: 'Select some images first.', kind: 'info');

        $this->assertSame(0, $mine->images()->count());
    }
    public function test_the_images_page_has_the_bulk_buttons_the_picker_and_the_toast_area(): void
    {
        $this->actingAs($this->me)->get(route('collection'))
            ->assertOk()
            ->assertSee('data-testid="bulk-category"', false)
            ->assertSee('data-testid="bulk-folder"', false)
            ->assertSee('data-testid="toast-area"', false)
            ->assertSee('collection-selection');
    }

    // ---- the same Options menu on the folder and category pages

    private function folderPageFor(Album $folder)
    {
        return Livewire::actingAs($this->me)->test(\App\Livewire\Collection\Show\Collection::class, ['collectionType' => 'albums', 'collectionID' => $folder->id]);
    }

    public function test_the_folder_page_sets_a_category_and_adds_to_a_folder_like_the_images_page(): void
    {
        [$a, $b] = $this->myImages(2);
        $home = app(AlbumService::class)->createRoot($this->me, 'Home');
        $target = app(AlbumService::class)->createRoot($this->me, 'Target');
        app(AlbumService::class)->addImage($this->me, $a, $home);
        app(AlbumService::class)->addImage($this->me, $b, $home);
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);

        $this->folderPageFor($home)
            ->call('setCategoryOfSelected', [$a->uuid], $category->id)->assertDispatched('toast', message: '1 image moved to the category.', kind: 'success')
            ->call('addSelectedToFolder', [$a->uuid, $b->uuid], $target->id)->assertDispatched('toast', message: '2 images added to the folder.', kind: 'success');

        $this->assertSame($category->id, $a->fresh()->category_id);
        $this->assertNull($b->fresh()->category_id);
        $this->assertSame(2, $target->images()->count());
    }

    public function test_delete_moves_only_my_ticked_images_to_recently_deleted_and_says_what_stayed(): void
    {
        [$mine, $untouched] = $this->myImages(2);
        $folder = app(AlbumService::class)->createRoot($this->other, 'Shared');
        $theirs = Image::factory()->create(['owner_id' => $this->other->id]);
        app(AlbumService::class)->addImage($this->other, $theirs, $folder);
        app(AlbumService::class)->share($this->other, $folder, $this->me, AlbumRole::Contributor);
        app(AlbumService::class)->addImage($this->me, $mine, $folder);

        $this->folderPageFor($folder)
            ->call('deleteSelected', [$mine->uuid, $theirs->uuid, 'not-a-uuid'])
            ->assertDispatched('toast', message: '1 image moved to Recently deleted. 1 was not yours and stayed.', kind: 'info');

        $this->assertSoftDeleted('images', ['uuid' => $mine->uuid]);
        $this->assertNotSoftDeleted('images', ['uuid' => $theirs->uuid]);
        $this->assertNotSoftDeleted('images', ['uuid' => $untouched->uuid]);
    }

    public function test_delete_with_nothing_ticked_says_so_on_both_pages(): void
    {
        [$a] = $this->myImages(1);
        $folder = app(AlbumService::class)->createRoot($this->me, 'Home');

        $this->folderPageFor($folder)->call('deleteSelected', [])->assertDispatched('toast', message: 'Select some images first.', kind: 'info');
        Livewire::actingAs($this->me)->test(Images::class)->call('deleteSelected', [])->assertDispatched('toast', message: 'Select some images first.', kind: 'info');
        $this->assertNotSoftDeleted('images', ['uuid' => $a->uuid]);
    }

    public function test_the_images_page_delete_works_with_the_given_ids(): void
    {
        [$a, $b] = $this->myImages(2);

        Livewire::actingAs($this->me)->test(Images::class)->call('deleteSelected', [$a->uuid])
            ->assertDispatched('toast', message: '1 image moved to Recently deleted.', kind: 'success');

        $this->assertSoftDeleted('images', ['uuid' => $a->uuid]);
        $this->assertNotSoftDeleted('images', ['uuid' => $b->uuid]);
    }

    public function test_the_folder_page_has_the_options_buttons_and_the_picker(): void
    {
        $folder = app(AlbumService::class)->createRoot($this->me, 'Home');

        $this->actingAs($this->me)->get(route('collection.type.show', ['albums', $folder->id]))->assertOk()
            ->assertSee('data-testid="bulk-category"', false)->assertSee('data-testid="bulk-folder"', false)
            ->assertSee('data-testid="bulk-delete"', false)->assertSee('collection-selection');
    }
    public function test_a_selection_longer_than_one_action_handles_is_cut_and_the_toast_says_so(): void
    {
        $mine = Image::factory()->create(['owner_id' => $this->me->id]);
        $ids = array_map(fn () => (string) \Illuminate\Support\Str::uuid(), range(1, BulkImageService::MAX_IDS_PER_ACTION + 5));
        $ids[] = $mine->uuid; // beyond the cut: not handled this time

        $page = Livewire::actingAs($this->me)->test(\App\Livewire\Collection\Images::class)->call('deleteSelected', $ids);

        $page->assertDispatched('toast', fn ($name, $params) => str_contains($params['message'], 'Only the first ' . BulkImageService::MAX_IDS_PER_ACTION . ' were handled'));
        $this->assertNull(Image::onlyTrashed()->find($mine->uuid), 'the image past the cut stays untouched');
    }
}
