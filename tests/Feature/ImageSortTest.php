<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageListService;
use App\Services\RatingService;
use App\Support\ImageSort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M14 T14.5 (U57, U58): date taken, date added and my rating, each either way, on every list except Recently deleted. */
class ImageSortTest extends TestCase
{
    use RefreshDatabase;

    private ImageListService $lists;
    private User $me;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lists = app(ImageListService::class);
        [$this->me, $this->other] = User::factory()->count(2)->create()->all();
    }

    private function image(string $takenAt, string $addedAt, ?User $owner = null): Image
    {
        return Image::factory()->create(['owner_id' => ($owner ?? $this->me)->id, 'taken_at' => $takenAt, 'created_at' => $addedAt]);
    }

    private function ids($query): array
    {
        return $query->pluck('images.uuid')->all();
    }

    public function test_the_default_is_newest_taken_first_not_newest_added(): void
    {
        $takenLongAgoAddedToday = $this->image('2019-05-01 12:00:00', '2026-12-27 10:00:00');
        $takenRecentlyAddedEarlier = $this->image('2026-06-01 12:00:00', '2026-06-02 10:00:00');

        $this->assertSame([$takenRecentlyAddedEarlier->uuid, $takenLongAgoAddedToday->uuid], $this->ids($this->lists->forImagesPage($this->me)));
    }

    public function test_date_taken_either_way_and_equal_dates_keep_a_fixed_place_by_id_in_the_same_direction(): void
    {
        $old = $this->image('2020-01-01 10:00:00', '2026-01-01 00:00:00');
        $tieA = $this->image('2021-01-01 10:00:00', '2026-01-01 00:00:00');
        $tieB = $this->image('2021-01-01 10:00:00', '2026-01-01 00:00:00');
        $new = $this->image('2022-01-01 10:00:00', '2026-01-01 00:00:00');
        $tiesAscending = collect([$tieA, $tieB])->sortBy('uuid')->pluck('uuid')->all();

        $this->assertSame([$old->uuid, ...$tiesAscending, $new->uuid], $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::TAKEN, ImageSort::ASC)));
        $this->assertSame([$new->uuid, ...array_reverse($tiesAscending), $old->uuid], $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::TAKEN, ImageSort::DESC)));
    }

    public function test_date_added_ignores_the_date_taken_and_breaks_ties_by_date_taken(): void
    {
        $first = $this->image('2026-05-01 00:00:00', '2026-01-01 10:00:00');
        $tiedEarlierTaken = $this->image('2020-01-01 00:00:00', '2026-02-01 10:00:00');
        $tiedLaterTaken = $this->image('2025-01-01 00:00:00', '2026-02-01 10:00:00');

        $this->assertSame(
            [$tiedLaterTaken->uuid, $tiedEarlierTaken->uuid, $first->uuid],
            $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::ADDED, ImageSort::DESC))
        );
        $this->assertSame(
            [$first->uuid, $tiedEarlierTaken->uuid, $tiedLaterTaken->uuid],
            $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::ADDED, ImageSort::ASC))
        );
    }

    public function test_my_rating_puts_unrated_images_last_in_both_directions_and_uses_only_my_own_rating(): void
    {
        $ratings = app(RatingService::class);
        $five = $this->image('2020-01-01 00:00:00', '2026-01-01 00:00:00');
        $two = $this->image('2021-01-01 00:00:00', '2026-01-01 00:00:00');
        $unratedOlder = $this->image('2022-01-01 00:00:00', '2026-01-01 00:00:00');
        $unratedNewer = $this->image('2023-01-01 00:00:00', '2026-01-01 00:00:00');
        $ratings->set($this->me, $five, 5);
        $ratings->set($this->me, $two, 2);
        // Someone else's rating of an image of mine changes nothing in my list.
        $ratings->set($this->me, $unratedOlder, 1);
        $ratings->clear($this->me, $unratedOlder);
        app()->make(\Illuminate\Database\DatabaseManager::class)->table('image_ratings')->insert(['user_id' => $this->other->id, 'image_uuid' => $unratedNewer->uuid, 'rating' => 5, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(
            [$five->uuid, $two->uuid, $unratedNewer->uuid, $unratedOlder->uuid],
            $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::RATING, ImageSort::DESC))
        );
        $this->assertSame(
            [$two->uuid, $five->uuid, $unratedNewer->uuid, $unratedOlder->uuid],
            $this->ids($this->lists->forImagesPage($this->me, '', false, false, ImageSort::RATING, ImageSort::ASC)),
            'unrated stay last when the direction is turned, and inside one rating the newest taken is first whichever way'
        );
    }

    public function test_the_sort_applies_to_folder_and_category_lists_too(): void
    {
        $folder = app(AlbumService::class)->createRoot($this->me, 'Trip');
        $category = ImageCategory::create(['name' => 'Trips', 'owner_id' => $this->me->id]);
        $older = $this->image('2020-01-01 00:00:00', '2026-01-01 00:00:00');
        $newer = $this->image('2021-01-01 00:00:00', '2026-01-01 00:00:00');
        foreach ([$older, $newer] as $image) {
            app(AlbumService::class)->addImage($this->me, $image, $folder->id);
            $image->forceFill(['category_id' => $category->id])->save();
        }

        $this->assertSame([$older->uuid, $newer->uuid], $this->ids($this->lists->forFolder($this->me, $folder, false, '', ImageSort::TAKEN, ImageSort::ASC)));
        $this->assertSame([$older->uuid, $newer->uuid], $this->ids($this->lists->forCategory($this->me, $category->id, '', ImageSort::TAKEN, ImageSort::ASC)));
    }

    public function test_an_unknown_value_in_the_service_counts_as_the_default(): void
    {
        $old = $this->image('2020-01-01 00:00:00', '2026-01-01 00:00:00');
        $new = $this->image('2021-01-01 00:00:00', '2026-01-01 00:00:00');

        $this->assertSame([$new->uuid, $old->uuid], $this->ids($this->lists->forImagesPage($this->me, '', false, false, 'nonsense; drop table images', 'sideways')));
    }

    public function test_the_endpoint_takes_sort_and_dir_and_refuses_unknown_values(): void
    {
        $old = $this->image('2020-01-01 00:00:00', '2026-01-01 00:00:00');
        $new = $this->image('2021-01-01 00:00:00', '2026-01-01 00:00:00');

        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images', 'sort' => 'taken', 'dir' => 'asc']))
            ->assertOk()->assertJsonPath('ids', [$old->uuid, $new->uuid]);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images']))->assertOk()->assertJsonPath('ids', [$new->uuid, $old->uuid]);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images', 'sort' => 'size']))->assertStatus(422);
        $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'images', 'dir' => 'up']))->assertStatus(422);
    }

    public function test_recently_deleted_ignores_the_sort(): void
    {
        $first = $this->image('2020-01-01 00:00:00', '2026-01-01 00:00:00');
        $second = $this->image('2021-01-01 00:00:00', '2026-01-01 00:00:00');
        $first->forceFill(['deleted_at' => now()->subMinutes(10)])->save();
        $second->forceFill(['deleted_at' => now()->subMinutes(5)])->save();

        $plain = $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'deleted']))->json('ids');
        $sorted = $this->actingAs($this->me)->getJson(route('grid.list', ['source' => 'deleted', 'sort' => 'added', 'dir' => 'asc']))->json('ids');

        $this->assertSame($plain, $sorted);
        $this->assertSame([$second->uuid, $first->uuid], $plain, 'newest deletion first');
    }
}
