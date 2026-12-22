<?php

namespace App\Livewire\Modal\Image;

use App\Livewire\Modal\Upload\EditRelations;
use App\Models\Album;
use App\Models\ImageCategory;
use App\Services\AlbumService;
use App\Services\CategoryService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Services\TagService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;

class CreateRelationClassification extends ModalComponent
{

    public $type = 'category';

    // Set when the new folder goes inside another folder; empty for a new top-level folder.
    #[\Livewire\Attributes\Locked]
    public ?int $parentId = null;

    #[Validate('required|string|max:255')]
    public $name;

    public function save()
    {
        $this->validate();

        if($this->type == 'category') {
            if($this->checkIfExists($this->name)) {
                return $this->addError('name', 'Name already exists');
            }
            app(CategoryService::class)->create(Auth::user(), $this->name);
        } else if ($this->type == 'album') {
            // The service checks the name (unique among siblings, ignoring case), the depth and the rights.
            try {
                $service = app(AlbumService::class);
                $this->parentId === null
                    ? $service->createRoot(Auth::user(), $this->name)
                    : $service->createSubfolder(Auth::user(), Album::findOrFail($this->parentId), $this->name);
            } catch (AuthorizationException $e) {
                return $this->addError('name', 'You are not allowed to do that');
            } catch (ModelNotFoundException $e) {
                return $this->addError('name', 'That folder no longer exists');
            } catch (Exception $e) {
                return $this->addError('name', $e->getMessage());
            }
        }

        // Inside a folder page only that page needs to hear about it; the upload picker listens for 'refresh'.
        $this->closeModalWithEvents(
            $this->parentId === null ? [EditRelations::class => 'refresh', 'folderChanged'] : [['folderChanged', [$this->parentId]]]
        );
    }

    public function checkIfExists($name) {
        if($this->type == 'category') {
            return ImageCategory::owned(Auth::id())->where('name', $name)->exists();
        } else {
            return false;
        }
    }

    public function mount(string $type, ?int $parentId = null)
    {
        $this->type = $type;
        $this->parentId = $parentId;
    }

    public function render()
    {
        return view('livewire.modal.image.create-relation-classification');
    }
}
