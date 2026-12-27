<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Models\User;
use App\Services\AlbumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M14 T14.4 (U56): the one-off removal of the old library. Uses a fake disk, never the real files. */
class DiscardAllImagesCommandTest extends TestCase
{
    use RefreshDatabase;
    use WritesImageFiles;

    private User $owner;
    private Image $image;
    private Image $trashed;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create();
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->trashed = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->trashed->delete();
        $this->writeImageFiles($this->image);
        $this->writeImageFiles($this->trashed);
        Storage::disk('local')->put('temp/old-upload', 'left over from the old upload');
    }

    protected function tearDown(): void
    {
        $this->app->maintenanceMode()->deactivate();
        parent::tearDown();
    }

    private function down(): void
    {
        $this->app->maintenanceMode()->activate([]);
    }

    public function test_it_refuses_to_run_while_the_app_is_up_and_changes_nothing(): void
    {
        $this->artisan('images:discard-all', ['--force' => true])->expectsOutputToContain('The app is up')->assertExitCode(1);

        $this->assertSame(2, Image::withTrashed()->count());
        $this->assertTrue(Storage::disk('local')->exists($this->image->getThumbnailPath()));
    }

    public function test_it_shows_the_counts_first_and_a_wrong_confirmation_removes_nothing(): void
    {
        $this->down();

        $this->artisan('images:discard-all')
            ->expectsOutputToContain('Images in the database: 2 (of which in Recently deleted: 1)')
            ->expectsOutputToContain('Stored files: 7')
            ->expectsQuestion('Type DISCARD to remove all of this for good', 'discard')
            ->expectsOutputToContain('Cancelled')
            ->assertExitCode(1);

        $this->assertSame(2, Image::withTrashed()->count());
        $this->assertTrue(Storage::disk('local')->exists($this->image->getImagePath()));
    }

    public function test_the_typed_word_removes_every_image_row_and_file_including_deleted_ones_and_the_old_temp_folder(): void
    {
        $this->down();

        $this->artisan('images:discard-all')
            ->expectsQuestion('Type DISCARD to remove all of this for good', 'DISCARD')
            ->expectsOutputToContain('Removed 2 images and 7 files.')
            ->assertExitCode(0);

        $this->assertSame(0, Image::withTrashed()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_users_folders_categories_and_tags_stay_and_folders_end_up_empty(): void
    {
        $folder = app(AlbumService::class)->createRoot($this->owner, 'Family');
        app(AlbumService::class)->addImage($this->owner, $this->image, $folder);
        $category = ImageCategory::create(['name' => 'Trips', 'owner_id' => $this->owner->id]);
        $tag = Tags::firstOrCreate(['name' => 'beach']);
        $this->image->tags()->attach($tag, ['added_by' => $this->owner->id]);
        $this->down();

        $this->artisan('images:discard-all', ['--force' => true])->assertExitCode(0);

        $this->assertNotNull(User::find($this->owner->id));
        $this->assertNotNull($folder->fresh());
        $this->assertSame(0, $folder->fresh()->images()->count());
        $this->assertNotNull($category->fresh());
        $this->assertNotNull($tag->fresh());
        $this->assertSame(0, \DB::table('image_tags')->count());
    }

    public function test_a_second_run_finds_nothing_to_discard(): void
    {
        $this->down();
        $this->artisan('images:discard-all', ['--force' => true])->assertExitCode(0);

        $this->artisan('images:discard-all', ['--force' => true])->expectsOutputToContain('Nothing to discard.')->assertExitCode(0);
    }
}
