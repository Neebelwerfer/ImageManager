<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M14: the date a picture was taken. `taken_at` is the camera's own clock time (no zone), or when there is none the time
 * the image was added in the Pi's local zone; `taken_at_source` says which ('exif', 'added', later maybe 'manual').
 * A row that exists already gets its creation time as local time and the source 'added' (created_at is stored in UTC).
 * Guarded so a repeated run changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('images', 'taken_at')) {
            return;
        }

        Schema::table('images', function (Blueprint $table) {
            $table->timestamp('taken_at')->nullable();
            $table->string('taken_at_source', 16)->nullable();
        });

        DB::update(
            "update images set taken_at = (coalesce(created_at, now() at time zone 'UTC') at time zone 'UTC') at time zone ?, taken_at_source = 'added'",
            [config('app.local_timezone')]
        );

        Schema::table('images', function (Blueprint $table) {
            $table->timestamp('taken_at')->nullable(false)->change();
            $table->string('taken_at_source', 16)->nullable(false)->change();
            $table->index(['owner_id', 'taken_at', 'uuid'], 'images_owner_taken_at_uuid_index');
        });

        // The code before M14 does not know these columns. With defaults an upload by that code (during the update, or after a
        // roll back to the previous image) still works; its date is then the database's clock time, which is close enough.
        DB::statement("alter table images alter column taken_at set default now()");
        DB::statement("alter table images alter column taken_at_source set default 'added'");
    }

    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->dropIndex('images_owner_taken_at_uuid_index');
            $table->dropColumn(['taken_at', 'taken_at_source']);
        });
    }
};
