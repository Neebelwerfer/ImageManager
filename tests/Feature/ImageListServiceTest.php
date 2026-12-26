<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageListService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M10 T10.1: which images each list holds and in which order, and the two endpoints the endless-scroll grid uses. */
class ImageListServiceTest extends TestCase
{
    use RefreshDatabase;
    use WritesImageFiles;

    private ImageListService $lists;
    private AlbumService $albums;
    private User $me;
    private User $other;
    private Album $family;
    private Album $y2025;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lists = app(ImageListService::class);
        $this->albums = app(AlbumService::class);
        [$this->me, $this->other] = User::factory()->count(2)->create()->all();
        $this->family = $this->albums->createRoot($this->me, 'Family');
        $this->y2025 = $this->albums->createSubfolder($this->me, $this->family, '2025');
    }

    private function image(User $owner, ?string $createdAt = null, array $tags = []): Image
    {
        $image = Image::factory()->create(['owner_id' => $owner->id] + ($createdAt ? ['created_at' => $createdAt] : []));
        foreach ($tags as $tag) {
            $image->tags()->attach(Tags::firstOrCreate(['name' => $tag]), ['added_by' => $owner->id]);
        }

        return $image;
    }

    private function ids($query): array
    {
        return $query->pluck('images.uuid')->all();
    }

    // ---- the lists

    public function test_every_list_is_newest_first_and_ties_go_by_id_descending(): void
    {
        $old = $this->image($this->me, '2026-01-01 10:00:00');
        $new = $this->image($this->me, '2026-03-01 10:00:00');
        $tieA = $this->image($this->me, '2026-02-01 10:00:00');
        $tieB = $this->image($this->me, '2026-02-01 10:00:00');
        $tied = collect([$tieA, $tieB])->sortByDesc('uuid')->pluck('uuid')->all();

        $this->assertSame([$new->uuid, ...$tied, $old->uuid], $this->ids($this->lists->forImagesPage($this->me)));
    }

    public function test_the_images_page_list_is_mine_unless_shared_is_asked_for_and_unsorted_means_no_folder(): void
    {
        $mine = $this->image($this->me);
        $inFolder = $this->image($this->me);
        $this->albums->addImage($this->me, $inFolder, $this->family);
        $theirs = $this->image($this->other);
        $theirFolder = $this->albums->createRoot($this->other, 'Theirs');
        $this->albums->addImage($this->other, $theirs, $theirFolder);
        $this->albums->share($this->other, $theirFolder, $this->me, AlbumRole::Viewer);
        $stranger = $this->image($this->other);

        $this->assertEqualsCanonicalizing([$mine->uuid, $inFolder->uuid], $this->ids($this->lists->forImagesPage($this->me)));
        $this->assertEqualsCanonicalizing([$mine->uuid, $inFolder->uuid, $theirs->uuid], $this->ids($this->lists->forImagesPage($this->me, '', false, true)));
        $this->assertSame([$mine->uuid], $this->ids($this->lists->forImagesPage($this->me, '', true)));
        $this->assertNotContains($stranger->uuid, $this->ids($this->lists->forImagesPage($this->me, '', false, true)));
    }

    public function test_tags_filter_the_images_page_list(): void
    {
        $beach = $this->image($this->me, null, ['beach']);
        $this->image($this->me, null, ['mountain']);

        $this->assertSame([$beach->uuid], $this->ids($this->lists->forImagesPage($this->me, 'bea')));
        $this->assertCount(1, $this->ids($this->lists->forImagesPage($this->me, '-beach')));
    }

    public function test_a_folder_list_is_its_own_images_or_the_whole_tree_and_shows_an_image_once(): void
    {
        $own = $this->image($this->me);
        $below = $this->image($this->me);
        $both = $this->image($this->me);
        $this->albums->addImage($this->me, $own, $this->family);
        $this->albums->addImage($this->me, $below, $this->y2025);
        $this->albums->addImage($this->me, $both, $this->family);
        $this->albums->addImage($this->me, $both, $this->y2025);

        $this->assertEqualsCanonicalizing([$own->uuid, $both->uuid], $this->ids($this->lists->forFolder($this->me, $this->family, false)));
        $tree = $this->ids($this->lists->forFolder($this->me, $this->family, true));
        $this->assertEqualsCanonicalizing([$own->uuid, $below->uuid, $both->uuid], $tree);
        $this->assertSame(count($tree), count(array_unique($tree)));
    }

    public function test_the_subfolder_rule_a_search_always_reaches_below_and_browsing_only_in_the_all_view(): void
    {
        $this->assertFalse(ImageListService::includesSubfolders('folder', ''));
        $this->assertFalse(ImageListService::includesSubfolders('', '  '));
        $this->assertTrue(ImageListService::includesSubfolders('all', ''));
        $this->assertTrue(ImageListService::includesSubfolders('folder', 'beach'));
    }

    public function test_a_sharee_lists_a_shared_tree_and_a_stranger_gets_not_found(): void
    {
        $viewer = User::factory()->create();
        $this->albums->share($this->me, $this->family, $viewer, AlbumRole::Viewer);
        $below = $this->image($this->me);
        $this->albums->addImage($this->me, $below, $this->y2025);

        $this->assertSame([$below->uuid], $this->ids($this->lists->forFolder($viewer, $this->family, true)));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->lists->forFolder($this->other, $this->family, true);
    }

    public function test_a_category_list_is_mine_and_someone_elses_category_is_not_found(): void
    {
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $in = $this->image($this->me);
        $in->update(['category_id' => $category->id]);
        $this->image($this->me);

        $this->assertSame([$in->uuid], $this->ids($this->lists->forCategory($this->me, $category->id)));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->lists->forCategory($this->other, $category->id);
    }

    public function test_the_deleted_list_is_my_deleted_images_newest_deletion_first(): void
    {
        $first = $this->image($this->me);
        $second = $this->image($this->me);
        $live = $this->image($this->me);
        $theirs = $this->image($this->other);
        $first->forceFill(['deleted_at' => now()->subHours(3)])->saveQuietly();
        $second->forceFill(['deleted_at' => now()->subHour()])->saveQuietly();
        $theirs->forceFill(['deleted_at' => now()->subHour()])->saveQuietly();

        $this->assertSame([$second->uuid, $first->uuid], $this->ids($this->lists->forDeleted($this->me)));
    }

    public function test_ids_report_the_total_and_cut_a_long_list_with_a_truncated_flag(): void
    {
        foreach (range(1, 5) as $ignored) $this->image($this->me);

        $all = $this->lists->ids($this->lists->forImagesPage($this->me));
        $cut = $this->lists->ids($this->lists->forImagesPage($this->me), 3);

        $this->assertSame(['total' => 5, 'truncated' => false], ['total' => $all['total'], 'truncated' => $all['truncated']]);
        $this->assertCount(3, $cut['ids']);
        $this->assertSame(array_slice($all['ids'], 0, 3), $cut['ids'], 'the newest are kept');
        $this->assertSame(['total' => 5, 'truncated' => true], ['total' => $cut['total'], 'truncated' => $cut['truncated']]);
    }

    // ---- the endpoints

    public function test_the_list_endpoint_answers_with_ids_and_never_caches(): void
    {
        $a = $this->image($this->me, '2026-01-01 00:00:00');
        $b = $this->image($this->me, '2026-02-01 00:00:00');

        $response = $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images']))->assertOk()
            ->assertJson(['ids' => [$b->uuid, $a->uuid], 'total' => 2, 'truncated' => false]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_the_list_endpoint_follows_the_filters_the_page_has(): void
    {
        $beach = $this->image($this->me, null, ['beach']);
        $below = $this->image($this->me, null, ['beach']);
        $this->albums->addImage($this->me, $below, $this->y2025);
        $own = $this->image($this->me);
        $this->albums->addImage($this->me, $own, $this->family);

        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images', 'tags' => 'beach']))->assertJsonPath('total', 2);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images', 'unsorted' => 1]))->assertJsonPath('total', 1);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'album', 'id' => $this->family->id]))->assertJson(['ids' => [$own->uuid]]);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'album', 'id' => $this->family->id, 'view' => 'all']))->assertJsonPath('total', 2);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'album', 'id' => $this->family->id, 'tags' => 'beach']))->assertJson(['ids' => [$below->uuid]]);
    }

    public function test_the_list_endpoint_needs_a_login_and_hides_other_peoples_folders_and_categories(): void
    {
        $this->getJson(route('grid.list', ['source' => 'images']))->assertUnauthorized();
        $this->actingAs($this->other)->getJson(route('grid.list', ['source' => 'album', 'id' => $this->family->id]))->assertNotFound();
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $this->actingAs($this->other)->getJson(route('grid.list', ['source' => 'category', 'id' => $category->id]))->assertNotFound();
    }

    public function test_the_list_endpoint_refuses_malformed_input(): void
    {
        $this->actingAs($this->me);
        $this->getJson(route('grid.list'))->assertStatus(422);
        $this->getJson(route('grid.list', ['source' => 'everything']))->assertStatus(422);
        $this->getJson(route('grid.list', ['source' => 'album']))->assertStatus(422);
        $this->getJson(route('grid.list', ['source' => 'album', 'id' => 'abc']))->assertStatus(422);
        $this->getJson(route('grid.list', ['source' => 'images', 'view' => 'sideways']))->assertStatus(422);
        $this->getJson(route('grid.list', ['source' => 'images', 'tags' => str_repeat('x', 201)]))->assertStatus(422);
    }

    public function test_cards_say_whose_each_image_is_in_the_order_asked_and_leave_out_what_is_not_visible(): void
    {
        $mine = $this->image($this->me);
        $theirs = $this->image($this->other);
        $sharedFolder = $this->albums->createRoot($this->other, 'Shared');
        $shared = $this->image($this->other);
        $this->albums->addImage($this->other, $shared, $sharedFolder);
        $this->albums->share($this->other, $sharedFolder, $this->me, AlbumRole::Viewer);
        $ghost = (string) Str::uuid();

        $response = $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'images', 'ids' => [$shared->uuid, $theirs->uuid, $ghost, 'not-a-uuid', $mine->uuid]]))->assertOk();

        $this->assertSame([
            ['uuid' => $shared->uuid, 'owned' => false, 'label' => null],
            ['uuid' => $mine->uuid, 'owned' => true, 'label' => null],
        ], $response->json('cards'));
    }

    public function test_cards_carry_the_subfolder_label_only_when_the_list_reaches_into_subfolders(): void
    {
        $deep = $this->image($this->me);
        $this->albums->addImage($this->me, $deep, $this->y2025);
        $own = $this->image($this->me);
        $this->albums->addImage($this->me, $own, $this->family);
        $ids = [$deep->uuid, $own->uuid];
        $base = ['source' => 'album', 'id' => $this->family->id, 'ids' => $ids];

        $browsing = $this->actingAs($this->me)->getJson(route('grid.cards', $base))->json('cards');
        $all = $this->actingAs($this->me)->getJson(route('grid.cards', $base + ['view' => 'all']))->json('cards');
        $search = $this->actingAs($this->me)->getJson(route('grid.cards', $base + ['tags' => 'x']))->json('cards');

        $this->assertSame([null, null], array_column($browsing, 'label'));
        $this->assertSame(['2025', null], array_column($all, 'label'));
        $this->assertSame(['2025', null], array_column($search, 'label'));
    }

    public function test_cards_of_a_folder_nobody_may_open_are_not_found_and_too_many_ids_are_refused(): void
    {
        $image = $this->image($this->me);
        $this->actingAs($this->other)->getJson(route('grid.cards', ['source' => 'album', 'id' => $this->family->id, 'view' => 'all', 'ids' => [$image->uuid]]))->assertNotFound();

        $tooMany = array_map(fn () => (string) Str::uuid(), range(1, ImageListService::CARD_CHUNK_SIZE + 1));
        $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'images', 'ids' => $tooMany]))->assertStatus(422);
        $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'images']))->assertStatus(422);
    }

    public function test_deleted_cards_are_only_mine_and_only_for_the_deleted_source(): void
    {
        $gone = $this->image($this->me);
        $gone->forceFill(['deleted_at' => now()->subHour()])->saveQuietly();
        $live = $this->image($this->me);
        $theirs = $this->image($this->other);
        $theirs->forceFill(['deleted_at' => now()->subHour()])->saveQuietly();
        $ids = [$gone->uuid, $live->uuid, $theirs->uuid];

        $this->assertSame([$gone->uuid], array_column($this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'deleted', 'ids' => $ids]))->json('cards'), 'uuid'));
        $this->assertSame([$live->uuid], array_column($this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'images', 'ids' => $ids]))->json('cards'), 'uuid'));
        $this->assertSame([], $this->actingAs($this->other)->getJson(route('grid.cards', ['source' => 'deleted', 'ids' => [$gone->uuid]]))->json('cards'));
    }

    public function test_a_chunk_of_cards_costs_the_same_queries_for_5_as_for_60_images(): void
    {
        $folder = $this->albums->createRoot($this->me, 'Many');
        $child = $this->albums->createSubfolder($this->me, $folder, 'Child');
        $uuids = [];
        foreach (range(1, ImageListService::CARD_CHUNK_SIZE) as $ignored) {
            $image = $this->image($this->me);
            $this->albums->addImage($this->me, $image, $child);
            $uuids[] = $image->uuid;
        }
        $queries = function (array $ids) use ($folder) {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'album', 'id' => $folder->id, 'view' => 'all', 'ids' => $ids]))->assertOk();
            $count = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $count;
        };

        $this->assertSame($queries(array_slice($uuids, 0, 5)), $queries($uuids));
    }

    public function test_cards_of_someone_elses_or_a_missing_category_are_404_like_the_list(): void
    {
        $category = ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $image = $this->image($this->me);

        $this->actingAs($this->other)->getJson(route('grid.cards', ['source' => 'category', 'id' => $category->id, 'ids' => [$image->uuid]]))->assertNotFound();
        $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'category', 'id' => 999999, 'ids' => [$image->uuid]]))->assertNotFound();
        $this->actingAs($this->me)->getJson(route('grid.cards', ['source' => 'category', 'id' => $category->id, 'ids' => [$image->uuid]]))->assertOk();
    }

    public function test_the_pages_cut_a_search_text_the_endpoint_would_refuse_and_say_the_chunk_size_and_user(): void
    {
        $page = \Livewire\Livewire::actingAs($this->me)->test(\App\Livewire\Collection\Images::class)->set('tags', str_repeat('x', 500))->call('filter');
        $config = $page->viewData('gridConfig');

        $this->assertSame(ImageListService::SEARCH_MAX_CHARS, mb_strlen($config['params']['tags']));
        $this->getJson(route('grid.list', $config['params']))->assertOk();
        $this->assertSame(ImageListService::CARD_CHUNK_SIZE, $config['chunkSize']);
        $this->assertSame($this->me->id, $config['userId']);
    }

    public function test_images_deleted_in_the_same_second_keep_a_fixed_order(): void
    {
        $at = now()->subHour();
        $images = collect(range(1, 6))->map(fn () => $this->image($this->me));
        $images->each(fn ($image) => $image->forceFill(['deleted_at' => $at])->saveQuietly());

        $expected = $images->pluck('uuid')->sortDesc()->values()->all();

        $this->assertSame($expected, $this->ids($this->lists->forDeleted($this->me)));
    }

    public function test_the_thumbnail_may_be_kept_by_the_browser_but_not_by_shared_caches(): void
    {
        $image = $this->image($this->me);
        $this->writeImageFiles($image);

        $cache = $this->actingAs($this->me)->get('/thumbnail/' . $image->uuid)->assertOk()->headers->get('Cache-Control');

        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('max-age=86400', $cache);
        $this->assertStringContainsString('Cookie', (string) $this->actingAs($this->me)->get('/thumbnail/' . $image->uuid)->headers->get('Vary'), 'kept per login, not shared between people of one browser');
        $this->deleteImageFiles($image);
    }
}
