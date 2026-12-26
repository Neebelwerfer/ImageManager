<?php

namespace Tests\Feature;

use App\Livewire\Modal\Image\AddTag;
use App\Livewire\Modal\Image\Details;
use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Tags are freeform labels: a change is saved and shown on the next render, nothing is broadcast (Reverb was removed in M11). */
class TagChangesTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_and_removing_a_tag(): void
    {
        $owner = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);

        Livewire::actingAs($owner)->test(AddTag::class, ['imageUuid' => $image->uuid])->set('name', 'sunny')->call('save')
            ->assertHasNoErrors()->assertDispatched('imageTagsChanged');
        $tag = Tags::where('name', 'sunny')->firstOrFail();
        $this->assertSame([$tag->id], $image->tags()->pluck('tags.id')->all());

        Livewire::actingAs($owner)->test(Details::class, ['imageUuid' => $image->uuid])->call('removeTag', $tag->id)->assertOk()->assertDontSee(ucfirst($tag->name));
        $this->assertSame(0, $image->tags()->count());
    }
}
