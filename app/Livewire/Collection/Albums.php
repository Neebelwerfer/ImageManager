<?php

namespace App\Livewire\Collection;

use Livewire\Component;
use App\Models\Album;
use App\Models\Image;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

#[Layout('layouts.collection')]
class Albums extends Component
{

    #[Url('name', except:"")]
    public $name="";

    // A folder was created from the modal: listening is enough, the page renders again.
    #[On('folderChanged')]
    public function folderChanged()
    {
    }

    public function getImageFromAlbum(Album $album)
    {
        // Public Livewire methods can be called with any id from the browser.
        abort_unless(Album::accessibleBy(Auth::id())->whereKey($album->id)->exists(), 404);

        return $album->coverImage();
    }

    public function render()
    {
        return view('livewire.collection.albums',
            [
                // Without a search the top level (roots) only; a search finds folders of any depth, shown with their path.
                'albums' => Album::accessibleBy(Auth::id())->with('owner')->withCount(['children', 'images'])
                    ->when(trim($this->name) === '', fn ($query) => $query->roots(),
                        fn ($query) => $query->where('name', 'ilike', '%' . addcslashes(trim($this->name), '\\%_') . '%'))
                    ->orderByRaw('owner_id = ? desc', [Auth::id()])->orderByRaw('lower(name)')->paginate(20),
            ]);
    }
}
