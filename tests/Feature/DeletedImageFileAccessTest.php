<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** M4 U20 / V22: a deleted image stays invisible everywhere except the owner's own Recently deleted thumbnail. */
class DeletedImageFileAccessTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    private User $owner;
    private User $sharee;
    private Image $image;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->sharee = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $this->owner->id]);
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->writeImageFiles($this->image);
        app(AlbumService::class)->share($this->owner, $album, $this->sharee, AlbumRole::Viewer);
        app(AlbumService::class)->addImage($this->owner, $this->image, $album);
    }

    public function test_while_live_the_normal_routes_work_and_the_deleted_route_does_not(): void
    {
        $this->actingAs($this->owner)->get('/thumbnail/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->sharee)->get('/thumbnail/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->owner)->get('/deleted-thumbnail/' . $this->image->uuid)->assertNotFound();
    }

    public function test_after_deleting_every_normal_route_is_404_for_everyone_including_the_owner(): void
    {
        $this->image->delete();

        foreach ([$this->owner, $this->sharee] as $user) {
            $this->actingAs($user)->get('/thumbnail/' . $this->image->uuid)->assertNotFound();
            $this->actingAs($user)->get('/images/' . $this->image->uuid)->assertNotFound();
            $this->actingAs($user)->get('/collection/images/' . $this->image->uuid)->assertNotFound();
        }
        $this->assertNotContains($this->image->uuid, Image::visibleTo($this->sharee->id)->pluck('uuid')->all());
        $this->assertNotContains($this->image->uuid, Image::visibleTo($this->owner->id)->pluck('uuid')->all());
    }

    public function test_only_the_owner_gets_the_deleted_thumbnail(): void
    {
        $this->image->delete();

        $this->actingAs($this->owner)->get('/deleted-thumbnail/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->sharee)->get('/deleted-thumbnail/' . $this->image->uuid)->assertNotFound();
        auth()->logout();
        $this->get('/deleted-thumbnail/' . $this->image->uuid)->assertRedirect(route('login'));
    }

    public function test_past_the_grace_period_unknown_and_malformed_ids_are_404(): void
    {
        $this->image->delete();
        Image::withTrashed()->whereKey($this->image->uuid)->update(['deleted_at' => now()->subDays(Image::SOFT_DELETE_GRACE_DAYS)->subMinute()]);

        $this->actingAs($this->owner)->get('/deleted-thumbnail/' . $this->image->uuid)->assertNotFound();
        $this->actingAs($this->owner)->get('/deleted-thumbnail/' . \Illuminate\Support\Str::uuid())->assertNotFound();
        $this->actingAs($this->owner)->get('/deleted-thumbnail/not-a-uuid')->assertNotFound();
    }

    public function test_restored_image_works_on_the_normal_routes_again(): void
    {
        $this->image->delete();
        app(\App\Services\DeletedImageService::class)->restore($this->owner, [$this->image->uuid]);

        $this->actingAs($this->owner)->get('/thumbnail/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->sharee)->get('/thumbnail/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->owner)->get('/deleted-thumbnail/' . $this->image->uuid)->assertNotFound();
    }
}
