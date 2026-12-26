<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M11 step 6d: the page shells (B15: one head for the app layout and the error pages; B6: the picker's host by id). */
class LayoutShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_pages_and_the_error_pages_share_one_head(): void
    {
        $me = User::factory()->create();
        $head = fn (string $html) => preg_replace('/content="[^"]*"/', '', substr($html, 0, strpos($html, '</head>')));

        $app = $this->actingAs($me)->get(route('collection'))->assertOk()->getContent();
        $error = $this->actingAs($me)->get('/no-such-page')->assertNotFound()->getContent();

        $this->assertStringContainsString('<title>Image Database</title>', $app);
        $this->assertStringContainsString('name="csrf-token"', $error);
        $this->assertStringContainsString("localStorage", $head($error), 'the theme script runs before the styles on an error page too');
        $this->assertSame($head($app), $head($error));
    }

    public function test_the_picker_teleports_into_the_host_the_layout_has(): void
    {
        $me = User::factory()->create();
        $html = $this->actingAs($me)->get(route('collection'))->assertOk()->getContent();

        $this->assertStringContainsString('id="simple-modal-host"', $html);
        $this->assertStringContainsString("x-teleport=\"#simple-modal-host\"", $html);
        $this->assertStringNotContainsString('body div.fixed', $html);
    }

    public function test_the_left_bar_and_the_phone_tabs_link_the_same_pages(): void
    {
        $me = User::factory()->create();
        foreach ([route('collection') => ['collection', 'collection.category', 'collection.album'], route('manage.albums') => ['manage.albums', 'manage.categories']] as $page => $routes) {
            $html = $this->actingAs($me)->get($page)->assertOk()->getContent();
            preg_match('/data-testid="phone-tabs".*?<\/nav>/s', $html, $tabs);
            foreach ($routes as $name) {
                $this->assertStringContainsString('href="' . route($name) . '"', $tabs[0], "$page: tab for $name");
                $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="' . route($name) . '"'), "$page: $name in the tabs and the left bar");
            }
        }
    }
}
