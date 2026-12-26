<?php

namespace App\Livewire\Collection;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Album;
use App\Services\AlbumService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

#[Layout('layouts.collection')]
class Albums extends Component
{
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;


    #[Url('name', except:"")]
    public $name="";

    // A folder was created from the modal: listening is enough, the page renders again.
    #[On('folderChanged')]
    public function folderChanged()
    {
    }

    public function render()
    {
        // Without a search the top level (roots) only; a search finds folders of any depth, shown with their path.
        $searching = trim($this->name) !== '';
        $albums = Album::accessibleBy(Auth::id())->with('owner')->withCount(['children', 'images'])
            ->when(!$searching, fn ($query) => $query->roots(),
                fn ($query) => $query->where('name', 'ilike', '%' . addcslashes(trim($this->name), '\\%_') . '%'))
            ->orderByRaw('owner_id = ? desc', [Auth::id()])->orderByRaw('lower(name)')->paginate(20);

        return view('livewire.collection.albums',
            [
                'albums' => $albums,
                'parentPaths' => $searching ? app(AlbumService::class)->parentPaths($albums->getCollection()) : [],
            ]);
    }
}
