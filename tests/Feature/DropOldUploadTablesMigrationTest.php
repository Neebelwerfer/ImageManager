<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M3 T3.7: the old staging tables are dropped, also when they hold rows, and running the migration again is harmless. */
class DropOldUploadTablesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_TABLES = ['upload_errors', 'image_uploads', 'uploads'];

    private function migration(): object
    {
        return require database_path('migrations/2026_12_22_000001_drop_old_upload_staging_tables.php');
    }

    public function test_tables_are_gone_after_migrating(): void
    {
        foreach (self::OLD_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "$table still exists");
        }
    }

    public function test_old_tables_with_rows_are_dropped_children_first_and_a_second_run_does_nothing(): void
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->ulid()->primary();
            $table->timestamps();
        });
        Schema::create('image_uploads', function (Blueprint $table) {
            $table->uuid()->primary();
            $table->foreignUlid('upload_ulid')->constrained('uploads', 'ulid');
        });
        Schema::create('upload_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('image_upload_uuid')->constrained('image_uploads', 'uuid');
        });
        $ulid = (string) \Illuminate\Support\Str::ulid();
        $uuid = (string) \Illuminate\Support\Str::uuid();
        DB::table('uploads')->insert(['ulid' => $ulid]);
        DB::table('image_uploads')->insert(['uuid' => $uuid, 'upload_ulid' => $ulid]);
        DB::table('upload_errors')->insert(['image_upload_uuid' => $uuid]);

        $this->migration()->up();
        $this->migration()->up();

        foreach (self::OLD_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "$table still exists");
        }
    }
}
