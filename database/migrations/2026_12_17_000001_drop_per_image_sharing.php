<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Removes the per-image sharing model (shared_images, shared_source, shared_image FKs, is_shared flags).
// shared_collections is kept: M2 converts its album rows. Every step is guarded so it tolerates schema drift.
return new class extends Migration
{
    private const SHARED_IMAGE_TABLES = ['image_tags', 'album_images', 'image_traits'];
    private const IS_SHARED_TABLES = ['images', 'albums', 'image_categories'];

    public function up(): void
    {
        foreach (self::SHARED_IMAGE_TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'shared_image')) {
                // Rows added by a sharee on someone else's image (accepted loss, see the plan). Dropping the
                // column removes the cascading FK, so they must be deleted first or they would stay linked.
                DB::table($tableName)->whereNotNull('shared_image')->delete();

                // Dropping the column also drops its FK constraint, whatever that constraint is called.
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('shared_image');
                });
            }
        }

        // CASCADE removes any foreign key still pointing at these tables (drifted schemas).
        DB::statement('DROP TABLE IF EXISTS shared_source CASCADE');
        DB::statement('DROP TABLE IF EXISTS shared_images CASCADE');

        foreach (self::IS_SHARED_TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'is_shared')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('is_shared');
                });
            }
        }
    }

    // Not reversible on purpose: the per-image share data is discarded (accepted loss, see the plan).
    public function down(): void
    {
    }
};
