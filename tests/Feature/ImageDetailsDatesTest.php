<?php

namespace Tests\Feature;

use App\Livewire\Modal\Image\Details;
use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M14 U59: Details shows both dates: when it was taken (or that the file does not say) and when it was added. */
class ImageDetailsDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.local_timezone' => 'Europe/Copenhagen']);
        $this->owner = User::factory()->create();
    }

    private function details(array $attributes)
    {
        $image = Image::factory()->create(['owner_id' => $this->owner->id] + $attributes);

        return Livewire::actingAs($this->owner)->test(Details::class, ['imageUuid' => $image->uuid]);
    }

    public function test_a_photo_with_an_exif_date_shows_the_taken_date_and_the_added_date(): void
    {
        $page = $this->details(['taken_at' => '2024-06-14 15:32:05', 'taken_at_source' => 'exif', 'created_at' => '2026-12-27 08:10:00']);

        $page->assertSeeHtmlInOrder(['data-testid="taken-at">Taken: 14 Jun 2024, 15:32', 'data-testid="added-at">Added: 27 Dec 2026, 09:10']);
    }

    public function test_a_file_without_a_date_says_so_instead_of_showing_the_upload_time_as_taken(): void
    {
        $page = $this->details(['taken_at_source' => 'added', 'created_at' => '2026-12-27 08:10:00', 'taken_at' => '2026-12-27 09:10:00']);

        $page->assertSeeHtml('data-testid="taken-at">Taken: Not recorded in the file')
            ->assertSeeHtml('data-testid="added-at">Added: 27 Dec 2026, 09:10');
    }
}
