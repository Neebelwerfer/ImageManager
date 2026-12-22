<?php

namespace App\Livewire\Manage;

use App\Models\Album;
use App\Services\AlbumService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts.manage')]
class Albums extends Component
{
    #[Validate('required|min:1')]
    public string $name = '';

    public function delete($id){

        $album = Album::owned(Auth::id())->find($id);
        if(isset($album)) {
            $album->delete();
        }
    }

    public function imageCount($id) : int
    {
        $album = Album::owned(Auth::id())->find($id);
        return $album === null ? 0 : $album->images()->count();
    }


    public function create()
    {
        $this->validate();

        try {
            app(AlbumService::class)->createRoot(Auth::user(), $this->name);
        } catch (Exception $e) {
            return $this->addError('name', $e->getMessage());
        }
        $this->name = '';
    }

    public function render()
    {
        // Every folder of the owner, flat and sorted by name; the cards show the path above a subfolder.
        $albums = Album::owned(Auth::user()->id)->orderByRaw('lower(name)')->paginate(50);

        return view('livewire.manage.albums',
            [
                'albums' => $albums,
                'parentPaths' => app(AlbumService::class)->parentPaths($albums->getCollection()),
            ]);
    }
}
