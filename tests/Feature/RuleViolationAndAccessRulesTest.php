<?php

namespace Tests\Feature;

use App\Exceptions\RuleViolation;
use App\Livewire\Modal\Manage\EditCollection;
use App\Models\Album;
use App\Models\Image;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** M11 step 3: broken rules are a RuleViolation (shown to the person), and each folder rule has one definition. */
class RuleViolationAndAccessRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private array $people = [];
    private Album $root;
    private Album $sub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $service = app(AlbumService::class);
        $this->root = Album::factory()->create(['owner_id' => $this->owner->id, 'name' => 'Family']);
        $this->sub = $service->createSubfolder($this->owner, $this->root, 'Holiday');
        foreach ([AlbumRole::Viewer, AlbumRole::Contributor, AlbumRole::Manager] as $role) {
            $this->people[$role->value] = User::factory()->create();
            $service->share($this->owner, $this->root, $this->people[$role->value], $role);
        }
    }

    public function test_a_broken_rule_is_a_rule_violation_with_a_message_for_the_person(): void
    {
        $service = app(AlbumService::class);

        foreach ([
            fn () => $service->createSubfolder($this->owner, $this->root, 'holiday'),
            fn () => $service->createSubfolder($this->owner, $this->root, '   '),
            fn () => $service->move($this->owner, $this->root, $this->sub),
            fn () => $service->share($this->owner, $this->root, $this->people['viewer'], AlbumRole::Viewer),
        ] as $action) {
            try {
                $action();
                $this->fail('expected a RuleViolation');
            } catch (RuleViolation $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_something_that_is_not_a_rule_reaches_the_error_handler_instead_of_a_form_field(): void
    {
        // A database failure must not be printed under the name field (and must not vanish from the log).
        $broken = \Mockery::mock(AlbumService::class, [app(ImageAccess::class)])->makePartial();
        $broken->shouldReceive('rename')->andThrow(new \RuntimeException('SQLSTATE[08006] secret details'));
        $this->app->instance(AlbumService::class, $broken);

        $this->expectException(\RuntimeException::class);
        Livewire::actingAs($this->owner)->test(EditCollection::class, ['collectionId' => $this->root->id, 'collectionType' => 'album'])
            ->set('name', 'New name')->call('save');
    }

    public function test_the_named_folder_rules_by_role(): void
    {
        $access = app(ImageAccess::class);
        $mine = Image::factory()->create(['owner_id' => $this->people['contributor']->id]);
        $theirs = Image::factory()->create(['owner_id' => $this->owner->id]);
        $who = ['owner' => $this->owner, ...$this->people];

        // delete folder: owner anything; manager only subfolders; the others nothing
        $expect = ['owner' => [true, true], 'manager' => [false, true], 'contributor' => [false, false], 'viewer' => [false, false]];
        foreach ($expect as $role => [$deletesRoot, $deletesSub]) {
            $this->assertSame($deletesRoot, $access->mayDeleteFolder($who[$role], $this->root), "$role deletes a root");
            $this->assertSame($deletesSub, $access->mayDeleteFolder($who[$role], $this->sub), "$role deletes a subfolder");
        }
        // move: subfolders only, owner and manager
        foreach (['owner' => true, 'manager' => true, 'contributor' => false, 'viewer' => false] as $role => $moves) {
            $this->assertFalse($access->mayMoveFolder($who[$role], $this->root), "$role moves a root");
            $this->assertSame($moves, $access->mayMoveFolder($who[$role], $this->sub), "$role moves a subfolder");
        }
        // remove an image: manager and owner any; contributor only their own; viewer none
        foreach ([
            ['owner', $theirs, true], ['manager', $theirs, true], ['contributor', $theirs, false],
            ['contributor', $mine, true], ['viewer', $mine, false], ['viewer', $theirs, false],
        ] as [$role, $image, $allowed]) {
            $this->assertSame($allowed, $access->mayRemoveImage($who[$role], $this->root, $image), "$role removes an image");
        }
        // the services enforce the same answers
        $service = app(AlbumService::class);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->delete($this->people['manager'], $this->root);
    }

    public function test_the_depth_rule_is_one_definition_for_lists_and_the_service(): void
    {
        $this->assertTrue(Album::allowsChildAtLevel(Album::MAX_DEPTH_LEVELS - 1));
        $this->assertFalse(Album::allowsChildAtLevel(Album::MAX_DEPTH_LEVELS));

        $service = app(AlbumService::class);
        $folder = $this->root;
        for ($level = 2; $level <= Album::MAX_DEPTH_LEVELS; $level++) {
            $folder = $service->createSubfolder($this->owner, $folder, "L$level");
        }
        $rows = collect($service->accessibleFolders($this->owner))->keyBy('id');
        $this->assertFalse($rows[$folder->id]['canAdd'], 'the deepest folder offers no "+"');
        $this->assertTrue($rows[$folder->parent_id]['canAdd']);
        try {
            $service->createSubfolder($this->owner, $folder, 'too deep');
            $this->fail('expected the depth rule');
        } catch (RuleViolation) {
            $this->addToAssertionCount(1);
        }
    }
}
