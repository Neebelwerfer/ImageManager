<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Migration 2026_12_17_000001: rebuilds the old per-image sharing shape, runs the migration, checks the result. */
class DropPerImageSharingMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sharee_rows_are_deleted_and_old_tables_and_columns_are_gone(): void
    {
        $owner = User::factory()->create();
        $sharee = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        $ownTag = Tags::factory()->create();
        $shareeTag = Tags::factory()->create();
        $image->tags()->attach($ownTag, ['added_by' => $owner->id, 'personal' => false]);
        $image->tags()->attach($shareeTag, ['added_by' => $sharee->id, 'personal' => true]);

        // Old shape: the schema after the 2025_01_19 migration, with is_shared flags and a shared_images table.
        Schema::create('shared_images', function ($table) {
            $table->id();
            $table->foreignUuid('image_uuid');
            $table->foreignId('shared_with_user_id');
        });
        Schema::create('shared_source', function ($table) {
            $table->id();
            $table->foreignId('shared_image')->constrained('shared_images')->cascadeOnDelete();
        });
        $sharedId = DB::table('shared_images')->insertGetId(['image_uuid' => $image->uuid, 'shared_with_user_id' => $sharee->id]);
        Schema::table('image_tags', fn ($table) => $table->foreignId('shared_image')->nullable()->constrained('shared_images')->cascadeOnDelete());
        Schema::table('images', fn ($table) => $table->boolean('is_shared')->default(false));
        DB::table('image_tags')->where('tags_id', $shareeTag->id)->update(['shared_image' => $sharedId]);

        (require database_path('migrations/2026_12_17_000001_drop_per_image_sharing.php'))->up();

        $this->assertFalse(Schema::hasTable('shared_images'));
        $this->assertFalse(Schema::hasTable('shared_source'));
        $this->assertFalse(Schema::hasColumn('image_tags', 'shared_image'));
        $this->assertFalse(Schema::hasColumn('images', 'is_shared'));
        $this->assertSame([$ownTag->id], $image->tags()->pluck('tags.id')->all(), "sharee's tag link is removed, owner's stays");
    }

    public function test_running_it_twice_is_harmless(): void
    {
        $migration = require database_path('migrations/2026_12_17_000001_drop_per_image_sharing.php');
        $migration->up();
        $migration->up();
        $this->assertFalse(Schema::hasTable('shared_images'));
    }
}
