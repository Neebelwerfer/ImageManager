<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3 duplicate check. Adds the SHA-256 of the original (Exact) and makes the visual hash optional.
 * Old `image_hash` values came from another function on full-size originals and must never be compared with
 * the new ones, so they are cleared. Guarded so a half-run or repeated migration changes nothing twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('images', 'original_sha256')) {
            Schema::table('images', function (Blueprint $table) {
                $table->string('original_sha256', 64)->nullable();
                $table->index(['owner_id', 'original_sha256']);
            });
        }

        // Only the first run sees a NOT NULL column, so only the first run clears; hashes made later survive a re-run.
        if ($this->imageHashIsRequired()) {
            DB::statement('ALTER TABLE images ALTER COLUMN image_hash DROP NOT NULL');
            DB::table('images')->update(['image_hash' => null]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('images', 'original_sha256')) {
            Schema::table('images', function (Blueprint $table) {
                $table->dropIndex(['owner_id', 'original_sha256']);
                $table->dropColumn('original_sha256');
            });
        }

        if (!$this->imageHashIsRequired()) {
            DB::table('images')->whereNull('image_hash')->update(['image_hash' => '']);
            DB::statement('ALTER TABLE images ALTER COLUMN image_hash SET NOT NULL');
        }
    }

    private function imageHashIsRequired(): bool
    {
        $column = DB::selectOne("SELECT is_nullable FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'images' AND column_name = 'image_hash'");
        return $column !== null && $column->is_nullable === 'NO';
    }
};
