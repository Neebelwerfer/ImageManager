<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M14 T14.2: images that exist when the columns arrive get their creation time as local time, source 'added'. */
class TakenAtMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_27_000001_add_taken_at_to_images.php');
    }

    public function test_existing_rows_get_their_creation_time_in_local_time_and_the_source_added(): void
    {
        config(['app.local_timezone' => 'Europe/Copenhagen']);
        $owner = User::factory()->create();
        $winter = Image::factory()->create(['owner_id' => $owner->id]);
        $summer = Image::factory()->create(['owner_id' => $owner->id]);
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('images', 'taken_at'));
        // created_at is stored in UTC: 10:00 UTC is 11:00 in Copenhagen in winter and 12:00 in summer.
        DB::table('images')->where('uuid', $winter->uuid)->update(['created_at' => '2024-12-10 10:00:00']);
        DB::table('images')->where('uuid', $summer->uuid)->update(['created_at' => '2024-07-10 10:00:00']);

        $this->migration()->up();

        $this->assertSame('2024-12-10 11:00:00', Image::find($winter->uuid)->taken_at->format('Y-m-d H:i:s'));
        $this->assertSame('2024-07-10 12:00:00', Image::find($summer->uuid)->taken_at->format('Y-m-d H:i:s'));
        $this->assertSame(['added', 'added'], Image::pluck('taken_at_source')->all());
    }

    public function test_an_insert_by_the_code_from_before_M14_still_works_so_a_rollback_can_upload(): void
    {
        $owner = User::factory()->create();

        DB::table('images')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'owner_id' => $owner->id, 'width' => 5, 'height' => 5, 'format' => 'png',
            'image_hash' => str_repeat('0', 256), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('added', DB::table('images')->value('taken_at_source'));
        $this->assertNotNull(DB::table('images')->value('taken_at'));
    }

    public function test_the_columns_cannot_be_empty_and_a_second_run_changes_nothing(): void
    {
        $image = Image::factory()->create();
        $takenAt = $image->fresh()->taken_at;

        $this->migration()->up();

        $this->assertEquals($takenAt, $image->fresh()->taken_at);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('images')->where('uuid', $image->uuid)->update(['taken_at' => null]);
    }
}
