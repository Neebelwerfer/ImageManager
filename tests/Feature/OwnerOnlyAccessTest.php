<?php

namespace Tests\Feature;

use App\Livewire\ImageShow;
use App\Livewire\Manage\Albums as ManageAlbums;
use App\Livewire\Manage\Categories as ManageCategories;
use App\Livewire\Modal\Image\Details;
use App\Livewire\Modal\Manage\EditCollection;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Upload;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** U4 / V4: another user cannot reach or change my data through any entry point. */
class OwnerOnlyAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $stranger;
    private Image $image;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->stranger = User::factory()->create();
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
    }

    public function test_stranger_gets_404_on_image_page(): void
    {
        Livewire::actingAs($this->stranger)->test(ImageShow::class, ['imageUuid' => $this->image->uuid])->assertStatus(404);
    }

    public function test_owner_sees_image_page(): void
    {
        Livewire::actingAs($this->owner)->test(ImageShow::class, ['imageUuid' => $this->image->uuid])->assertStatus(200);
    }

    public function test_stranger_gets_404_on_details_modal(): void
    {
        Livewire::actingAs($this->stranger)
            ->test(Details::class, ['imageUuid' => $this->image->uuid])
            ->assertStatus(404);
    }

    public function test_stranger_cannot_open_edit_modal_for_others_album_or_category(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $this->owner->id]);

        Livewire::actingAs($this->stranger)->test(EditCollection::class, ['collectionId' => $album->id, 'collectionType' => 'album'])
            ->assertDispatched('closeModal');
        Livewire::actingAs($this->stranger)->test(EditCollection::class, ['collectionId' => $category->id, 'collectionType' => 'category'])
            ->assertDispatched('closeModal');
    }

    public function test_stranger_cannot_delete_others_album_or_category_from_manage_pages(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $this->owner->id]);

        Livewire::actingAs($this->stranger)->test(ManageAlbums::class)->call('delete', $album->id);
        Livewire::actingAs($this->stranger)->test(ManageCategories::class)->call('delete', $category->id);

        $this->assertNotNull(Album::find($album->id));
        $this->assertNotNull(ImageCategory::find($category->id));
    }

    public function test_services_refuse_strangers(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->stranger->id]);

        $this->expectException(\Exception::class);
        app(AlbumService::class)->addImage($this->stranger, $this->image, $album);
    }

    public function test_cannot_tag_or_remove_tag_on_someone_elses_image(): void
    {
        $tag = \App\Models\Tags::factory()->create();

        try {
            app(ImageService::class)->addTag($this->stranger, $this->image, $tag, true);
            $this->fail('addTag by a stranger must be refused');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame(0, $this->image->tags()->count());
        }
    }

    public function test_stranger_cannot_complete_or_cancel_anothers_upload(): void
    {
        $upload = Upload::create(['ulid' => (string) Str::ulid(), 'user_id' => $this->owner->id]);

        $this->actingAs($this->stranger)->post('/media/upload/complete', [], ['ulid' => $upload->ulid])->assertNotFound();
        $this->actingAs($this->stranger)->post('/media/upload/cancel', [], ['ulid' => $upload->ulid]);
        $this->assertNotNull(Upload::find($upload->ulid), 'stranger cancel must not remove the upload');
    }

    public function test_private_channel_rules(): void
    {
        $broadcaster = app(\Illuminate\Contracts\Broadcasting\Factory::class)->connection();
        $callbacks = (function () { return $this->channels; })->call($broadcaster);

        $this->assertTrue($callbacks['upload.{userId}']($this->owner, (string) $this->owner->id));
        $this->assertFalse($callbacks['upload.{userId}']($this->stranger, (string) $this->owner->id));
        $this->assertTrue($callbacks['Image.{uuid}']($this->owner, $this->image->uuid));
        $this->assertFalse($callbacks['Image.{uuid}']($this->stranger, $this->image->uuid));
    }

    public function test_cannot_remove_tag_on_someone_elses_image(): void
    {
        $tag = \App\Models\Tags::factory()->create();
        $this->image->tags()->attach($tag, ['added_by' => $this->owner->id, 'personal' => true]);

        try {
            app(ImageService::class)->removeTag($this->stranger, $this->image, $tag->id);
            $this->fail('removeTag by a stranger must be refused');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame(1, $this->image->tags()->count());
        }
    }

    public function test_category_service_and_album_remove_refuse_strangers(): void
    {
        $category = ImageCategory::factory()->create(['owner_id' => $this->stranger->id]);
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $album->images()->attach($this->image, ['added_by' => $this->owner->id]);

        try {
            app(\App\Services\CategoryService::class)->addImage($this->stranger, $this->image, $category);
            $this->fail('category addImage by a stranger must be refused');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertNull($this->image->fresh()->category_id);
        }

        try {
            app(AlbumService::class)->removeImage($this->stranger, $this->image, $album);
            $this->fail('album removeImage by a stranger must be refused');
        } catch (\Exception) {
            $this->assertSame(1, $album->images()->count());
        }
    }

    public function test_stranger_cannot_read_others_album_or_category_thumbnail(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $this->owner->id]);

        Livewire::actingAs($this->stranger)->test(\App\Livewire\Collection\Albums::class)
            ->call('getImageFromAlbum', $album->id)->assertStatus(404);
        Livewire::actingAs($this->stranger)->test(\App\Livewire\Collection\Categories::class)
            ->call('getImageFromCategory', $category->id)->assertStatus(404);
    }
}
