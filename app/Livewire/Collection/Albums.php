<?php

namespace App\Livewire\Collection;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Album;
use App\Services\AlbumService;
use App\Support\SqlLike;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

// A folder was created or changed in a modal: the page renders again (On on the class = Livewire's built-in $refresh).
#[On('folderChanged')]
#[Layout('layouts.collection')]
class Albums extends Component
{
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;


    #[Url('name', except:"")]
    public $name="";

    public function render()
    {
        // Without a search the top level (roots) only; a search finds folders of any depth, shown with their path.
        $searching = trim($this->name) !== '';
        $albums = Album::accessibleBy(Auth::id())->with('owner')->withCount(['children', 'images'])
            ->when(!$searching, fn ($query) => $query->roots(),
                fn ($query) => $query->where('name', 'ilike', SqlLike::containing(trim($this->name))))
            ->orderByRaw('owner_id = ? desc', [Auth::id()])->orderByRaw('lower(name)')->paginate(20);

        return view('livewire.collection.albums',
            [
                'albums' => $albums,
                'parentPaths' => $searching ? app(AlbumService::class)->parentPaths($albums->getCollection()) : [],
            ]);
    }
}
