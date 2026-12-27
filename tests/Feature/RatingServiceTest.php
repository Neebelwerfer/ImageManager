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

/** M6 T6.2 / V33: personal ratings and who may rate (the shared average was dropped in M14). */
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

    public function test_someone_who_cannot_see_the_image_gets_no_rating_and_nobody_sees_another_persons_number(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($viewer, $this->image, 3);

        $this->assertSame(5, $this->ratings->mine($this->owner, $this->image));
        $this->assertSame(3, $this->ratings->mine($viewer, $this->image));
        $this->assertNull($this->ratings->mine(User::factory()->create(), $this->image));
    }

    public function test_someone_who_lost_access_sees_nothing_but_the_row_is_kept_and_returns_with_the_access(): void
    {
        $viewer = $this->sharedWith(AlbumRole::Viewer);
        $this->ratings->set($viewer, $this->image, 3);

        $this->folders->removeParticipant($this->owner, $this->album, $viewer);
        $this->assertNull($this->ratings->mine($viewer, $this->image));
        $this->assertSame(1, ImageRating::count());

        $this->folders->share($this->owner, $this->album, $viewer, AlbumRole::Viewer);
        $this->assertSame(3, $this->ratings->mine($viewer, $this->image));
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

        $this->assertSame(5, $this->ratings->mine($this->owner, $this->image));
        $this->assertSame(3, $this->ratings->mine($viewer, $this->image));
    }

    public function test_deleting_an_image_for_good_removes_its_ratings_only(): void
    {
        $other = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->ratings->set($this->owner, $this->image, 5);
        $this->ratings->set($this->owner, $other, 2);

        $this->image->forceDelete();

        $this->assertSame([$other->uuid], ImageRating::pluck('image_uuid')->all());
    }
}
