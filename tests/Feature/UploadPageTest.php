<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M3 T3.5: the new upload page renders and is given the endpoint and the concurrency from config. */
class UploadPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('upload'))->assertRedirect(route('login'));
    }

    public function test_page_renders_with_endpoint_and_concurrency(): void
    {
        config(['upload.concurrency' => 5]);

        $this->actingAs(User::factory()->create())->get(route('upload'))
            ->assertOk()
            ->assertSee('uploadPage(', false)
            ->assertSee(str_replace('/', '\\/', route('upload.image.store')), false)
            ->assertSee('concurrency: 5', false);
    }

    public function test_page_is_given_every_server_limit_for_the_browser_prechecks(): void
    {
        $limits = \App\Livewire\UploadImages::pageLimits();
        // Each value is the server's own (the JS keeps no copy).
        $this->assertSame([
            'originalMaxBytes' => \App\Support\UploadLimits::ORIGINAL_MAX_BYTES,
            'originalMimeTypes' => \App\Support\UploadLimits::ORIGINAL_MIME_TYPES,
            'scaledLongSidePx' => \App\Support\UploadLimits::SCALED_LONG_SIDE_PX,
            'scaledShortSidePx' => \App\Support\UploadLimits::SCALED_SHORT_SIDE_PX,
            'thumbnailMaxSidePx' => \App\Support\UploadLimits::THUMBNAIL_MAX_SIDE_PX,
            'tagMinChars' => \App\Services\TagService::MIN_NAME_LENGTH_CHARS,
            'tagMaxChars' => \App\Services\TagService::MAX_NAME_LENGTH_CHARS,
            'dupPercentMin' => \App\Support\UploadLimits::DUP_PERCENT_MIN,
            'dupPercentMax' => \App\Support\UploadLimits::DUP_PERCENT_MAX,
            'dupPercentDefault' => \App\Support\UploadLimits::DUP_PERCENT_DEFAULT,
        ], $limits);

        $this->actingAs(User::factory()->create())->get(route('upload'))
            ->assertOk()
            ->assertSee('limits: ' . \Illuminate\Support\Js::from($limits)->toHtml(), false)
            ->assertSee('min="' . $limits['dupPercentMin'] . '" max="' . $limits['dupPercentMax'] . '"', false);
    }

    public function test_the_node_tests_use_the_same_limits_as_the_server(): void
    {
        // tests/Js/serverLimits.json is what the JS tests (sizes, tag rules) run against: it must be the server's values.
        $nodeTestLimits = json_decode(file_get_contents(base_path('tests/Js/serverLimits.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(\App\Livewire\UploadImages::pageLimits(), $nodeTestLimits);
    }

    public function test_admin_dashboard_no_longer_reports_the_old_upload_temp_folder(): void
    {
        $this->actingAs(User::factory()->create());
        // An empty storage folder: the dashboard sums folder sizes, and the real one can hold many photos.
        $emptyStoragePath = sys_get_temp_dir() . '/dashboard-test-' . getmypid();
        @mkdir($emptyStoragePath . '/app', 0777, true);
        $this->app->useStoragePath($emptyStoragePath);

        try {
            \Livewire\Livewire::test(\App\Livewire\Admin\Dashboard::class)
                ->assertOk()
                ->assertSee('Storagespace used by full sized Images: 0.00 MB')
                // Nothing writes livewire-tmp since M3, so its line and button are gone too (M11 step 6).
                ->assertDontSee('Livewire temporary files')
                ->assertDontSee('temporary upload files')
                ->assertDontSee('brick', false);
        } finally {
            rmdir($emptyStoragePath . '/app');
            rmdir($emptyStoragePath);
        }
    }

    public function test_upload_url_serves_the_new_page_and_the_old_pipeline_routes_are_gone(): void
    {
        $this->assertSame('/upload', route('upload', [], false));
        $this->assertSame('/upload/image', route('upload.image.store', [], false));
        $this->assertSame(\App\Livewire\UploadImages::class, \Illuminate\Support\Facades\Route::getRoutes()->getByName('upload')->getAction('controller'));
        foreach (['upload.multiple', 'media.upload', 'media.upload.start', 'media.upload.complete', 'media.upload.cancel'] as $name) {
            $this->assertFalse(\Illuminate\Support\Facades\Route::has($name), "$name should be gone");
        }
        $this->actingAs(User::factory()->create())->get('/temp/' . \Illuminate\Support\Str::uuid())->assertNotFound();
    }
}
