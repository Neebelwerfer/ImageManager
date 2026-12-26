<?php

namespace Tests\Feature;

use App\Livewire\Modal\Album\FolderBrowser;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M7 T7.2: the phone shell: the menu drawer, the tabs that replace the sidebar, and the Folders modal. */
class PhoneShellTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $folders;
    private User $me;
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->folders = app(AlbumService::class);
        $this->me = User::factory()->create(['name' => 'Me']);
        $this->anna = User::factory()->create(['name' => 'Anna']);
    }

    public function test_the_folders_modal_lists_every_folder_i_can_see_including_viewer_trees_and_nothing_else(): void
    {
        $mine = $this->folders->createRoot($this->me, 'Family');
        $this->folders->createSubfolder($this->me, $mine, '2025');
        $viewerTree = $this->folders->createRoot($this->anna, 'Look only');
        $this->folders->createSubfolder($this->anna, $viewerTree, 'Inner');
        $this->folders->share($this->anna, $viewerTree, $this->me, AlbumRole::Viewer);
        $this->folders->createRoot($this->anna, 'Not shared');

        $names = array_column($this->folders->accessibleFolders($this->me), 'name');

        $this->assertEqualsCanonicalizing(['Family', '2025', 'Look only', 'Inner'], $names);
        $this->assertNotContains('Not shared', $names);
    }

    public function test_the_modal_renders_the_tree_in_open_mode_with_a_link_to_all_folders(): void
    {
        $this->folders->createRoot($this->me, 'Family');

        Livewire::actingAs($this->me)->test(FolderBrowser::class)
            ->assertSee('Family')
            ->assertSeeHtml('data-testid="folder-picker"')
            ->assertSeeHtml('data-testid="all-folders-link"')
            ->assertSeeHtml('__ID__');
    }

    public function test_a_folder_page_has_the_phone_folders_button_and_a_category_page_does_not(): void
    {
        $folder = $this->folders->createRoot($this->me, 'Family');

        $this->actingAs($this->me)->get(route('collection.type.show', ['albums', $folder->id]))
            ->assertOk()->assertSeeHtml('data-testid="phone-folders"');
        $category = \App\Models\ImageCategory::factory()->create(['owner_id' => $this->me->id]);
        $this->actingAs($this->me)->get(route('collection.type.show', ['categories', $category->id]))
            ->assertOk()->assertDontSeeHtml('data-testid="phone-folders"');
    }

    public function test_every_page_with_a_navbar_has_the_menu_button_and_the_drawer_with_the_main_links(): void
    {
        $response = $this->actingAs($this->me)->get(route('collection'))->assertOk();

        $response->assertSeeHtml('data-testid="menu-button"')->assertSeeHtml('data-testid="menu-drawer"');
        $html = $response->getContent();
        $drawer = substr($html, strpos($html, 'data-testid="menu-drawer"'));
        foreach (['Collection', 'Manage', 'Upload Image', 'Profile', 'Log Out', 'Light', 'Dark', 'System'] as $entry) {
            $this->assertStringContainsString($entry, $drawer, "$entry is missing from the phone drawer");
        }
    }

    public function test_collection_and_manage_pages_have_phone_tabs_in_place_of_the_sidebar(): void
    {
        $this->actingAs($this->me)->get(route('collection'))->assertSeeHtml('data-testid="phone-tabs"')->assertSee('Categories');
        $this->actingAs($this->me)->get(route('manage.albums'))->assertSeeHtml('data-testid="phone-tabs"');
    }

    public function test_the_early_theme_script_is_in_the_head_of_the_app_and_the_login_layouts(): void
    {
        $marker = "document.documentElement.classList.toggle('dark'";

        $this->actingAs($this->me)->get(route('collection'))->assertSee($marker, false);
        auth()->logout();
        $this->get(route('login'))->assertSee($marker, false);
    }

    public function test_the_collection_links_lead_to_the_folders_page_and_stay_marked_on_every_collection_page(): void
    {
        $folders = route('collection.album');
        foreach (['home', 'collection', 'collection.album', 'collection.category'] as $name) {
            $html = $this->actingAs($this->me)->get(route($name))->assertOk()->getContent();
            $this->assertStringContainsString('href="' . $folders . '"', $html, "$name: the Collection link opens Folders");
            $this->assertStringNotContainsString('<a href="' . route('collection') . '" class="block p-6', $html, "$name: the home card no longer opens Images");
        }
        $this->actingAs($this->me)->get(route('collection'))->assertSee('Images'); // the Images page itself is still there
    }
}
