<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WritesImageFiles;
use Tests\TestCase;

/** U1 / V1: image files are only served to their owner. */
class ImageFileAccessTest extends TestCase
{
    use RefreshDatabase, WritesImageFiles;

    private Image $image;
    private User $owner;
    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->stranger = User::factory()->create();
        $this->image = Image::factory()->create(['owner_id' => $this->owner->id]);
        $this->writeImageFiles($this->image);
    }

    protected function tearDown(): void
    {
        $this->deleteImageFiles($this->image);
        parent::tearDown();
    }

    public function test_owner_can_fetch_image_and_thumbnail(): void
    {
        $this->actingAs($this->owner)->get('/images/' . $this->image->uuid)->assertOk();
        $this->actingAs($this->owner)->get('/thumbnail/' . $this->image->uuid)->assertOk();
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/images/' . $this->image->uuid)->assertRedirect(route('login'));
    }

    public function test_stranger_cannot_fetch_image(): void
    {

        $this->actingAs($this->stranger)->get('/images/' . $this->image->uuid)->assertNotFound();
    }

    public function test_stranger_cannot_fetch_thumbnail(): void
    {

        $this->actingAs($this->stranger)->get('/thumbnail/' . $this->image->uuid)->assertNotFound();
    }

    public function test_a_missing_file_is_an_empty_404_that_does_not_say_why(): void
    {
        $this->deleteImageFiles($this->image);
        foreach (['/images/', '/thumbnail/'] as $route) {
            $response = $this->actingAs($this->owner)->get($route . $this->image->uuid);
            $response->assertNotFound();
            $this->assertSame('', $response->getContent());
            $this->assertFalse($response->headers->has('m'), 'the old error header leaked the server path');
        }
    }

    public function test_unknown_image_is_404_for_everyone(): void
    {
        $this->actingAs($this->owner)->get('/images/' . (string) \Illuminate\Support\Str::uuid())->assertNotFound();
    }
}
