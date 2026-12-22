<?php

namespace App\Livewire\Modal\Upload;

use App\Models\ImageCategory;
use App\Services\AlbumService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use LivewireUI\Modal\ModalComponent;

class EditRelations extends ModalComponent
{

    public $type = 'category';
    public $noneOption = false;

    public function mount(string $type = 'category', $noneOption = false)
    {
        $this->type = $type;
        $this->noneOption = $noneOption;
    }

    public function selectEntry(int $id)
    {

        $this->dispatch($this->getEventName($this->type), $id);
        $this->closeModal();
    }

    private function getEventName(string $type) {
        switch ($type) {
            case 'category':
                return 'categorySelected';
            case 'album':
                return 'albumSelected';
        }
    }

    #[On('refresh')]
    public function refresh() {
        unset($this->entries, $this->folders);
    }

    #[Computed()]
    public function entries()
    {
        if($this->type == 'category') {
            return ImageCategory::owned(Auth::id())->paginate(20);
        }
    }

    /** Folders are picked in a tree: every folder the user may add images to, as a flat list for the browser. */
    #[Computed()]
    public function folders(): array
    {
        return app(AlbumService::class)->addableFolders(Auth::user());
    }

    public function render()
    {
        return view('livewire.modal.upload.edit-relations');
    }
}
