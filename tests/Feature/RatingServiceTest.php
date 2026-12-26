<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageRating;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\RatingService;
use App\Support\Enums\AlbumRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/** M6 T6.2 / V33: personal ratings, who may rate, and who counts in the average. */
class RatingServiceTest extends TestCase
{
    use RefreshDatabase;

    private RatingService $ratings;
    private AlbumService $folders;
    private User $owner;
    private Image $image;
    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ratings = app(RatingService::class);
        $this->folders = app(AlbumService::class);
        $this->owner = User::factory()->create();
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->album = $this->folders->createRoot($this->owner, 'Family');
        $this->folders->addImage($this->owner, $this->image, $this->album);
    }

    protected function tearDown(): void
    {
        foreach (Image::withTrashed()->get() as $image) {
            $image->forceDelete();
        }
        parent::tearDown();
    }

    private function sharedWith(AlbumRole $role): User
    {
        $person = User::factory()->create();
        $this->folders->share($this->owner, $this->album, $person, $role);

        return $person;
    }

    public function test_the_owner_a_contributor_and_a_viewer_may_rate_and_a_stranger_may_not(): void
    {
        foreach ([$this->owner, $this->sharedWith(AlbumRole::Contributor), $this->sharedWith(AlbumRole::Viewer)] as $person) {
            $this->ratings->set($person, $this->image, 4);
            $this->assertSame(4, $this->ratings->mine($person, $this->image));
        }

        $stranger = User::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        $this->ratings->set($stranger, $this->image, 4);
    }

    public function test_a_stranger_cannot_clear_and_leaves_no_row(): void
    {
        $stranger = User::factory()->create();

        try {
            $this->ratings->clear($stranger, $this->image);
            $this->fail('a stranger must get "not found"');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, ImageRating::count());
        }
    }

    public function test_only_one_to_five_stars_are_accepted_in_the_service_and_in_the_database(): void
    {
        foreach ([0, 6, -1] as $bad) {
            try {
                $this->ratings->set($this->owner, $this->image, $bad);
                $this->fail("$bad stars must be refused");
            } catch (InvalidArgumentException) {
            }
        }
        $this->assertSame(0, ImageRating::count());

        // Its own savepoint: Postgres aborts the whole test transaction after a constraint error.
        try {
            DB::transaction(fn () => DB::table('image_ratings')->insert(['user_id' => $this->owner->id, 'image_uuid' => $this->image->uuid, 'rating' => 6, 'created_at' => now(), 'updated_at' => now()]));
            $this->fail('the database check must refuse 6 stars');
        } catch (QueryException $e) {
            $this->assertStringContainsString('image_ratings_rating_between_1_and_5', $e->getMessage());
        }
        $this->assertSame(0, ImageRating::count());
    }

    public function test_rating_twice_keeps_one_row_with_the_new_value_and_clear_removes_it(): void
    {
        $this->ratings->set($this->owner, $this->image, 2);
        $this->ratings->set($this->owner, $this->image, 5);

        $this->assertSame(1, ImageRating::count());
        $this->assertSame(5, $this->ratings->mine($this->owner, $this->image));

        $this->ratings->clear($this->owner, $this->image);

        $this->assertNull($this->ratings->mine($this->owner, $this->image));
        $this->assertSame(0, ImageRating::count());
    }

    public function test_the_average_is_shown_from_two_raters_with_one_decimal(): void
    {
        $this->ratings->set($this->owner, $this->image, 5);
        $one = $this->ratings->summary($this->owner, $this->image);
        $this->assertSame(['mine' => 5, 'average' => null, 'count' => 1], $one, 'one rater: no average, it would only repeat my own number');

        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($viewer, $this->image, 4);
        $two = $this->ratings->summary($this->owner, $this->image);
        $this->assertSame([5, 4.5, 2], [$two['mine'], $two['average'], $two['count']]);

        $contributor = $this->sharedWith(AlbumRole::Contributor);
        $this->ratings->set($contributor, $this->image, 4);
        $three = $this->ratings->summary($contributor, $this->image);
        $this->assertSame([4, 4.3, 3], [$three['mine'], $three['average'], $three['count']], '5, 4 and 4 average to 4.33, shown as 4.3');
    }

    public function test_the_summary_never_carries_another_persons_number(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($this->owner, $this->image, 1);
        $this->ratings->set($viewer, $this->image, 5);

        $this->assertSame(['mine', 'average', 'count'], array_keys($this->ratings->summary($this->owner, $this->image)));
    }

    public function test_someone_who_cannot_see_the_image_gets_the_empty_summary(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($viewer, $this->image, 3);

        $this->assertSame(['mine' => null, 'average' => null, 'count' => 0], $this->ratings->summary(User::factory()->create(), $this->image));
    }

    public function test_someone_who_lost_access_stops_counting_and_counts_again_when_access_returns(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        // Someone else keeps access to the folder without rating: a check that only asks "does the folder have any share" would still count the viewer.
        $this->sharedWith(AlbumRole::Contributor);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($viewer, $this->image, 3);
        $this->assertSame([4.0, 2], $this->averageAndCount());

        $this->folders->removeParticipant($this->owner, $this->album, $viewer);
        $this->assertSame([null, 1], $this->averageAndCount(), 'the row is kept but not counted');
        $this->assertSame(2, ImageRating::count());

        $this->folders->share($this->owner, $this->album, $viewer, AlbumRole::Viewer);
        $this->assertSame([4.0, 2], $this->averageAndCount());
    }

    public function test_a_rating_through_a_subfolder_counts_like_one_through_the_root(): void
    {
        $sub = $this->folders->createSubfolder($this->owner, $this->album, '2025');
        $inSub = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->folders->addImage($this->owner, $inSub, $sub);
        $viewer = $this->sharedWith(AlbumRole::Viewer);

        $this->ratings->set($this->owner, $inSub, 2);
        $this->ratings->set($viewer, $inSub, 4);

        $summary = $this->ratings->summary($viewer, $inSub);
        $this->assertSame([3.0, 2], [$summary['average'], $summary['count']]);
    }

    public function test_a_manager_counts(): void
    {
        $manager = $this->sharedWith(AlbumRole::Manager);
        $this->ratings->set($this->owner, $this->image, 4);
        $this->ratings->set($manager, $this->image, 2);

        $this->assertSame([3.0, 2], $this->averageAndCount());
    }

    public function test_access_through_a_second_tree_is_enough_when_the_first_tree_is_not_shared_with_the_rater(): void
    {
        $other = $this->folders->createRoot($this->owner, 'Friends');
        $this->folders->addImage($this->owner, $this->image, $other);
        $person = User::factory()->create();
        $this->folders->share($this->owner, $other, $person, AlbumRole::Viewer);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($person, $this->image, 3);

        $this->assertSame([4.0, 2], $this->averageAndCount(), 'only the second tree is shared with this person, and that is enough');
    }

    public function test_the_owner_of_a_folder_counts_for_someone_elses_image_filed_in_it(): void
    {
        $contributor = $this->sharedWith(AlbumRole::Contributor);
        $theirs = Image::factory()->create(['owner_id' => $contributor->id]);
        $this->folders->addImage($contributor, $theirs, $this->album);

        $this->ratings->set($contributor, $theirs, 5);
        $this->ratings->set($this->owner, $theirs, 3);

        $summary = $this->ratings->summary($this->owner, $theirs);
        $this->assertSame([3, 4.0, 2], [$summary['mine'], $summary['average'], $summary['count']], 'the folder owner counts through albums.owner_id, not through the image owner');
    }

    public function test_a_deleted_image_cannot_be_rated_keeps_its_ratings_and_gets_them_back_on_restore(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($viewer, $this->image, 3);

        $this->image->delete();

        try {
            $this->ratings->set($this->owner, $this->image, 1);
            $this->fail('a deleted image cannot be rated');
        } catch (ModelNotFoundException) {
        }
        $this->assertSame(2, ImageRating::count(), 'the ratings are kept while the image is in Recently deleted');

        $this->image->restore();

        $this->assertSame([4.0, 2], $this->averageAndCount());
    }

    public function test_deleting_an_image_for_good_removes_its_ratings_only(): void
    {
        $other = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($this->owner, $other, 2);

        $this->image->forceDelete();

        $this->assertSame([$other->uuid], ImageRating::pluck('image_uuid')->all());
    }

    private function averageAndCount(): array
    {
        $summary = $this->ratings->summary($this->owner, $this->image);

        return [$summary['average'], $summary['count']];
    }
}
