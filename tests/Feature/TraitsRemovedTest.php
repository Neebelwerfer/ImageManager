<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M6 T6.1 / V35: Traits are gone from the pages, the code and the database, and the migration is guarded. */
class TraitsRemovedTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_22_000003_drop_traits.php';

    public function test_the_traits_page_and_its_menu_entry_are_gone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/manage/traits')->assertNotFound();
        $this->actingAs($user)->get(route('manage.albums'))->assertOk()->assertDontSee('Traits');
    }

    public function test_image_details_and_the_upload_page_say_nothing_about_traits(): void
    {
        $user = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $user->id]);

        \Livewire\Livewire::actingAs($user)->test(\App\Livewire\Modal\Image\Details::class, ['imageUuid' => $image->uuid])
            ->assertDontSee('Trait');
        $this->actingAs($user)->get(route('upload'))->assertOk()->assertDontSee('Trait');
    }

    public function test_no_class_view_or_database_table_of_traits_is_left(): void
    {
        $leftovers = [];
        foreach ([base_path('app'), base_path('resources')] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!in_array($file->getExtension(), ['php', 'js'], true)) continue;
                // The word "trait" is also PHP's own keyword; look for the project's names only.
                if (preg_match('/\b(ImageTraits?|TraitService|TraitTypes|TraitsFactory|SearchTraitDTO|ImageTraitDTO)\b|image_traits|edit-trait-value|create-trait|add-trait/', file_get_contents($file->getPathname()))) {
                    $leftovers[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $leftovers);
        $this->assertFalse(Schema::hasTable('traits'));
        $this->assertFalse(Schema::hasTable('image_traits'));
    }

    public function test_the_migration_runs_twice_and_rolls_back_to_two_empty_tables(): void
    {
        $this->artisan('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('traits'));
        $this->assertTrue(Schema::hasTable('image_traits'));
        $this->assertSame(0, \DB::table('traits')->count() + \DB::table('image_traits')->count());

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->assertFalse(Schema::hasTable('traits'));
        $this->assertFalse(Schema::hasTable('image_traits'));

        // Repeated: the file itself must change nothing when the tables are already gone.
        (require base_path(self::MIGRATION))->up();
        $this->assertFalse(Schema::hasTable('traits'));
    }

    public function test_deleting_an_image_and_restoring_it_works_without_traits(): void
    {
        $user = User::factory()->create();
        $image = Image::factory()->create(['owner_id' => $user->id]);
        $image->delete();

        $result = app(\App\Services\DeletedImageService::class)->restore($user, [$image->uuid]);

        $this->assertSame(1, $result['restored']);
        $this->assertNotNull(Image::find($image->uuid));
    }
}
