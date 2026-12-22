<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M5 folders. An album stays an album row; a subfolder is an album row with a parent.
 *  - parent_id: null for a root folder (today's album). Deleting a folder deletes its subfolders.
 *  - root_id:   the root of the tree the row belongs to (a root points at itself). Sharing and every access check
 *               read this one column. Roots never move in M5, so it never changes after creation.
 * Existing albums become roots without changing anything else. The sibling-name index is only created when the
 * existing names allow it (no two folders of one owner and parent that differ only by case); the service checks
 * the rule either way. Guarded so a half-run or repeated migration changes nothing twice.
 */
return new class extends Migration
{
    private const SIBLING_NAME_INDEX = 'albums_sibling_name_unique';

    public function up(): void
    {
        if (!Schema::hasColumn('albums', 'parent_id')) {
            Schema::table('albums', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->foreign('parent_id')->references('id')->on('albums')->cascadeOnDelete();
                $table->index('parent_id');
            });
        }

        if (!Schema::hasColumn('albums', 'root_id')) {
            Schema::table('albums', function (Blueprint $table) {
                $table->unsignedBigInteger('root_id')->nullable();
                $table->foreign('root_id')->references('id')->on('albums')->cascadeOnDelete();
                $table->index('root_id');
            });
        }

        // Every existing album is a root. Only rows still without a root are touched, so a re-run changes nothing.
        DB::statement('UPDATE albums SET root_id = id WHERE parent_id IS NULL AND root_id IS NULL');

        if (!$this->siblingNameIndexExists() && !$this->siblingNamesClash()) {
            DB::statement('CREATE UNIQUE INDEX ' . self::SIBLING_NAME_INDEX . ' ON albums (owner_id, COALESCE(parent_id, 0), lower(name))');
        }
    }

    /** Rolling back keeps every folder as a root of its own (the tree structure is lost, no row is deleted). */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ' . self::SIBLING_NAME_INDEX);

        if (Schema::hasColumn('albums', 'root_id')) {
            Schema::table('albums', function (Blueprint $table) {
                $table->dropForeign(['root_id']);
                $table->dropIndex(['root_id']);
                $table->dropColumn('root_id');
            });
        }

        if (Schema::hasColumn('albums', 'parent_id')) {
            Schema::table('albums', function (Blueprint $table) {
                $table->dropForeign(['parent_id']);
                $table->dropIndex(['parent_id']);
                $table->dropColumn('parent_id');
            });
        }
    }

    private function siblingNameIndexExists(): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM pg_indexes WHERE indexname = ?', [self::SIBLING_NAME_INDEX]) !== null;
    }

    private function siblingNamesClash(): bool
    {
        return DB::selectOne('SELECT 1 AS found FROM albums GROUP BY owner_id, COALESCE(parent_id, 0), lower(name) HAVING COUNT(*) > 1 LIMIT 1') !== null;
    }
};
