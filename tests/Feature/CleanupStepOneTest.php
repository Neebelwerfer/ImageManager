<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Collection\Albums;
use App\Livewire\Collection\Categories;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M11 step 1: real bugs found by the cleanup review. */
class CleanupStepOneTest extends TestCase
{
    use RefreshDatabase;
    use WritesImageFiles;

    public function test_the_paging_bar_of_the_folders_page_works_past_20_folders(): void
    {
        $me = User::factory()->create();
        Album::factory()->count(21)->create(['owner_id' => $me->id]);

        Livewire::actingAs($me)->test(Albums::class)
            ->assertSee('Page 1 of 2')
            ->call('nextPage')
            ->assertSee('Page 2 of 2');
    }

    public function test_the_paging_bar_of_the_categories_page_works_past_20_categories(): void
    {
        $me = User::factory()->create();
        ImageCategory::factory()->count(21)->create(['owner_id' => $me->id]);

        Livewire::actingAs($me)->test(Categories::class)
            ->assertSee('Page 1 of 2')
            ->call('nextPage')
            ->assertSee('Page 2 of 2');
    }

    public function test_the_dashboard_cannot_be_asked_for_the_size_of_any_directory_from_the_browser(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->expectException(\Livewire\Exceptions\MethodNotFoundException::class);
        Livewire::actingAs($admin)->test(Dashboard::class)->call('GetDirectorySize', base_path());
    }

    public function test_the_admin_check_is_repeated_on_every_livewire_update(): void
    {
        $this->assertContains(EnsureUserIsAdmin::class, Livewire::getPersistentMiddleware());
    }

    public function test_files_written_for_a_test_are_removed_when_it_ends(): void
    {
        // The trait remembers the image; its tear-down removes the three files (checked by the next test).
        $image = Image::factory()->create(['owner_id' => User::factory()->create()->id]);
        $this->writeImageFiles($image);
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $this->assertTrue($disk->exists($image->getImagePath()));
        $this->tearDownWritesImageFiles();
        $this->assertFalse($disk->exists($image->getImagePath()));
        $this->assertFalse($disk->exists($image->getThumbnailPath()));
        $this->assertFalse($disk->exists($image->getOriginalImagePath()));
    }
}