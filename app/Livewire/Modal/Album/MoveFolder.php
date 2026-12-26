<?php

namespace App\Livewire\Modal\Album;

use App\Exceptions\RuleViolation;
use App\Models\Album;
use App\Services\AlbumService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use LivewireUI\Modal\ModalComponent;

// "Move to...": pick another folder of the same tree. AlbumService::move re-checks every rule (rights, cycles, depth, names).
class MoveFolder extends ModalComponent
{
    #[Locked]
    public int $folderId;

    public function mount(int $folderId)
    {
        $this->folderId = $folderId;
        abort_if($this->folder() === null, 404);
    }

    private function folder(): ?Album
    {
        return Album::accessibleBy(Auth::id())->find($this->folderId);
    }

    /**
     * Folders of the same tree in tree order, each with its indent level. Only folders the move rules allow are listed
     * (AlbumService::movableTargets: not the current parent, not itself or below it, not past the depth cap); the
     * folders around them still give the indent, so the list keeps the shape of the tree.
     */
    private function targets(Album $folder): array
    {
        $allowed = app(AlbumService::class)->movableTargets(Auth::user(), $folder);
        $byParent = Album::where('root_id', $folder->root_id)->orderByRaw('lower(name)')->get(['id', 'name', 'parent_id'])->groupBy(fn ($row) => $row->parent_id ?? 0);

        $list = [];
        $walk = function (int $parentKey, int $indent) use (&$walk, &$list, $byParent, $allowed) {
            foreach ($byParent->get($parentKey, []) as $row) {
                if (in_array($row->id, $allowed, true)) {
                    $list[] = ['id' => $row->id, 'name' => $row->name, 'indent' => $indent];
                }
                $walk($row->id, $indent + 1);
            }
        };
        $walk(0, 0);

        return $list;
    }

    public function moveTo(int $parentId)
    {
        $folder = $this->folder();
        $parent = $folder === null ? null : Album::accessibleBy(Auth::id())->find($parentId);
        abort_if($folder === null || $parent === null, 404);

        try {
            app(AlbumService::class)->move(Auth::user(), $folder, $parent);
        } catch (AuthorizationException $e) {
            return $this->addError('move', 'You are not allowed to do that');
        } catch (RuleViolation $e) {
            return $this->addError('move', $e->getMessage());
        }

        // Open the folder again from its new place: that closes this modal and the Manage folder one under it, and
        // redraws the breadcrumb, which sits outside the page component and cannot be refreshed by Livewire alone.
        $this->redirect(route('collection.type.show', ['albums', $folder->id]), navigate: true);
    }

    public function render()
    {
        $folder = $this->folder();
        abort_if($folder === null, 404);

        return view('livewire.modal.album.move-folder', ['folder' => $folder, 'targets' => $this->targets($folder)]);
    }
}
