<?php

namespace Tests\Feature;

use App\Livewire\Modal\Image\Details;
use App\Livewire\Modal\Upload\EditRelations;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The image details and selection modals render with data, and the details actions work. */
class ModalsRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_details_modal_shows_tags_and_albums_and_can_remove_an_album(): void
    {
        $user = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $user->id]);
        $tag = Tags::factory()->create(['name' => 'zainab']);
        $image->tags()->attach($tag, ['added_by' => $user->id, 'personal' => false]);
        $album = Album::factory()->create(['owner_id' => $user->id, 'name' => 'Prag']);
        $album->images()->attach($image, ['added_by' => $user->id]);

        $modal = Livewire::actingAs($user)->test(Details::class, ['imageUuid' => $image->uuid])
            ->assertSee('zainab')
            ->assertSee('Prag');

        $modal->call('removeAlbum', $album->id);
        $this->assertSame(0, $album->images()->count());
    }

    public function test_remove_album_ignores_someone_elses_album(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $user->id]);
        $foreign = Album::factory()->create(['owner_id' => $other->id]);
        $foreign->images()->attach($image, ['added_by' => $other->id]);

        Livewire::actingAs($user)->test(Details::class, ['imageUuid' => $image->uuid])->call('removeAlbum', $foreign->id);
        $this->assertSame(1, $foreign->images()->count());
    }

    public function test_selection_modal_renders_for_both_types(): void
    {
        $user = User::factory()->create();
        Album::factory()->create(['owner_id' => $user->id, 'name' => 'Prag']);
        ImageCategory::factory()->create(['owner_id' => $user->id, 'name' => 'Trips']);

        Livewire::actingAs($user)->test(EditRelations::class, ['type' => 'album'])->assertSee('Prag');
        Livewire::actingAs($user)->test(EditRelations::class, ['type' => 'category', 'noneOption' => true])->assertSee('Trips')->assertSee('None');
    }
}
