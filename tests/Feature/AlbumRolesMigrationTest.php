<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** V9: the M2 migration converts old-shape data (view/edit shares, category shares, case-duplicated tags). */
class AlbumRolesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_of_old_shape_data(): void
    {
        // By name, not "the last one": later migrations (M3) come after this one.
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_12_18_000001_album_roles_and_global_tags.php', '--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('shared_collections'));
        $this->assertTrue(Schema::hasColumn('image_tags', 'personal'));

        $owner = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $album = Album::factory()->create(['owner_id' => $owner->id]);
        $image1 = Image::factory()->create(['owner_id' => $owner->id]);
        $image2 = Image::factory()->create(['owner_id' => $owner->id]);

        $now = now();
        $row = fn (array $x) => $x + ['shared_by_user_id' => $owner->id, 'created_at' => $now, 'updated_at' => $now];
        DB::table('shared_collections')->insert([
            $row(['type' => 'album', 'resource_id' => $album->id, 'shared_with_user_id' => $a->id, 'level' => 'view']),
            $row(['type' => 'album', 'resource_id' => $album->id, 'shared_with_user_id' => $b->id, 'level' => 'edit']),
            $row(['type' => 'album', 'resource_id' => $album->id, 'shared_with_user_id' => $b->id, 'level' => 'view']),   // repeat share
            $row(['type' => 'album', 'resource_id' => $album->id, 'shared_with_user_id' => $owner->id, 'level' => 'edit']), // to the owner
            $row(['type' => 'category', 'resource_id' => 1, 'shared_with_user_id' => $a->id, 'level' => 'view']),        // category share
            $row(['type' => 'album', 'resource_id' => 999999, 'shared_with_user_id' => $a->id, 'level' => 'view']),       // album is gone
        ]);

        $dog = DB::table('tags')->insertGetId(['name' => 'Dog']);
        $dogLower = DB::table('tags')->insertGetId(['name' => 'dog']);
        $cat = DB::table('tags')->insertGetId(['name' => 'Cat']);
        $link = fn ($image, $tag, $personal) => ['image_uuid' => $image->uuid, 'tags_id' => $tag, 'added_by' => $owner->id, 'personal' => $personal];
        DB::table('image_tags')->insert([$link($image1, $dog, false), $link($image1, $dogLower, true), $link($image2, $dogLower, false), $link($image2, $cat, true)]);

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $this->assertFalse(Schema::hasTable('shared_collections'));
        $shares = DB::table('album_shares')->orderBy('shared_with_user_id')->get();
        $this->assertCount(2, $shares, 'category, orphan, owner and repeat shares are dropped');
        $this->assertSame('viewer', $shares->firstWhere('shared_with_user_id', $a->id)->role);
        $this->assertSame('contributor', $shares->firstWhere('shared_with_user_id', $b->id)->role, 'the oldest row of a repeated pair stays');
        $this->assertSame($album->id, $shares->first()->album_id);

        $this->assertSame(['cat', 'dog'], DB::table('tags')->orderBy('name')->pluck('name')->all(), 'case-duplicates merged, names lowercase');
        $this->assertSame(2, DB::table('image_tags')->where('tags_id', $dog)->count(), 'both images keep dog, once each');
        $this->assertSame(1, DB::table('image_tags')->where('image_uuid', $image1->uuid)->count());
        $this->assertFalse(Schema::hasColumn('image_tags', 'personal'));
    }

    public function test_database_rejects_unknown_role(): void
    {
        $album = Album::factory()->create();
        $user = User::factory()->create();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('album_shares')->insert(['album_id' => $album->id, 'shared_with_user_id' => $user->id, 'role' => 'admin']);
    }

    public function test_database_rejects_a_second_share_of_the_same_pair(): void
    {
        $album = Album::factory()->create();
        $user = User::factory()->create();
        $row = ['album_id' => $album->id, 'shared_with_user_id' => $user->id, 'role' => 'viewer'];
        DB::table('album_shares')->insert($row);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('album_shares')->insert($row);
    }
}
