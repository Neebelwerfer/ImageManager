<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M3 T3.2: the duplicate-hash migration adds the SHA-256 column, makes the hash optional and clears old hashes once. */
class ImageDuplicateHashesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_hashes_are_cleared_once_and_new_ones_survive_a_rerun(): void
    {
        // By name, not "the last one": later migrations come after this one.
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_12_21_000001_image_duplicate_hashes.php', '--force' => true])->assertExitCode(0);
        $this->assertFalse(Schema::hasColumn('images', 'original_sha256'));
        $owner = User::factory()->create();
        $old = Image::factory()->create(['owner_id' => $owner->id, 'image_hash' => str_repeat('1', 256)]);

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $this->assertTrue(Schema::hasColumn('images', 'original_sha256'));
        $this->assertNull(DB::table('images')->where('uuid', $old->uuid)->value('image_hash'), 'old hash must be cleared');
        $this->assertNull(DB::table('images')->where('uuid', $old->uuid)->value('original_sha256'));

        // A hash made after the migration survives running the migration's up() again.
        DB::table('images')->where('uuid', $old->uuid)->update(['image_hash' => str_repeat('0', 256), 'original_sha256' => str_repeat('a', 64)]);
        (require database_path('migrations/2026_12_21_000001_image_duplicate_hashes.php'))->up();

        $this->assertSame(str_repeat('0', 256), DB::table('images')->where('uuid', $old->uuid)->value('image_hash'));
        $this->assertSame(str_repeat('a', 64), DB::table('images')->where('uuid', $old->uuid)->value('original_sha256'));
    }

    public function test_images_can_be_stored_without_a_hash_after_the_migration(): void
    {
        $image = Image::factory()->create(['owner_id' => User::factory()->create()->id, 'image_hash' => null]);

        $this->assertNull(Image::find($image->uuid)->image_hash);
    }
}
