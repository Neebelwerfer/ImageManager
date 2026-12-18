<?php

namespace App\Livewire\Modal\Manage;

use App\Models\Album;
use App\Services\AlbumService;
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
        if($this->collectionType === 'album') {
            app(AlbumService::class)->rename(Auth::user(), $this->collection, $this->name);
        } else {
            $this->collection->update(['name' => $this->name]);
        }
        $this->dispatch('collectionEdited', $this->name);
        $this->closeModal();
    }

    public function delete()
    {
        if($this->collectionType === 'album') {
            app(AlbumService::class)->delete(Auth::user(), $this->collection);
        } else {
            $this->collection->delete();
        }
        $this->dispatch('collectionDeleted', $this->name);
        $this->closeModal();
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
