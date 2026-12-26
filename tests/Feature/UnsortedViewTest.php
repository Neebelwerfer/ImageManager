<?php

namespace Tests\Feature;

use App\Livewire\Collection\Images;
use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** U10 / V10: the Unsorted filter lists only my images that are in no album. */
class UnsortedViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsorted_lists_only_my_images_without_album(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $loose = Image::factory()->create(['owner_id' => $me->id]);
        $inAlbum = Image::factory()->create(['owner_id' => $me->id]);
        $album = Album::factory()->create(['owner_id' => $me->id]);
        $album->images()->attach($inAlbum, ['added_by' => $me->id]);
        $othersLoose = Image::factory()->create(['owner_id' => $other->id]);

        $component = Livewire::actingAs($me)->test(Images::class)->set('unsorted', true)->call('filter');
        $uuids = $this->actingAs($me)->getJson(route('grid.list', $component->viewData('gridConfig')['params']))->json('ids');

        $this->assertSame([$loose->uuid], $uuids);
        $this->assertNotContains($othersLoose->uuid, $uuids);

        $all = $this->actingAs($me)->getJson(route('grid.list', Livewire::actingAs($me)->test(Images::class)->viewData('gridConfig')['params']))->json('ids');
        $this->assertEqualsCanonicalizing([$loose->uuid, $inAlbum->uuid], $all);
    }
}
