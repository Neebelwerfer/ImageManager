<?php

namespace App\Livewire\Modal\Manage;

use App\Models\Album;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\ImageCategory;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;

class EditCollection extends ModalComponent
{
    public $collection;

    public $name;

    #[Locked]
    public $collectionID;
    #[Locked]
    public $collectionType;

    public function save()
    {
        if(!$this->mayRename()) return $this->addError('name', 'You are not allowed to do that');

        if($this->collectionType === 'album') {
            try {
                app(AlbumService::class)->rename(Auth::user(), $this->collection, $this->name);
            } catch (AuthorizationException $e) {
                return $this->addError('name', 'You are not allowed to do that');
            } catch (Exception $e) {
                return $this->addError('name', $e->getMessage());
            }
        } else {
            $this->collection->update(['name' => $this->name]);
        }
        $this->dispatch('collectionEdited', $this->name);
        $this->dispatch('folderChanged'); // the left bar shows the new name
        $this->closeModal();
    }

    public function delete()
    {
        if($this->collectionType === 'album') {
            try {
                app(AlbumService::class)->delete(Auth::user(), $this->collection);
            } catch (AuthorizationException $e) {
                return $this->addError('name', 'You are not allowed to do that');
            }
        } else {
            $this->collection->delete();
        }
        $this->dispatch('collectionDeleted', $this->name);
        $this->closeModal();
    }

    /** Renaming: owner and managers for a folder; categories are always the owner's. Others only see the people. */
    public function mayRename(): bool
    {
        if(!isset($this->collection)) return false;
        if($this->collectionType !== 'album') return true;

        return app(ImageAccess::class)->albumCan(Auth::user(), $this->collection, AlbumAbility::Rename);
    }

    /** Moving: subfolders only (a root stays a root), for owner and managers. */
    public function mayMove(): bool
    {
        if(!isset($this->collection) || $this->collectionType !== 'album' || $this->collection->isRoot()) return false;

        return app(ImageAccess::class)->albumCan(Auth::user(), $this->collection, AlbumAbility::ManageFolders);
    }

    /** Owner and managers delete subfolders; only the owner deletes a root. Categories are always the owner's. */
    public function mayDelete(): bool
    {
        if(!isset($this->collection)) return false;
        if($this->collectionType !== 'album') return true;

        return app(ImageAccess::class)->albumCan(Auth::user(), $this->collection, $this->collection->isRoot() ? AlbumAbility::Delete : AlbumAbility::ManageFolders);
    }

    /** Words for the delete confirm: how many subfolders go with it. */
    public function deleteConfirmText(): string
    {
        if($this->collectionType !== 'album') return 'Delete this ' . $this->collectionType . '?';

        $count = app(AlbumService::class)->subfolderCount(Auth::user(), $this->collection);
        $with = $count === 0 ? '' : ' and its ' . $count . ' ' . \Illuminate\Support\Str::plural('subfolder', $count);

        return 'Delete "' . $this->collection->name . '"' . $with . '? Images stay in your library.';
    }

    public function mount($collectionId, $collectionType)
    {
        $this->collectionID = $collectionId;
        switch($collectionType)
        {
            case 'category':
            case 'categories':
                $this->collection = ImageCategory::owned(Auth::id())->find($collectionId);
                $this->collectionType = "category";
                break;
            case 'album':
            case 'albums':
                $this->collection = Album::accessibleBy(Auth::id())->find($collectionId);
                $this->collectionType = "album";
                break;
        }
        if(!isset($this->collection))
            $this->closeModal();
        else
            $this->name = $this->collection->name;
    }

    public function render()
    {
        return view('livewire.modal.manage.edit-collection');
    }
}
