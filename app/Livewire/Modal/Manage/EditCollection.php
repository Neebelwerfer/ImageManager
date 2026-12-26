<?php

namespace App\Livewire\Modal\Manage;

use App\Exceptions\RuleViolation;
use App\Models\Album;
use App\Services\AlbumService;
use App\Services\CategoryService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\ImageCategory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use LivewireUI\Modal\ModalComponent;

// The category or folder is NOT a public model property: Livewire would re-load such a property on every request and
// fail with a 404 once it is deleted in another tab, and the browser could swap it. It is read again from the locked
// id, through the owner check (category) or the service's access check (folder), every time it is used.
class EditCollection extends ModalComponent
{
    public $name;

    #[Locked]
    public $collectionID;
    #[Locked]
    public $collectionType;

    #[Computed]
    public function collection(): ImageCategory|Album|null
    {
        if($this->collectionType === 'category') {
            return ImageCategory::owned(Auth::id())->find($this->collectionID);
        }
        if($this->collectionType === 'album') {
            return Album::accessibleBy(Auth::id())->find($this->collectionID);
        }

        return null;
    }

    private function goneMessage(): string
    {
        return $this->collectionType === 'album' ? 'This folder no longer exists.' : 'This category no longer exists.';
    }

    public function save()
    {
        // A second try must show its own refusal, not the one from the try before.
        $this->resetErrorBag();
        if($this->collection === null) return $this->addError('name', $this->goneMessage());
        if(!$this->mayRename()) return $this->addError('name', 'You are not allowed to do that');

        if($this->collectionType === 'album') {
            try {
                app(AlbumService::class)->rename(Auth::user(), (int) $this->collectionID, (string) $this->name);
            } catch (AuthorizationException $e) {
                return $this->addError('name', 'You are not allowed to do that');
            } catch (ModelNotFoundException $e) {
                return $this->addError('name', $this->goneMessage());
            } catch (RuleViolation $e) {
                return $this->addError('name', $e->getMessage());
            }
        } else {
            // The same name rule as creating a category: not empty, not one I already use.
            try {
                app(CategoryService::class)->rename(Auth::user(), (int) $this->collectionID, (string) $this->name);
            } catch (ModelNotFoundException $e) {
                return $this->addError('name', $this->goneMessage());
            } catch (RuleViolation $e) {
                return $this->addError('name', $e->getMessage());
            }
        }
        $this->dispatch('collectionEdited', $this->name);
        $this->dispatch('folderChanged'); // the left bar shows the new name
        $this->closeModal();
    }

    public function delete()
    {
        if($this->collection === null) return $this->addError('name', $this->goneMessage());

        if($this->collectionType === 'album') {
            try {
                app(AlbumService::class)->delete(Auth::user(), (int) $this->collectionID);
            } catch (AuthorizationException $e) {
                return $this->addError('name', 'You are not allowed to do that');
            } catch (ModelNotFoundException $e) {
                return $this->addError('name', $this->goneMessage());
            }
        } else {
            $this->collection->delete();
        }
        $this->dispatch('collectionDeleted', $this->name);
        $this->closeModal();
    }

    /** Renaming: owner and managers for a folder; categories are always the owner's. Others only see the people. */
    protected function mayRename(): bool
    {
        if($this->collection === null) return false;
        if($this->collectionType !== 'album') return true;

        return app(ImageAccess::class)->albumCan(Auth::user(), $this->collection, AlbumAbility::Rename);
    }

    /** Moving: subfolders only (a root stays a root), for owner and managers. */
    protected function mayMove(): bool
    {
        if($this->collection === null || $this->collectionType !== 'album') return false;

        return app(ImageAccess::class)->mayMoveFolder(Auth::user(), $this->collection);
    }

    /** Owner and managers delete subfolders; only the owner deletes a root. Categories are always the owner's. */
    protected function mayDelete(): bool
    {
        if($this->collection === null) return false;
        if($this->collectionType !== 'album') return true;

        return app(ImageAccess::class)->mayDeleteFolder(Auth::user(), $this->collection);
    }

    /** Words for the delete confirm: how many subfolders go with it. */
    protected function deleteConfirmText(): string
    {
        if($this->collectionType !== 'album') return 'Delete this ' . $this->collectionType . '?';

        $count = app(AlbumService::class)->subfolderCount(Auth::user(), $this->collection);
        $with = $count === 0 ? '' : ' and its ' . $count . ' ' . \Illuminate\Support\Str::plural('subfolder', $count);

        return 'Delete "' . $this->collection->name . '"' . $with . '? Images are not deleted.';
    }

    public function mount($collectionId, $collectionType)
    {
        $this->collectionID = $collectionId;
        $this->collectionType = match ($collectionType) {
            'category', 'categories' => 'category',
            'album', 'albums' => 'album',
            default => null,
        };
        if($this->collection === null)
            $this->closeModal();
        else
            $this->name = $this->collection->name;
    }

    public function render()
    {
        return view('livewire.modal.manage.edit-collection');
    }
}
