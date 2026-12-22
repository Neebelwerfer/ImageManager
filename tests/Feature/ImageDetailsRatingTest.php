<?php

namespace Tests\Feature;

use App\Livewire\Modal\Image\Details;
use App\Models\Image;
use App\Models\ImageRating;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\RatingService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M6 T6.3 / V34: the stars and the average in the image Details modal. */
class ImageDetailsRatingTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $folders;
    private User $owner;
    private User $viewer;
    private Image $image;
    private $album;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->folders = app(AlbumService::class);
        $this->owner = User::factory()->create();
        $this->viewer = User::factory()->create();
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->album = $this->folders->createRoot($this->owner, 'Family');
        $this->folders->addImage($this->owner, $this->image, $this->album);
        $this->folders->share($this->owner, $this->album, $this->viewer, AlbumRole::Viewer);
    }

    protected function tearDown(): void
    {
        foreach (Image::withTrashed()->get() as $image) {
            $image->forceDelete();
        }
        parent::tearDown();
    }

    private function details(User $as)
    {
        return Livewire::actingAs($as)->test(Details::class, ['imageUuid' => $this->image->uuid]);
    }

    public function test_unrated_shows_five_empty_stars_and_no_average(): void
    {
        $html = $this->details($this->owner)->assertSeeHtml('data-testid="rating"')->html();

        $this->assertSame(5, substr_count($html, '☆'));
        $this->assertSame(0, substr_count($html, '★'));
        $this->assertStringNotContainsString('Average', $html);
    }

    public function test_clicking_a_star_sets_it_and_clicking_the_same_star_clears_it(): void
    {
        $component = $this->details($this->owner)->call('rate', 3);

        $this->assertSame(3, ImageRating::where('user_id', $this->owner->id)->value('rating'));
        $html = $component->html();
        $this->assertSame(3, substr_count($html, '★'));
        $this->assertSame(2, substr_count($html, '☆'));

        $component->call('rate', 5);
        $this->assertSame(5, ImageRating::where('user_id', $this->owner->id)->value('rating'));

        $component->call('rate', 5);
        $this->assertSame(0, ImageRating::count());
        $this->assertSame(0, substr_count($component->html(), '★'));
    }

    public function test_the_average_line_appears_only_from_two_raters_and_shows_the_count(): void
    {
        $owner = $this->details($this->owner)->call('rate', 5);
        $this->assertStringNotContainsString('Average', $owner->html());

        $this->details($this->viewer)->call('rate', 4);

        $html = $this->details($this->owner)->assertSeeHtml('data-testid="rating-average"')->html();
        $this->assertStringContainsString('Average 4.5 · 2 ratings', $html);
    }

    public function test_a_viewer_can_rate_and_sees_only_their_own_stars(): void
    {
        $this->details($this->owner)->call('rate', 1);
        $component = $this->details($this->viewer)->call('rate', 5);

        $this->assertSame(5, substr_count($component->html(), '★'), 'the viewer sees their own five stars, not the owner\'s one');
        $this->assertSame(5, ImageRating::where('user_id', $this->viewer->id)->value('rating'));
    }

    public function test_forged_values_change_nothing(): void
    {
        $component = $this->details($this->owner);

        foreach ([0, 6, -3, 99] as $bad) {
            $component->call('rate', $bad);
        }

        $this->assertSame(0, ImageRating::count());
    }

    public function test_someone_who_lost_access_after_opening_no_longer_sees_the_average_or_their_stars(): void
    {
        $this->details($this->owner)->call('rate', 5);
        $component = $this->details($this->viewer)->call('rate', 3);
        $this->assertStringContainsString('Average 4.0 · 2 ratings', $component->html());

        $this->folders->removeParticipant($this->owner, $this->album, $this->viewer);
        $html = $component->call('$refresh')->html();

        $this->assertStringNotContainsString('Average', $html);
        $this->assertSame(0, substr_count($html, '★'), 'not even their own stars: the image is no longer theirs to see');
    }

    public function test_a_stranger_cannot_open_details_of_a_rated_image(): void
    {
        $this->details($this->owner)->call('rate', 5);
        $stranger = User::factory()->create();

        $this->details($stranger)->assertNotFound();
    }

    public function test_the_page_never_contains_another_persons_rating(): void
    {
        $this->details($this->owner)->call('rate', 1);
        $viewerView = $this->details($this->viewer)->call('rate', 4);

        // The viewer's page: their own four stars and the average of both (2.5), but not a per-person list.
        $html = $viewerView->html();
        $this->assertSame(4, substr_count($html, '★'));
        $this->assertStringContainsString('Average 2.5 · 2 ratings', $html);
        $this->assertStringNotContainsString($this->owner->name . ' rated', $html);
        $this->assertStringNotContainsString('image_ratings', json_encode($viewerView->snapshot));
    }

    public function test_someone_who_lost_access_after_opening_cannot_rate(): void
    {
        $component = $this->details($this->viewer);
        $this->folders->removeParticipant($this->owner, $this->album, $this->viewer);

        // A real request turns this into a 404 page; a component test sees the exception itself.
        try {
            $component->call('rate', 4);
            $this->fail('someone without access must get "not found"');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }

        $this->assertSame(0, ImageRating::count());
    }
}
