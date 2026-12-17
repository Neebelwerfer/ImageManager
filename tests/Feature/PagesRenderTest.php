<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Smoke test: every page without route parameters renders for a logged-in user who has some data. */
class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'home' => ['/'],
            'images' => ['/collection/images'],
            'images unsorted' => ['/collection/images?unsorted=1'],
            'albums' => ['/collection/albums'],
            'categories' => ['/collection/categories'],
            'manage' => ['/manage'],
            'manage albums' => ['/manage/albums'],
            'manage categories' => ['/manage/categories'],
            'manage traits' => ['/manage/traits'],
            'upload' => ['/upload'],
            'profile' => ['/profile'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_page_renders(string $url): void
    {
        $user = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $user->id]);
        $album = Album::factory()->create(['owner_id' => $user->id]);
        $album->images()->attach($image, ['added_by' => $user->id]);
        ImageCategory::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)->get($url)->assertOk();
    }

    public function test_album_and_category_pages_render(): void
    {
        $user = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $user->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)->get('/collection/albums/' . $album->id)->assertOk();
        $this->actingAs($user)->get('/collection/categories/' . $category->id)->assertOk();
    }

    public function test_stranger_gets_404_for_others_album_and_category_pages(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $owner->id]);
        $category = ImageCategory::factory()->create(['owner_id' => $owner->id]);

        $this->actingAs($stranger)->get('/collection/albums/' . $album->id)->assertNotFound();
        $this->actingAs($stranger)->get('/collection/categories/' . $category->id)->assertNotFound();
    }
}
