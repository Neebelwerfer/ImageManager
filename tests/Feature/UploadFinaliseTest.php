<?php

namespace Tests\Feature;

use App\Jobs\Upload\ProcessMultipleImages;
use App\Models\Album;
use App\Models\Image;
use App\Models\ImageUpload;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Tests\TestCase;

/** U2 / V2 (baseline): finalising an upload creates the image with its tags and albums. */
class UploadFinaliseTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Upload $upload;
    /** @var string[] */
    private array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->upload = Upload::create(['ulid' => (string) Str::ulid(), 'user_id' => $this->user->id]);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->delete($this->tempPaths);
        foreach (Image::withTrashed()->get() as $image) {
            $image->forceDelete();
        }
        parent::tearDown();
    }

    private function stageImageUpload(array $data): ImageUpload
    {
        $png = (string) ImageManager::gd()->create(16, 16)->fill('00f')->toPng();
        $imageUpload = new ImageUpload([
            'uuid' => (string) Str::uuid(),
            'upload_ulid' => $this->upload->ulid,
            'user_id' => $this->user->id,
            'extension' => 'png',
            'hash' => str_repeat('0', 256),
        ]);
        $imageUpload->forceFill(['data' => json_encode($data + ['dimensions' => ['width' => 16, 'height' => 16]])]);
        $imageUpload->save();

        Storage::disk('local')->put($imageUpload->path(), Crypt::encryptString($png));
        Storage::disk('local')->put($imageUpload->thumbnailPath(), Crypt::encrypt($png, false));
        $this->tempPaths[] = $imageUpload->path();
        $this->tempPaths[] = $imageUpload->thumbnailPath();

        return $imageUpload;
    }

    public function test_finalise_creates_image_with_files(): void
    {
        $imageUpload = $this->stageImageUpload(['category' => [], 'tags' => [], 'traits' => [], 'albums' => []]);

        (new ProcessMultipleImages($this->user, $this->upload))->handle();

        $image = Image::find($imageUpload->uuid);
        $this->assertNotNull($image);
        $this->assertSame($this->user->id, $image->owner_id);
        $this->assertTrue(Storage::disk('local')->exists($image->getImagePath()));
        $this->assertTrue(Storage::disk('local')->exists($image->getThumbnailPath()));
        $this->assertTrue(Storage::disk('local')->exists($image->getOriginalImagePath()));
        $this->assertNull(ImageUpload::find($imageUpload->uuid));
    }

    public function test_finalise_adds_tags_and_albums(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->user->id]);
        $imageUpload = $this->stageImageUpload([
            'category' => [],
            'tags' => [['name' => 'dog', 'personal' => true]],
            'traits' => [],
            'albums' => [$album->id => ['name' => $album->name, 'id' => $album->id]],
        ]);

        (new ProcessMultipleImages($this->user, $this->upload))->handle();

        $image = Image::find($imageUpload->uuid);
        $this->assertNotNull($image);
        $this->assertCount(1, $image->tags, 'tag attached');
        $this->assertTrue($image->albums()->whereKey($album->id)->exists(), 'album attached');
    }

    // The multi-select review page stores albums as a plain list (keys 0,1,2), not keyed by id.
    public function test_finalise_adds_album_from_list_shaped_data(): void
    {
        $album = Album::factory()->create(['owner_id' => $this->user->id]);
        $imageUpload = $this->stageImageUpload([
            'category' => [],
            'tags' => [],
            'traits' => [],
            'albums' => [['name' => $album->name, 'id' => $album->id]],
        ]);

        (new ProcessMultipleImages($this->user, $this->upload))->handle();

        $image = Image::find($imageUpload->uuid);
        $this->assertNotNull($image);
        $this->assertTrue($image->albums()->whereKey($album->id)->exists(), 'album attached');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tamperedData')]
    public function test_foreign_ids_fail_only_that_image(string $kind): void
    {
        $other = User::factory()->create();
        $foreign = match ($kind) {
            'category' => ['category' => ['id' => \App\Models\ImageCategory::factory()->create(['owner_id' => $other->id])->id, 'name' => 'x'], 'albums' => [], 'traits' => []],
            'album' => ['category' => [], 'albums' => [['name' => 'x', 'id' => Album::factory()->create(['owner_id' => $other->id])->id]], 'traits' => []],
            'trait' => ['category' => [], 'albums' => [], 'traits' => [\App\Models\Traits::factory()->create(['owner_id' => $other->id])->id => '1']],
        };
        $bad = $this->stageImageUpload($foreign + ['tags' => []]);
        $good = $this->stageImageUpload(['category' => [], 'tags' => [], 'traits' => [], 'albums' => []]);

        (new ProcessMultipleImages($this->user, $this->upload))->handle();

        $this->assertNull(Image::find($bad->uuid), "image with another user's $kind must not be created");
        $this->assertNotNull(Image::find($good->uuid), 'the other image still finishes');
    }

    public static function tamperedData(): array
    {
        return ['category' => ['category'], 'album' => ['album'], 'trait' => ['trait']];
    }
}
