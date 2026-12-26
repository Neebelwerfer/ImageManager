<?php

namespace App\Livewire\Modal\Image;

use App\Livewire\Concerns\CreatesCollections;
use App\Livewire\Modal\Upload\EditRelations;
use Livewire\Attributes\Validate;
use LivewireUI\Modal\ModalComponent;

class CreateRelationClassification extends ModalComponent
{
    use CreatesCollections;

    // Set once when the modal opens: category or album.
    #[\Livewire\Attributes\Locked]
    public $type = 'category';

    // Set when the new folder goes inside another folder; empty for a new top-level folder.
    #[\Livewire\Attributes\Locked]
    public ?int $parentId = null;

    #[Validate('required|string|max:255')]
    public $name;

    public function save()
    {
        $this->validate();

        if(in_array($this->type, ['category', 'album'], true)) {
            // The services check the name (categories: once per owner; folders: unique among siblings, ignoring case),
            // the depth and the rights.
            $created = $this->createCollection($this->type, (string) $this->name, $this->type === 'album' ? $this->parentId : null, [
                'taken' => 'Name already exists',
                'forbidden' => 'You are not allowed to do that',
                'gone' => 'That folder no longer exists',
            ]);
            if(is_string($created)) return $this->addError('name', $created);
        }

        // Details' picker (EditRelations) reloads on 'refresh' (a new category) and on 'folderChanged' (any new folder);
        // a folder page and the left bar listen for 'folderChanged' too.
        $this->closeModalWithEvents(
            $this->parentId === null ? [EditRelations::class => 'refresh', 'folderChanged'] : [['folderChanged', [$this->parentId]]]
        );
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
