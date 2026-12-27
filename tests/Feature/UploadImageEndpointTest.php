<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\DuplicateFinder;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MakesPhotos;
use Tests\TestCase;

/** M3 T3.2: V13 (refusals create nothing), V14 (create, retry, failure), V17 (duplicates and hashes). */
class UploadImageEndpointTest extends TestCase
{
    use RefreshDatabase;
    use MakesPhotos;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        // Force deleting removes the three files too (Image::deleting).
        foreach (Image::withTrashed()->get() as $image) {
            $image->forceDelete();
        }
        parent::tearDown();
    }

    /** A valid request body for the photo with this seed; $overrides replace single fields. */
    private function payload(int $seed = 1, array $overrides = [], int $widthPx = 640): array
    {
        $photo = $this->photo($seed, $widthPx, intdiv($widthPx * 3, 4));
        return array_merge([
            'id' => (string) Str::uuid(),
            'original' => UploadedFile::fake()->createWithContent('photo.jpg', $this->jpegBytes($photo)),
            'scaled' => UploadedFile::fake()->createWithContent('photo.webp', $this->webpBytes($photo)),
            'thumbnail' => UploadedFile::fake()->createWithContent('thumb.webp', $this->thumbnailBytes($photo)),
            'dup_mode' => 'off',
            'dup_percent' => 95,
        ], $overrides);
    }

    private function send(array $payload, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('upload.image.store'), $payload);
    }

    private function probe(string $id): Image
    {
        $probe = new Image();
        $probe->uuid = $id;
        return $probe;
    }

    private function assertNothingCreated(string $id): void
    {
        $probe = $this->probe($id);
        $this->assertNull(Image::withTrashed()->find($id), 'an image row was created');
        foreach ([$probe->getImagePath(), $probe->getThumbnailPath(), $probe->getOriginalImagePath()] as $path) {
            $this->assertFalse(Storage::disk('local')->exists($path), "file left behind: $path");
        }
    }

    private function stored(string $path): string
    {
        return Storage::disk('local')->get($path);
    }

    // ---------- V13: refusals create nothing ----------

    public function test_not_logged_in_is_refused(): void
    {
        $this->withHeaders(['Accept' => 'application/json'])->post(route('upload.image.store'), $this->payload())->assertStatus(401);
    }

    #[DataProvider('badFiles')]
    public function test_a_bad_file_is_refused_and_nothing_is_created(string $field, string $bytes, string $name): void
    {
        $payload = $this->payload(1, [$field => UploadedFile::fake()->createWithContent($name, $bytes)]);

        $this->send($payload)->assertStatus(422)->assertJsonValidationErrors([$field]);

        $this->assertNothingCreated($payload['id']);
    }

    public static function badFiles(): array
    {
        return [
            'text file named .jpg as the original' => ['original', 'this is not an image', 'photo.jpg'],
            'scaled copy that is a png' => ['scaled', (new self('x'))->pngBytes((new self('x'))->photo(1)), 'scaled.webp'],
            'thumbnail that is a small jpeg' => ['thumbnail', (new self('x'))->jpegBytes((new self('x'))->photo(1, 200, 150)), 'thumb.webp'],
            'scaled copy that is text named .webp' => ['scaled', 'RIFF no', 'scaled.webp'],
            'original that is an svg' => ['original', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>', 'photo.jpg'],
        ];
    }

    public function test_oversize_files_are_refused_and_nothing_is_created(): void
    {
        $photo = $this->photo(1);
        $cases = [
            'original' => [$this->paddedTo($this->jpegBytes($photo), 60 * 1024 * 1024 + 1024), 'photo.jpg'],
            'scaled' => [$this->paddedTo($this->webpBytes($photo), 8 * 1024 * 1024 + 1024), 'scaled.webp'],
            'thumbnail' => [$this->paddedTo($this->thumbnailBytes($photo), 512 * 1024 + 1024), 'thumb.webp'],
        ];
        foreach ($cases as $field => [$bytes, $name]) {
            $payload = $this->payload(1, [$field => UploadedFile::fake()->createWithContent($name, $bytes)]);

            $this->send($payload)->assertStatus(422)->assertJsonValidationErrors([$field]);

            $this->assertNothingCreated($payload['id']);
        }
    }

    public function test_scaled_copy_and_thumbnail_must_fit_their_boxes(): void
    {
        $tooBigScaled = $this->payload(1, ['scaled' => UploadedFile::fake()->createWithContent('s.webp', $this->webpBytes($this->photo(1, 2000, 1200)))]);
        $tooBigThumb = $this->payload(1, ['thumbnail' => UploadedFile::fake()->createWithContent('t.webp', $this->webpBytes($this->photo(1, 300, 200)))]);

        // The messages are built from the limits and read exactly as before.
        $this->send($tooBigScaled)->assertStatus(422)->assertJsonValidationErrors(['scaled' => 'The scaled copy must fit in 1920x1080 (or 1080x1920).']);
        $this->send($tooBigThumb)->assertStatus(422)->assertJsonValidationErrors(['thumbnail' => 'The thumbnail must be at most 256 pixels on its longest side.']);

        $this->assertNothingCreated($tooBigScaled['id']);
        $this->assertNothingCreated($tooBigThumb['id']);
    }

    public function test_scaled_copy_exactly_in_the_box_is_accepted_in_both_orientations(): void
    {
        foreach ([[1920, 1080], [1080, 1920]] as [$widthPx, $heightPx]) {
            $payload = $this->payload(1, ['scaled' => UploadedFile::fake()->createWithContent('s.webp', $this->webpBytes($this->photo(1, $widthPx, $heightPx)))]);

            $this->send($payload)->assertStatus(201);
        }
    }

    public function test_category_of_another_user_is_refused(): void
    {
        $foreign = ImageCategory::factory()->create(['owner_id' => User::factory()->create()->id]);
        $payload = $this->payload(1, ['category' => $foreign->id]);

        $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['category']);

        $this->assertNothingCreated($payload['id']);
    }

    public function test_albums_the_user_may_not_add_to_are_refused(): void
    {
        $owner = User::factory()->create();
        $strangersAlbum = Album::factory()->create(['owner_id' => $owner->id]);
        $viewerAlbum = Album::factory()->create(['owner_id' => $owner->id]);
        app(AlbumService::class)->share($owner, $viewerAlbum, $this->user, AlbumRole::Viewer);

        foreach ([$strangersAlbum->id, $viewerAlbum->id, 999999] as $albumId) {
            $payload = $this->payload(1, ['albums' => [$albumId]]);

            $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['albums' => 'You can not add images to that folder.']);

            $this->assertNothingCreated($payload['id']);
        }
    }

    public function test_a_subfolder_is_accepted_through_the_role_on_its_root_and_refused_without_one(): void
    {
        $owner = User::factory()->create();
        $albums = app(AlbumService::class);
        $root = $albums->createRoot($owner, 'Family');
        $sub = $albums->createSubfolder($owner, $root, '2025');
        $albums->share($owner, $root, $this->user, AlbumRole::Contributor);

        $payload = $this->payload(1, ['albums' => [$sub->id]]);
        $this->send($payload)->assertSuccessful();
        $this->assertSame([$sub->id], DB::table('album_images')->where('image_uuid', $payload['id'])->pluck('album_id')->all());

        $albums->changeRole($owner, $root, $this->user, AlbumRole::Viewer);
        $refused = $this->payload(2, ['albums' => [$sub->id]]);
        $this->send($refused)->assertStatus(422)->assertJsonValidationErrors(['albums']);
        $this->assertNothingCreated($refused['id']);

        $stranger = $albums->createSubfolder($owner, $albums->createRoot($owner, 'Private'), 'Inner');
        $other = $this->payload(3, ['albums' => [$stranger->id]]);
        $this->send($other)->assertStatus(422)->assertJsonValidationErrors(['albums']);
        $this->assertNothingCreated($other['id']);
    }

    public function test_tags_that_break_the_rules_are_refused(): void
    {
        foreach ([['ab'], ['two words'], ['-minus'], [str_repeat('x', 51)]] as $tags) {
            $payload = $this->payload(1, ['tags' => $tags]);

            $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['tags']);

            $this->assertNothingCreated($payload['id']);
        }
    }

    public function test_bad_duplicate_settings_are_refused(): void
    {
        foreach ([['dup_mode' => 'wild'], ['dup_mode' => 'confidence', 'dup_percent' => 49], ['dup_mode' => 'confidence', 'dup_percent' => 101], ['dup_mode' => 'off', 'force' => 'maybe']] as $bad) {
            $payload = $this->payload(1, $bad);

            $this->send($payload)->assertStatus(422);

            $this->assertNothingCreated($payload['id']);
        }
    }

    public function test_id_must_be_a_uuid_v4(): void
    {
        foreach (['abc', '123e4567-e89b-12d3-a456-426614174000', ''] as $id) {
            $this->send($this->payload(1, ['id' => $id]))->assertStatus(422)->assertJsonValidationErrors(['id']);
        }
        $this->assertSame(0, Image::withTrashed()->count());
    }

    public function test_id_of_another_users_image_is_refused_like_a_bad_id_and_leaves_it_alone(): void
    {
        $other = User::factory()->create();
        $theirs = Image::factory()->create(['owner_id' => $other->id, 'width' => 5, 'height' => 5]);

        $response = $this->send($this->payload(1, ['id' => $theirs->uuid]));

        $response->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->assertSame(5, (int) Image::find($theirs->uuid)->width);
        $this->assertSame($other->id, Image::find($theirs->uuid)->owner_id);
    }

    // ---------- V14: create, retry, failure ----------

    public function test_valid_upload_creates_the_image_with_everything(): void
    {
        $category = ImageCategory::factory()->create(['owner_id' => $this->user->id]);
        $album = Album::factory()->create(['owner_id' => $this->user->id]);
        $payload = $this->payload(3, ['category' => $category->id, 'albums' => [$album->id], 'tags' => ['Dogs', 'sunny']]);
        $originalBytes = $payload['original']->get();
        $scaledBytes = $payload['scaled']->get();
        $thumbnailBytes = $payload['thumbnail']->get();

        $this->send($payload)->assertStatus(201)->assertJson(['status' => 'created', 'uuid' => $payload['id']]);

        $image = Image::findOrFail($payload['id']);
        $this->assertSame($this->user->id, $image->owner_id);
        $this->assertSame([640, 480], [$image->width, $image->height]);
        $this->assertSame('jpeg', $image->format);
        $this->assertSame($category->id, $image->category_id);
        $this->assertEqualsCanonicalizing(['dogs', 'sunny'], $image->tags()->pluck('name')->all());
        $this->assertSame([$album->id], $image->albums()->pluck('albums.id')->all());
        $this->assertSame(hash('sha256', $originalBytes), $image->original_sha256);
        $this->assertMatchesRegularExpression('/^[01]{256}$/', $image->image_hash);
        $this->assertSame($originalBytes, $this->stored($image->getOriginalImagePath()));
        $this->assertSame($scaledBytes, $this->stored($image->getImagePath()));
        $this->assertSame($thumbnailBytes, $this->stored($image->getThumbnailPath()));
    }

    public function test_an_upload_with_tags_stores_them(): void
    {
        $payload = $this->payload(3, ['tags' => ['sunny']]);

        $this->send($payload)->assertStatus(201);

        $this->assertSame(['sunny'], Image::findOrFail($payload['id'])->tags()->pluck('name')->all());
    }

    public function test_dimensions_are_the_upright_size_of_the_original(): void
    {
        $photo = $this->photo(3, 640, 480);
        $payload = $this->payload(3, ['original' => UploadedFile::fake()->createWithContent('photo.jpg', $this->withExifOrientation($this->jpegBytes($photo), 6))]);

        $this->send($payload)->assertStatus(201);

        $image = Image::findOrFail($payload['id']);
        $this->assertSame([480, 640], [$image->width, $image->height]);
    }

    public function test_the_same_id_again_is_already_done_and_creates_nothing_more(): void
    {
        $payload = $this->payload(3);
        $this->send($payload)->assertStatus(201);

        $again = $this->payload(4, ['id' => $payload['id']]);
        $this->send($again)->assertStatus(200)->assertJson(['status' => 'already_done', 'uuid' => $payload['id']]);

        $this->assertSame(1, Image::withTrashed()->count());
        $this->assertSame($this->jpegBytes($this->photo(3)), $this->stored(Image::find($payload['id'])->getOriginalImagePath()));
    }

    public function test_the_same_id_of_a_soft_deleted_image_is_still_already_done(): void
    {
        $payload = $this->payload(3);
        $this->send($payload)->assertStatus(201);
        Image::find($payload['id'])->delete();

        $this->send($this->payload(3, ['id' => $payload['id']]))->assertStatus(200)->assertJson(['status' => 'already_done']);

        $this->assertSame(1, Image::withTrashed()->count());
    }

    public function test_a_failure_while_storing_leaves_no_row_and_no_files(): void
    {
        $payload = $this->payload(3, ['tags' => ['sunny']]);
        // A directory where the original must go makes the third file write fail, after the row and two files exist.
        $blocked = $this->probe($payload['id'])->getOriginalImagePath();
        Storage::disk('local')->makeDirectory($blocked);

        try {
            $this->send($payload)->assertStatus(500);
        } finally {
            Storage::disk('local')->deleteDirectory($blocked);
        }

        $this->assertNothingCreated($payload['id']);
    }

    // ---------- V17: duplicates and hashes ----------

    public function test_exact_flags_the_same_file_and_stores_nothing_for_it(): void
    {
        $first = $this->payload(5);
        $this->send($first)->assertStatus(201);
        $second = $this->payload(5, ['dup_mode' => 'exact']);

        $this->send($second)->assertStatus(409)->assertJson([
            'status' => 'duplicate', 'mode' => 'exact', 'score' => 100, 'existing' => ['uuid' => $first['id']],
        ]);

        $this->assertNothingCreated($second['id']);
        $this->assertSame(1, Image::count());
    }

    public function test_exact_does_not_flag_a_resized_copy_but_confidence_does(): void
    {
        $first = $this->payload(5, [], 800);
        $this->send($first)->assertStatus(201);

        $this->send($this->payload(5, ['dup_mode' => 'exact'], 400))->assertStatus(201);
        $copy = $this->payload(5, ['dup_mode' => 'confidence', 'dup_percent' => 95], 300);
        $response = $this->send($copy)->assertStatus(409)->assertJson(['status' => 'duplicate', 'mode' => 'confidence']);

        $this->assertGreaterThanOrEqual(95, $response->json('score'));
        $this->assertSame(2, Image::count());
        $this->assertContains($response->json('existing.uuid'), Image::pluck('uuid')->all());
        $this->assertNothingCreated($copy['id']);
    }

    public function test_confidence_does_not_flag_a_different_photo(): void
    {
        $this->send($this->payload(5))->assertStatus(201);

        $this->send($this->payload(6, ['dup_mode' => 'confidence']))->assertStatus(201);
    }

    public function test_force_stores_a_flagged_image_and_mode_off_never_flags(): void
    {
        $this->send($this->payload(5))->assertStatus(201);

        $this->send($this->payload(5, ['dup_mode' => 'exact', 'force' => 1]))->assertStatus(201);
        $this->send($this->payload(5, ['dup_mode' => 'off']))->assertStatus(201);

        $this->assertSame(3, Image::count());
    }

    public function test_hashes_sent_by_the_client_are_ignored(): void
    {
        $payload = $this->payload(5, ['image_hash' => str_repeat('1', 256), 'original_sha256' => str_repeat('a', 64)]);
        $originalBytes = $payload['original']->get();

        $this->send($payload)->assertStatus(201);

        $image = Image::findOrFail($payload['id']);
        $this->assertSame(hash('sha256', $originalBytes), $image->original_sha256);
        $this->assertNotSame(str_repeat('1', 256), $image->image_hash);
    }

    public function test_images_without_a_hash_are_never_matched(): void
    {
        // An image from before M3: same bytes as the upload below, but no stored hashes.
        $old = $this->payload(5);
        $this->send($old)->assertStatus(201);
        Image::whereKey($old['id'])->update(['image_hash' => null, 'original_sha256' => null]);

        $this->send($this->payload(5, ['dup_mode' => 'confidence']))->assertStatus(201);
    }

    // ---------- review round 1 ----------

    public function test_an_original_wider_than_the_database_can_hold_is_refused_on_the_original_field(): void
    {
        // 40000 px does not fit a Postgres smallint (max 32767); a 40000x16 PNG is still only a few KB.
        $payload = $this->payload(1, ['original' => UploadedFile::fake()->createWithContent('wide.png', $this->pngBytes(imagecreatetruecolor(40000, 16)))]);

        $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['original']);

        $this->assertNothingCreated($payload['id']);
    }

    public function test_an_original_exactly_at_the_side_limit_is_accepted(): void
    {
        $payload = $this->payload(1, ['original' => UploadedFile::fake()->createWithContent('wide.png', $this->pngBytes(imagecreatetruecolor(32767, 4)))]);

        $this->send($payload)->assertStatus(201);

        $this->assertSame(32767, Image::findOrFail($payload['id'])->width);
    }

    public function test_a_thumbnail_with_a_webp_header_but_a_broken_body_is_refused_not_a_server_error(): void
    {
        $whole = $this->thumbnailBytes($this->photo(1));
        $truncated = substr($whole, 0, intdiv(strlen($whole), 2));
        $payload = $this->payload(1, ['thumbnail' => UploadedFile::fake()->createWithContent('thumb.webp', $truncated), 'dup_mode' => 'confidence']);

        $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['thumbnail']);

        $this->assertNothingCreated($payload['id']);
    }

    public function test_another_user_winning_the_race_for_the_same_id_gives_the_id_refusal_not_a_server_error(): void
    {
        $other = User::factory()->create();
        $payload = $this->payload(3);
        // Simulate the other user's insert landing between our existence check and our insert (their lock is not ours).
        Image::creating(function (Image $image) use ($other, $payload) {
            if ($image->uuid === $payload['id'] && $image->owner_id !== $other->id) {
                DB::table('images')->insert([
                    'uuid' => $image->uuid, 'owner_id' => $other->id, 'width' => 5, 'height' => 5,
                    'format' => 'png', 'image_hash' => str_repeat('0', 256), 'created_at' => now(), 'updated_at' => now(),
                    'taken_at' => now(), 'taken_at_source' => 'added',
                ]);
            }
        });

        $this->send($payload)->assertStatus(422)->assertJsonValidationErrors(['id']);

        // The stand-in row was written inside our transaction, so the rollback took it too; no files were written.
        $this->assertNothingCreated($payload['id']);
    }

    public function test_another_users_images_and_deleted_images_are_never_matched(): void
    {
        $other = User::factory()->create();
        $this->send($this->payload(5), $other)->assertStatus(201);
        $this->send($this->payload(5, ['dup_mode' => 'exact']))->assertStatus(201);
        $this->send($this->payload(5, ['dup_mode' => 'confidence']))->assertStatus(409);

        Image::where('owner_id', $this->user->id)->get()->each->delete();

        $this->send($this->payload(5, ['dup_mode' => 'exact']))->assertStatus(201);
        $this->send($this->payload(7, ['dup_mode' => 'confidence']))->assertStatus(201);
    }

    public function test_the_percentage_decides_the_match_at_the_boundary(): void
    {
        $stored = Image::factory()->create(['owner_id' => $this->user->id, 'image_hash' => str_repeat('0', 256)]);
        $finder = app(DuplicateFinder::class);
        $twelveBitsOff = str_repeat('1', 12) . str_repeat('0', 244);   // 244 of 256 equal = 95.3
        $thirteenBitsOff = str_repeat('1', 13) . str_repeat('0', 243); // 243 of 256 equal = 94.9

        $this->assertSame([$stored->uuid], array_column($finder->find($this->user, 'confidence', 95, 'sha', $twelveBitsOff), 'uuid'));
        $this->assertSame([], $finder->find($this->user, 'confidence', 95, 'sha', $thirteenBitsOff));
        $this->assertSame([$stored->uuid], array_column($finder->find($this->user, 'confidence', 94, 'sha', $thirteenBitsOff), 'uuid'));
        $this->assertSame([], $finder->find($this->user, 'off', 50, 'sha', str_repeat('0', 256)));
    }

    public function test_every_match_is_returned_best_first_and_below_the_threshold_is_left_out(): void
    {
        $far = Image::factory()->create(['owner_id' => $this->user->id, 'image_hash' => str_repeat('1', 5) . str_repeat('0', 251)]);
        $best = Image::factory()->create(['owner_id' => $this->user->id, 'image_hash' => str_repeat('0', 256)]);
        $near = Image::factory()->create(['owner_id' => $this->user->id, 'image_hash' => str_repeat('1', 2) . str_repeat('0', 254)]);
        $tooFar = Image::factory()->create(['owner_id' => $this->user->id, 'image_hash' => str_repeat('1', 40) . str_repeat('0', 216)]);

        $matches = app(DuplicateFinder::class)->find($this->user, 'confidence', 90, 'sha', str_repeat('0', 256));

        $this->assertSame([$best->uuid, $near->uuid, $far->uuid], array_column($matches, 'uuid'));
        $this->assertSame([100.0, true], [$matches[0]['score'], $matches[0]['score'] > $matches[1]['score'] && $matches[1]['score'] > $matches[2]['score']]);
    }

    public function test_the_409_answer_lists_all_matches_best_first_with_the_best_as_existing(): void
    {
        $exact = $this->payload(5, ['dup_mode' => 'off']);
        $this->send($exact)->assertStatus(201);
        $copy = $this->payload(5, ['dup_mode' => 'off'], 300);
        $this->send($copy)->assertStatus(201);
        $extra = $this->payload(5, ['dup_mode' => 'off'], 500);
        $this->send($extra)->assertStatus(201);

        $response = $this->send($this->payload(5, ['dup_mode' => 'confidence', 'dup_percent' => 95]))->assertStatus(409);

        $matches = $response->json('matches');
        $this->assertCount(3, $matches);
        $this->assertSame($matches[0]['uuid'], $response->json('existing.uuid'));
        $this->assertSame($matches[0]['score'], $response->json('score'));
        $scores = array_column($matches, 'score');
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
    }

    public function test_exact_lists_every_image_with_the_same_bytes(): void
    {
        foreach ([1, 2] as $_) {
            $this->send($this->payload(5))->assertStatus(201);
        }

        $response = $this->send($this->payload(5, ['dup_mode' => 'exact']))->assertStatus(409);

        $this->assertCount(2, $response->json('matches'));
        $this->assertSame([100, 100], array_column($response->json('matches'), 'score'));
    }
    // ---------- M14: date taken ----------

    public function test_the_exif_date_is_stored_as_the_cameras_clock_time_with_source_exif(): void
    {
        $original = $this->withExifDateText($this->jpegBytes($this->photo(5)), '2024:06:14 15:32:05');
        $payload = $this->payload(5, ['original' => UploadedFile::fake()->createWithContent('photo.jpg', $original)]);

        $this->send($payload)->assertStatus(201);

        $image = Image::findOrFail($payload['id']);
        $this->assertSame('2024-06-14 15:32:05', $image->taken_at->format('Y-m-d H:i:s'));
        $this->assertSame('exif', $image->taken_at_source);
    }

    public function test_the_date_is_read_from_a_webp_and_from_a_png_too(): void
    {
        $photo = $this->photo(5);
        $webp = $this->payload(5, ['original' => UploadedFile::fake()->createWithContent('photo.webp', $this->webpWithExifDateText($this->webpBytes($photo), '2022:03:04 05:06:07'))]);
        $png = $this->payload(6, ['original' => UploadedFile::fake()->createWithContent('photo.png', $this->pngWithExifDateText($this->pngBytes($this->photo(6)), '2018:11:12 13:14:15'))]);

        $this->send($webp)->assertStatus(201);
        $this->send($png)->assertStatus(201);

        $this->assertSame(['2022-03-04 05:06:07', 'exif'], [Image::findOrFail($webp['id'])->taken_at->format('Y-m-d H:i:s'), Image::findOrFail($webp['id'])->taken_at_source]);
        $this->assertSame(['2018-11-12 13:14:15', 'exif'], [Image::findOrFail($png['id'])->taken_at->format('Y-m-d H:i:s'), Image::findOrFail($png['id'])->taken_at_source]);
    }

    public function test_a_webp_or_png_with_a_chunk_that_claims_to_be_huge_or_broken_is_just_added_not_a_crash(): void
    {
        $brokenWebp = substr($this->webpBytes($this->photo(5)), 0, -0) . 'EXIF' . pack('V', 0x7FFFFFFF) . 'xx';
        $brokenWebp = substr($brokenWebp, 0, 4) . pack('V', strlen($brokenWebp) - 8) . substr($brokenWebp, 8);
        $payload = $this->payload(5, ['original' => UploadedFile::fake()->createWithContent('photo.webp', $brokenWebp)]);

        $response = $this->send($payload);

        // The file may be refused for other reasons, but never with a server error; if stored, the date is 'added'.
        $this->assertContains($response->status(), [201, 422]);
        if ($response->status() === 201) {
            $this->assertSame('added', Image::findOrFail($payload['id'])->taken_at_source);
        }
    }

    public function test_the_digitized_date_is_used_when_there_is_no_original_date(): void
    {
        $original = $this->withExifDateText($this->jpegBytes($this->photo(5)), '2021:02:03 04:05:06', 'DateTimeDigitized');
        $payload = $this->payload(5, ['original' => UploadedFile::fake()->createWithContent('photo.jpg', $original)]);

        $this->send($payload)->assertStatus(201);

        $this->assertSame('2021-02-03 04:05:06', Image::findOrFail($payload['id'])->taken_at->format('Y-m-d H:i:s'));
    }

    #[DataProvider('unusableExifDates')]
    public function test_an_unusable_exif_date_falls_back_to_the_local_upload_time_with_source_added(string $dateText): void
    {
        config(['app.local_timezone' => 'Europe/Copenhagen']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        $original = $this->withExifDateText($this->jpegBytes($this->photo(5)), $dateText);
        $payload = $this->payload(5, ['original' => UploadedFile::fake()->createWithContent('photo.jpg', $original)]);

        $this->send($payload)->assertStatus(201);

        $image = Image::findOrFail($payload['id']);
        $this->assertSame('2026-12-27 11:00:00', $image->taken_at->format('Y-m-d H:i:s'), '10:00 UTC is 11:00 in Copenhagen in winter');
        $this->assertSame('added', $image->taken_at_source);
    }

    public static function unusableExifDates(): array
    {
        return [
            'zero date' => ['0000:00:00 00:00:00'],
            'blank' => ['    :  :     :  :  '],
            'garbage' => ['not a date at all'],
        ];
    }

    public function test_a_file_without_exif_and_a_png_are_added_not_taken(): void
    {
        config(['app.local_timezone' => 'UTC']);
        $plainJpeg = $this->payload(6);
        $png = $this->payload(7, ['original' => UploadedFile::fake()->createWithContent('photo.png', $this->pngBytes($this->photo(7)))]);

        $this->send($plainJpeg)->assertStatus(201);
        $this->send($png)->assertStatus(201);

        foreach ([$plainJpeg, $png] as $payload) {
            $this->assertSame('added', Image::findOrFail($payload['id'])->taken_at_source);
        }
    }

    public function test_storing_a_big_original_does_not_load_it_into_memory(): void
    {
        $fileBytes = 30 * 1024 * 1024;
        $original = $this->paddedTo($this->withExifDateText($this->jpegBytes($this->photo(8)), '2020:01:01 00:00:00'), $fileBytes);
        $payload = $this->payload(8, ['original' => UploadedFile::fake()->createWithContent('photo.jpg', $original)]);
        unset($original);
        gc_collect_cycles();

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->send($payload)->assertStatus(201);
        $peakGrowth = memory_get_peak_usage() - $before;

        // Measured 2026-12-27: streaming grows about 5 MB, reading the whole 30 MB file about 36 MB (the old encrypted write about 4.4 times).
        $this->assertLessThan($fileBytes * 0.5, $peakGrowth, 'the original seems to be read into memory');
        $this->assertSame($fileBytes, strlen($this->stored(Image::findOrFail($payload['id'])->getOriginalImagePath())));
    }
}