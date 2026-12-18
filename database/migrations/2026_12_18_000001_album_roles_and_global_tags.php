<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// M2: album sharing with roles, and global lowercase tags. Guarded so it tolerates a drifted schema.
//  - shared_collections (type, resource_id, level) -> album_shares (album_id, role). Category rows are dropped.
//    Old level view -> viewer, edit -> contributor.
//  - tags that differ only by case are merged, names are lowercased; image_tags.personal is dropped.
return new class extends Migration
{
    public function up(): void
    {
        $this->convertShares();
        $this->mergeTagsByCase();

        if (Schema::hasColumn('image_tags', 'personal')) {
            Schema::table('image_tags', fn (Blueprint $table) => $table->dropColumn('personal'));
        }
    }

    private function convertShares(): void
    {
        if (Schema::hasTable('shared_collections') && ! Schema::hasTable('album_shares')) {
            // Category shares and shares of albums that no longer exist are dropped (accepted, see the plan).
            if (Schema::hasColumn('shared_collections', 'type')) {
                DB::table('shared_collections')->where('type', '!=', 'album')->delete();
            }
            DB::table('shared_collections')->whereNotIn('resource_id', DB::table('albums')->select('id'))->delete();
            // A share to the album owner, or a repeat share, is meaningless: keep the oldest row per pair.
            DB::statement('DELETE FROM shared_collections s USING albums a WHERE a.id = s.resource_id AND a.owner_id = s.shared_with_user_id');
            DB::statement('DELETE FROM shared_collections s USING shared_collections o WHERE o.resource_id = s.resource_id AND o.shared_with_user_id = s.shared_with_user_id AND o.id < s.id');

            Schema::rename('shared_collections', 'album_shares');
        }

        if (Schema::hasTable('album_shares') && ! Schema::hasColumn('album_shares', 'role')) {
            Schema::table('album_shares', function (Blueprint $table) {
                $table->unsignedBigInteger('album_id')->nullable();
                $table->string('role')->nullable();
            });
            DB::statement('UPDATE album_shares SET album_id = resource_id');
            DB::statement("UPDATE album_shares SET role = CASE level WHEN 'edit' THEN 'contributor' ELSE 'viewer' END");

            Schema::table('album_shares', function (Blueprint $table) {
                $table->dropColumn(['type', 'resource_id', 'shared_by_user_id', 'level']);
            });
            DB::statement('ALTER TABLE album_shares ALTER COLUMN album_id SET NOT NULL');
            DB::statement('ALTER TABLE album_shares ALTER COLUMN role SET NOT NULL');
            DB::statement("ALTER TABLE album_shares ADD CONSTRAINT album_shares_role_check CHECK (role IN ('viewer', 'contributor', 'manager'))");
            Schema::table('album_shares', function (Blueprint $table) {
                $table->foreign('album_id')->references('id')->on('albums')->cascadeOnDelete();
                $table->unique(['album_id', 'shared_with_user_id']);
            });
        }
    }

    private function mergeTagsByCase(): void
    {
        if (! Schema::hasTable('tags')) {
            return;
        }

        // keeper = lowest id per lower(name); repoint links, ignoring images that already have the keeper.
        DB::statement('CREATE TEMPORARY TABLE tag_keepers ON COMMIT DROP AS
            SELECT t.id AS old_id, k.keeper_id FROM tags t
            JOIN (SELECT lower(name) AS lname, min(id) AS keeper_id FROM tags GROUP BY lower(name)) k ON lower(t.name) = k.lname
            WHERE t.id <> k.keeper_id');
        DB::statement('INSERT INTO image_tags (image_uuid, tags_id, added_by' . (Schema::hasColumn('image_tags', 'personal') ? ', personal' : '') . ')
            SELECT it.image_uuid, tk.keeper_id, it.added_by' . (Schema::hasColumn('image_tags', 'personal') ? ', it.personal' : '') . '
            FROM image_tags it JOIN tag_keepers tk ON tk.old_id = it.tags_id
            ON CONFLICT DO NOTHING');
        DB::statement('DELETE FROM tags WHERE id IN (SELECT old_id FROM tag_keepers)'); // cascades the old links
        DB::statement('UPDATE tags SET name = lower(name) WHERE name <> lower(name)');
    }

    // Restores the old table and column shapes only. Merged tags and dropped rows are not brought back.
    public function down(): void
    {
        if (! Schema::hasColumn('image_tags', 'personal')) {
            Schema::table('image_tags', fn (Blueprint $table) => $table->boolean('personal')->default(false));
        }

        if (Schema::hasTable('album_shares')) {
            Schema::table('album_shares', function (Blueprint $table) {
                $table->dropForeign(['album_id']);
                $table->dropUnique(['album_id', 'shared_with_user_id']);
                $table->string('type')->default('album');
                $table->integer('resource_id')->nullable();
                $table->unsignedBigInteger('shared_by_user_id')->nullable();
                $table->string('level')->default('view');
            });
            DB::statement('ALTER TABLE album_shares DROP CONSTRAINT IF EXISTS album_shares_role_check');
            DB::statement("UPDATE album_shares SET resource_id = album_id, level = CASE role WHEN 'viewer' THEN 'view' ELSE 'edit' END");
            DB::statement('UPDATE album_shares s SET shared_by_user_id = a.owner_id FROM albums a WHERE a.id = s.album_id');
            Schema::table('album_shares', fn (Blueprint $table) => $table->dropColumn(['album_id', 'role']));
            Schema::rename('album_shares', 'shared_collections');
        }
    }
};
