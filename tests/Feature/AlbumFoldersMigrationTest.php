<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M5 T5.1 / V25: existing albums become root folders untouched; the migration is guarded and reversible by path. */
class AlbumFoldersMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_22_000002_album_folders.php';

    private function rollBack(): void
    {
        $this->artisan('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true])->assertExitCode(0);
    }

    public function test_existing_albums_become_roots_with_their_images_and_shares_unchanged(): void
    {
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $this->rollBack();
        $this->assertFalse(Schema::hasColumn('albums', 'parent_id'));
        $this->assertFalse(Schema::hasColumn('albums', 'root_id'));

        // Rows made before the migration (the model hooks need the new columns, so write them directly).
        $albumId = DB::table('albums')->insertGetId(['name' => 'Holiday', 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        DB::table('album_images')->insert(['album_id' => $albumId, 'image_uuid' => $image->uuid, 'added_by' => $owner->id]);
        DB::table('album_shares')->insert(['album_id' => $albumId, 'shared_with_user_id' => $friend->id, 'role' => 'contributor']);

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $album = Album::find($albumId);
        $this->assertNull($album->parent_id);
        $this->assertSame($albumId, $album->root_id, 'a root points at itself');
        $this->assertTrue($album->isRoot());
        $this->assertSame('Holiday', $album->name);
        $this->assertSame([$image->uuid], $album->images()->pluck('images.uuid')->all());
        $this->assertSame(AlbumRole::Contributor, AlbumShare::where('album_id', $albumId)->first()->role);
    }

    public function test_running_up_twice_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $root = Album::factory()->create(['owner_id' => $owner->id]);
        $sub = Album::factory()->childOf($root)->create(['name' => 'Sub']);

        (require database_path('migrations/2026_12_22_000002_album_folders.php'))->up();

        $this->assertSame($root->id, $root->fresh()->root_id);
        $this->assertSame($root->id, $sub->fresh()->root_id);
        $this->assertSame($root->id, $sub->fresh()->parent_id);
    }

    public function test_rollback_keeps_every_folder_as_a_row_and_migrating_again_makes_them_roots(): void
    {
        $owner = User::factory()->create();
        $root = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Family']);
        $sub = Album::factory()->childOf($root)->create(['name' => 'Holiday']);

        $this->rollBack();
        $this->assertSame(2, DB::table('albums')->count(), 'no row is lost when rolling back');

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->assertSame(2, Album::whereNull('parent_id')->count(), 'without the parent column both are roots again');
        $this->assertNull(Album::find($sub->id)->parent_id);
        $this->assertSame($sub->id, Album::find($sub->id)->root_id);
    }

    public function test_up_finishes_a_half_run_that_stopped_after_parent_id(): void
    {
        $owner = User::factory()->create();
        $this->rollBack();
        foreach (['Holiday', 'Work'] as $name) {
            DB::table('albums')->insert(['name' => $name, 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $rowsBefore = DB::table('albums')->orderBy('id')->get(['id', 'name', 'owner_id', 'created_at', 'updated_at'])->toArray();

        // The first run stopped after adding parent_id: no root_id, no sibling-name index yet.
        $migration = require database_path('migrations/2026_12_22_000002_album_folders.php');
        Schema::table('albums', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id')->references('id')->on('albums')->cascadeOnDelete();
            $table->index('parent_id');
        });

        $migration->up();

        $this->assertTrue(Schema::hasColumn('albums', 'root_id'));
        $foreignKeys = collect(Schema::getForeignKeys('albums'))->map(fn ($fk) => implode(',', $fk['columns']))->all();
        $this->assertContains('root_id', $foreignKeys);
        $this->assertContains('parent_id', $foreignKeys);
        $indexNames = collect(Schema::getIndexes('albums'))->pluck('name')->all();
        $this->assertContains('albums_sibling_name_unique', $indexNames);
        $this->assertContains('albums_root_id_index', $indexNames);
        $this->assertContains('albums_parent_id_index', $indexNames);
        $this->assertSame(1, collect(Schema::getColumns('albums'))->where('name', 'parent_id')->count(), 'parent_id was not added twice');

        $this->assertEquals($rowsBefore, DB::table('albums')->orderBy('id')->get(['id', 'name', 'owner_id', 'created_at', 'updated_at'])->toArray(), 'rows unchanged');
        foreach (Album::all() as $album) {
            $this->assertNull($album->parent_id);
            $this->assertSame($album->id, $album->root_id, $album->name . ' became a root of its own');
        }
    }

    public function test_the_sibling_name_index_is_skipped_when_existing_names_clash_ignoring_case(): void
    {
        $owner = User::factory()->create();
        $this->rollBack();
        foreach (['Holiday', 'holiday'] as $name) {
            DB::table('albums')->insert(['name' => $name, 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $this->assertNull(DB::selectOne("SELECT 1 AS found FROM pg_indexes WHERE indexname = 'albums_sibling_name_unique'"), 'clashing data: no index, the service rule applies');
        $this->assertSame(2, Album::count(), 'and nothing was removed');
    }

    public function test_the_sibling_name_index_refuses_clashes_among_siblings_only(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $root = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Family']);
        Album::factory()->childOf($root)->create(['name' => 'Holiday']);

        $this->assertNotNull(DB::selectOne("SELECT 1 AS found FROM pg_indexes WHERE indexname = 'albums_sibling_name_unique'"));
        $this->assertNotNull(Album::factory()->create(['owner_id' => $other->id, 'name' => 'family']), 'another owner may use the same root name');
        $this->assertNotNull(Album::factory()->childOf(Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Work']))->create(['name' => 'Holiday']), 'same name under another parent is fine');

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Album::factory()->childOf($root)->create(['name' => 'HOLIDAY']);
    }

    public function test_root_and_subfolder_get_their_root_id_and_depth_levels(): void
    {
        $owner = User::factory()->create();
        $root = Album::factory()->create(['owner_id' => $owner->id]);
        $a = Album::factory()->childOf($root)->create();
        $b = Album::factory()->childOf($a)->create();

        $this->assertSame($root->id, $root->root_id);
        $this->assertSame($root->id, $a->root_id);
        $this->assertSame($root->id, $b->root_id);
        $this->assertSame([1, 2, 3], [$root->depthLevel(), $a->depthLevel(), $b->depthLevel()]);
        $this->assertSame($owner->id, $b->owner_id, 'a subfolder belongs to the tree owner');
        $this->assertSame([$a->id], $root->children()->pluck('id')->all());
        $this->assertSame($root->id, $b->root->id);
        $this->assertSame([$root->id], Album::roots()->where('owner_id', $owner->id)->pluck('id')->all());
    }

    public function test_deleting_a_folder_deletes_its_subfolders_and_their_image_links_but_not_the_images(): void
    {
        $owner = User::factory()->create();
        $root = Album::factory()->create(['owner_id' => $owner->id]);
        $sub = Album::factory()->childOf($root)->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        app(AlbumService::class)->addImage($owner, $image, $sub);

        $root->delete();

        $this->assertSame(0, Album::count());
        $this->assertSame(0, DB::table('album_images')->count());
        $this->assertNotNull(Image::find($image->uuid), 'images are never deleted with a folder');
    }
}
