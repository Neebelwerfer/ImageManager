<?php

namespace Tests\Feature;

use App\Livewire\Collection\Deleted;
use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M4 U17-U19: the Recently deleted page. */
class DeletedPageTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
    }

    private function deletedImage(User $owner, int $minutesAgo = 60): Image
    {
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        $this->writeImageFiles($image);
        $image->delete();
        Image::withTrashed()->whereKey($image->uuid)->update(['deleted_at' => now()->subMinutes($minutesAgo)]);

        return $image;
    }

    public function test_guests_go_to_login_and_the_route_is_not_taken_by_the_collection_catch_all(): void
    {
        $this->get(route('collection.deleted'))->assertRedirect(route('login'));
        $this->assertSame('/collection/deleted', route('collection.deleted', [], false));
        $this->actingAs($this->owner)->get(route('collection.deleted'))->assertOk()->assertSee('Recently deleted');
    }

    public function test_the_images_page_links_to_it(): void
    {
        $this->actingAs($this->owner)->get(route('collection'))->assertOk()->assertSee(route('collection.deleted'), false);
    }

    public function test_empty_state_and_the_one_day_line(): void
    {
        Livewire::actingAs($this->owner)->test(Deleted::class)
            ->assertSee('Nothing deleted recently.')
            ->assertSee('removed for good after 1 day')
            ->assertDontSee('Restore');
    }

    public function test_shows_only_my_deleted_images_with_time_left_and_owner_only_thumbnails(): void
    {
        $mine = $this->deletedImage($this->owner, 60);
        $theirs = $this->deletedImage(User::factory()->create(), 60);
        Image::factory()->create(['owner_id' => $this->owner->id]);

        $component = Livewire::actingAs($this->owner)->test(Deleted::class);

        $component->assertSee(route('deleted.thumbnail', $mine->uuid), false)
            ->assertDontSee($theirs->uuid)
            ->assertSee('Removed in 23 h');
        $this->assertCount(1, $component->instance()->images);
    }

    public function test_time_left_text_at_the_edges(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
        try {
            $grace = Image::SOFT_DELETE_GRACE_DAYS * 24 * 60;
            $secondsLeft = function (int $secondsLeft) {
                $image = Image::factory()->create(['owner_id' => $this->owner->id]);
                $image->delete();
                Image::withTrashed()->whereKey($image->uuid)->update(['deleted_at' => now()->subDays(Image::SOFT_DELETE_GRACE_DAYS)->addSeconds($secondsLeft)]);

                return Deleted::timeLeftText(Image::withTrashed()->find($image->uuid));
            };

            $this->assertSame('Removed in 24 h', $secondsLeft($grace * 60));
            $this->assertSame('Removed in 23 h', $secondsLeft(($grace - 27) * 60));
            $this->assertSame('Removed in 1 h', $secondsLeft(118 * 60));
            $this->assertSame('Removed in 1 h', $secondsLeft(61 * 60));
            $this->assertSame('Removed in 60 min', $secondsLeft(60 * 60));
            $this->assertSame('Removed in 40 min', $secondsLeft(40 * 60));
            $this->assertSame('Removed in 1 min', $secondsLeft(10), '10 seconds left still reads 1 min, never 0');
            $this->assertSame('Removed within the hour', $secondsLeft(0));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_emptying_the_last_page_steps_back_and_shows_the_images_that_are_left(): void
    {
        foreach (range(1, Deleted::PAGE_SIZE + 10) as $i) {
            Image::factory()->create(['owner_id' => $this->owner->id])->delete();
        }

        $component = Livewire::actingAs($this->owner)->test(Deleted::class)->call('setPage', 2);
        $pageTwo = $component->instance()->images->pluck('uuid')->all();
        $this->assertCount(10, $pageTwo);

        $component->set('selected', $pageTwo)->call('restore');

        $this->assertSame(1, $component->instance()->getPage(), 'steps back to the last page that has images');
        $this->assertCount(Deleted::PAGE_SIZE, $component->instance()->images->items());
        $component->assertDontSee('Nothing deleted recently.');

        // Same for Delete now, and for the very last image of everything.
        $component->set('selected', $component->instance()->images->pluck('uuid')->all())->call('deleteNow');
        $component->assertSee('Nothing deleted recently.');
        $this->assertSame(1, $component->instance()->getPage());
    }

    public function test_changing_page_clears_the_selection(): void
    {
        foreach (range(1, Deleted::PAGE_SIZE + 2) as $i) {
            Image::factory()->create(['owner_id' => $this->owner->id])->delete();
        }

        $component = Livewire::actingAs($this->owner)->test(Deleted::class);
        $component->set('selected', $component->instance()->images->pluck('uuid')->take(3)->all())
            ->call('nextPage')
            ->assertSet('selected', []);
    }
    public function test_restore_brings_selected_images_back_and_clears_the_selection(): void
    {
        $a = $this->deletedImage($this->owner, 10);
        $b = $this->deletedImage($this->owner, 20);

        Livewire::actingAs($this->owner)->test(Deleted::class)
            ->set('selected', [$a->uuid])
            ->call('restore')
            ->assertSet('selected', [])
            ->assertSee('1 image restored.')
            ->assertSee(route('deleted.thumbnail', $b->uuid), false)
            ->assertDontSee(route('deleted.thumbnail', $a->uuid), false);

        $this->assertNull(Image::onlyTrashed()->find($a->uuid));
        $this->assertNotNull(Image::onlyTrashed()->find($b->uuid));
    }

    public function test_restore_names_the_albums_it_left_out(): void
    {
        $albumOwner = User::factory()->create();
        $albums = app(AlbumService::class);
        $album = $albums->createRoot($albumOwner, 'Family');
        $sub = $albums->createSubfolder($albumOwner, $album, 'Holiday');
        $albums->share($albumOwner, $album, $this->owner, AlbumRole::Viewer);
        $image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $image->delete();
        // A left-over link to a folder the person may no longer add to (a demotion now removes such links itself).
        \DB::table('album_images')->insert(['album_id' => $sub->id, 'image_uuid' => $image->uuid, 'added_by' => $this->owner->id]);

        Livewire::actingAs($this->owner)->test(Deleted::class)
            ->set('selected', [$image->uuid])
            ->call('restore')
            ->assertSee('1 image restored.')
            ->assertSee('these folders, because you may no longer add images to them: Family / Holiday.')
            ->call('dismissNotice')
            ->assertDontSee('Holiday');
    }

    public function test_delete_now_removes_selected_for_good_and_ignores_foreign_ids(): void
    {
        $mine = $this->deletedImage($this->owner);
        $theirs = $this->deletedImage(User::factory()->create());

        Livewire::actingAs($this->owner)->test(Deleted::class)
            ->set('selected', [$mine->uuid, $theirs->uuid, 'junk'])
            ->call('deleteNow')
            ->assertSee('1 image deleted for good.')
            ->assertSet('selected', []);

        $this->assertNull(Image::withTrashed()->find($mine->uuid));
        $this->assertNotNull(Image::withTrashed()->find($theirs->uuid));
    }

    public function test_actions_with_nothing_selected_do_nothing(): void
    {
        $image = $this->deletedImage($this->owner);

        Livewire::actingAs($this->owner)->test(Deleted::class)->call('restore')->call('deleteNow');

        $this->assertTrue(Image::withTrashed()->find($image->uuid)->trashed());
    }

    public function test_paging_shows_fifty_per_page(): void
    {
        foreach (range(1, Deleted::PAGE_SIZE + 3) as $i) {
            $image = Image::factory()->create(['owner_id' => $this->owner->id]);
            $image->delete();
        }

        $component = Livewire::actingAs($this->owner)->test(Deleted::class);
        $this->assertCount(Deleted::PAGE_SIZE, $component->instance()->images->items());
        $this->assertSame(Deleted::PAGE_SIZE + 3, $component->instance()->images->total());
    }
}
