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
        $this->get(route('upload.browser'))->assertRedirect(route('login'));
    }

    public function test_page_renders_with_endpoint_and_concurrency(): void
    {
        config(['upload.concurrency' => 5]);

        $this->actingAs(User::factory()->create())->get(route('upload.browser'))
            ->assertOk()
            ->assertSee('uploadPage(', false)
            ->assertSee(str_replace('/', '\\/', route('upload.image.store')), false)
            ->assertSee('concurrency: 5', false);
    }

    public function test_new_page_does_not_shadow_the_old_one(): void
    {
        $this->assertSame('/upload/new', route('upload.browser', [], false));
        $this->assertSame('/upload', route('upload', [], false));
    }
}
