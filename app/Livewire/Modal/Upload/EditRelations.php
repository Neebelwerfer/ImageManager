<?php

namespace App\Livewire\Modal\Upload;

use App\Livewire\Modal\Image\Details;
use App\Models\ImageCategory;
use App\Services\AlbumService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use LivewireUI\Modal\ModalComponent;

class EditRelations extends ModalComponent
{
    private const CATEGORIES_SHOWN = 20;

    // Set once when the modal opens; the browser may not switch the picker to another kind.
    #[Locked]
    public $type = 'category';
    #[Locked]
    public $noneOption = false;

    public function mount(string $type = 'category', $noneOption = false)
    {
        $this->type = $type;
        $this->noneOption = $noneOption;
    }

    /** The answer goes to Details only (it is the one opener), never to the window where other pages' pickers listen. */
    public function selectEntry(int $id)
    {
        $answer = $this->type === 'album' ? 'albumSelected' : 'categorySelected';
        $this->dispatch($answer, $id)->to(Details::class);
        $this->closeModal();
    }

    /** A category or folder was created (also a subfolder with the + in this tree): show the new list. */
    #[On('refresh')]
    #[On('folderChanged')]
    public function refresh() {
        unset($this->entries, $this->folders);
    }

    #[Computed()]
    public function entries()
    {
        if($this->type == 'category') {
            // Sorted by name like every other category list. Only the first page is shown (no paging bar here): a
            // person with more categories than that cannot reach the rest from Details yet.
            return ImageCategory::owned(Auth::id())->orderByRaw('lower(name)')->orderBy('id')->paginate(self::CATEGORIES_SHOWN);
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
