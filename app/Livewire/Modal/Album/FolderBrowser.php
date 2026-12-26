<?php

namespace App\Livewire\Modal\Album;

use App\Services\AlbumService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use LivewireUI\Modal\ModalComponent;

/**
 * The phone's "Select Folder" button: the folder tree in a modal where tapping a name OPENS that folder and the + makes a
 * subfolder (the left bar with the tree does not fit on a phone). Same tree component as the pickers, in "open" mode. It
 * opens with the branches down to the folder the page shows (`folderId`; only used to open branches and mark the row: the
 * list itself holds nothing but folders the person may see).
 */
class FolderBrowser extends ModalComponent
{
    public ?int $folderId = null;

    // Bumped when a folder was created or changed, so the tree below is drawn again with the new folder in it.
    public int $treeVersion = 0;

    #[On('folderChanged')]
    public function folderChanged(): void
    {
        $this->treeVersion++;
    }

    /** Every folder I can see, as one flat list; the browser builds the tree (see AlbumService::accessibleFolders). */
    protected function folders(): array
    {
        return app(AlbumService::class)->accessibleFolders(Auth::user());
    }

    public function render()
    {
        return view('livewire.modal.album.folder-browser', ['folders' => $this->folders(), 'folderId' => $this->folderId]);
    }
}