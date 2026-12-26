<?php

namespace Tests\Feature;

use App\Livewire\Modal\Upload\CollectionSelection;
use App\Livewire\Modal\Upload\EditRelations;
use App\Models\Album;
use App\Models\User;
use App\Services\AlbumService;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M5 T5.5 / V29: the folders the pickers offer, creating inside a folder, and the picker modals rendering. */
class FolderPickerTest extends TestCase
{
    use RefreshDatabase;

    private AlbumService $service;
    private User $me;
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AlbumService::class);
        $this->me = User::factory()->create(['name' => 'Me']);
        $this->anna = User::factory()->create(['name' => 'Anna']);
        $this->actingAs($this->me);
    }

    private function byName(): array
    {
        return collect($this->service->addableFolders($this->me))->keyBy('name')->all();
    }

    public function test_my_own_folders_at_every_depth_are_offered_with_their_parent_and_plus_rights(): void
    {
        $family = $this->service->createRoot($this->me, 'Family');
        $y2025 = $this->service->createSubfolder($this->me, $family, '2025');
        $this->service->createSubfolder($this->me, $y2025, 'Holiday');

        $list = $this->byName();

        $this->assertEqualsCanonicalizing(['Family', '2025', 'Holiday'], array_keys($list));
        $this->assertNull($list['Family']['parentId']);
        $this->assertSame($family->id, $list['2025']['parentId']);
        $this->assertSame($y2025->id, $list['Holiday']['parentId']);
        $this->assertSame(['mine', 'mine', 'mine'], array_column($list, 'section'));
        $this->assertTrue($list['Family']['canAdd'] && $list['Holiday']['canAdd']);
        $this->assertSame('', $list['Family']['note']);
    }

    public function test_shared_trees_follow_the_role_on_the_root_and_viewer_only_trees_are_left_out(): void
    {
        $asContributor = $this->service->createRoot($this->anna, 'Friends');
        $this->service->createSubfolder($this->anna, $asContributor, 'Trips');
        $asManager = $this->service->createRoot($this->anna, 'Club');
        $this->service->createSubfolder($this->anna, $asManager, 'Events');
        $asViewer = $this->service->createRoot($this->anna, 'Look only');
        $this->service->createSubfolder($this->anna, $asViewer, 'Hidden inner');
        $this->service->createRoot($this->anna, 'Not shared');
        $this->service->share($this->anna, $asContributor, $this->me, AlbumRole::Contributor);
        $this->service->share($this->anna, $asManager, $this->me, AlbumRole::Manager);
        $this->service->share($this->anna, $asViewer, $this->me, AlbumRole::Viewer);

        $list = $this->byName();

        $this->assertEqualsCanonicalizing(['Friends', 'Trips', 'Club', 'Events'], array_keys($list), 'no viewer tree, no stranger tree');
        $this->assertSame('shared', $list['Trips']['section']);
        $this->assertSame('Anna · contributor', $list['Friends']['note']);
        $this->assertSame('Anna · manager', $list['Club']['note']);
        $this->assertSame('', $list['Trips']['note'], 'only the root carries the note');
        $this->assertFalse($list['Friends']['canAdd'] || $list['Trips']['canAdd'], 'a contributor files images but does not shape the tree');
        $this->assertTrue($list['Club']['canAdd'] && $list['Events']['canAdd']);
    }

    public function test_the_deepest_level_offers_no_plus(): void
    {
        $folder = $this->service->createRoot($this->me, 'Level 1');
        foreach (range(2, Album::MAX_DEPTH_LEVELS) as $level) {
            $folder = $this->service->createSubfolder($this->me, $folder, 'Level ' . $level);
        }

        $list = $this->byName();

        $this->assertTrue($list['Level 5']['canAdd']);
        $this->assertFalse($list['Level 6']['canAdd']);
    }

    public function test_creating_inside_a_folder_through_the_upload_picker_and_its_refusals(): void
    {
        $family = $this->service->createRoot($this->me, 'Family');
        $picker = Livewire::test(CollectionSelection::class)->instance();

        $result = $picker->create('album', ' Summer ', $family->id);
        $summer = Album::where('name', 'Summer')->sole();
        $this->assertSame(['entry' => ['id' => $summer->id, 'name' => 'Summer', 'path' => 'Family / Summer']], $result);
        $this->assertSame([$family->id, $family->id, $this->me->id], [$summer->parent_id, $summer->root_id, $summer->owner_id]);

        $this->assertArrayHasKey('error', $picker->create('album', 'summer', $family->id), 'same name among siblings, ignoring case');
        $this->assertArrayHasKey('entry', $picker->create('album', 'Summer'), 'the same name at the top level is another place');
        $this->assertSame(['error' => 'That folder no longer exists.'], $picker->create('album', 'Ghost', 999999));
    }

    public function test_a_contributor_cannot_create_inside_a_shared_folder_and_a_stranger_gets_nothing(): void
    {
        $friends = $this->service->createRoot($this->anna, 'Friends');
        $this->service->share($this->anna, $friends, $this->me, AlbumRole::Contributor);
        $private = $this->service->createRoot($this->anna, 'Private');
        $picker = Livewire::test(CollectionSelection::class)->instance();

        $this->assertSame(['error' => 'You are not allowed to create a folder there.'], $picker->create('album', 'Mine now', $friends->id));
        $this->assertSame(['error' => 'That folder no longer exists.'], $picker->create('album', 'Sneaky', $private->id));
        $this->assertSame(0, Album::whereIn('name', ['Mine now', 'Sneaky'])->count());
    }

    public function test_the_details_picker_renders_the_tree_with_the_folders_and_the_none_option_stays_for_categories(): void
    {
        $family = $this->service->createRoot($this->me, 'Family');
        $this->service->createSubfolder($this->me, $family, 'Holiday');

        Livewire::test(EditRelations::class, ['type' => 'album'])
            ->assertSeeHtml('data-testid="folder-picker"')->assertSeeHtml('data-testid="folder-filter"')->assertSee('Family')->assertSee('Holiday')->assertSee('New top-level folder');
        Livewire::test(EditRelations::class, ['type' => 'category', 'noneOption' => true])->assertDontSeeHtml('data-testid="folder-picker"')->assertSee('None');
    }

    public function test_choosing_in_the_details_picker_reports_the_folder_and_closes(): void
    {
        $family = $this->service->createRoot($this->me, 'Family');

        // To Details only, never to the window where the grid and upload pickers listen.
        Livewire::test(EditRelations::class, ['type' => 'album'])->call('selectEntry', $family->id)
            ->assertDispatchedTo(\App\Livewire\Modal\Image\Details::class, 'albumSelected', $family->id);
        Livewire::test(EditRelations::class, ['type' => 'category', 'noneOption' => true])->call('selectEntry', -1)
            ->assertDispatchedTo(\App\Livewire\Modal\Image\Details::class, 'categorySelected', -1);
    }

    public function test_a_subfolder_made_with_the_plus_shows_in_the_details_picker_at_once(): void
    {
        $family = $this->service->createRoot($this->me, 'Family');
        $picker = Livewire::test(EditRelations::class, ['type' => 'album'])->assertDontSee('Beach');
        $this->assertContains('folderChanged', $picker->effects['listeners'] ?? [], 'the picker must hear about a new subfolder');

        // What CreateRelationClassification sends after "+" (a subfolder): folderChanged with the parent id.
        $this->service->createSubfolder($this->me, $family, 'Beach');
        $picker->dispatch('folderChanged', $family->id)->assertSee('Beach');
    }

    public function test_the_upload_page_opens_the_folder_picker_with_a_folder_button(): void
    {
        $this->get(route('upload'))->assertOk()->assertSee('Add folder')->assertDontSee('Add album');
    }
}
