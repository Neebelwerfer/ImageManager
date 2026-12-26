<?php

namespace App\Livewire\Manage;

use App\Livewire\Concerns\CreatesCollections;
use App\Models\Album;
use App\Services\AlbumService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.manage')]
class Albums extends Component
{
    use CreatesCollections;
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;

    private const FOLDERS_PER_PAGE = 50;

    #[Validate('required|min:1')]
    public string $name = '';

    public function create()
    {
        $this->validate();

        $created = $this->createCollection('album', $this->name);
        if(is_string($created)) return $this->addError('name', $created);
        $this->name = '';
        $this->resetPage();
    }

    public function render()
    {
        // Every folder of the owner, flat and sorted by name; the cards show the path above a subfolder.
        $albums = Album::owned(Auth::user()->id)->withCount('images')->orderByRaw('lower(name)')->orderBy('id')->paginate(self::FOLDERS_PER_PAGE);

        return view('livewire.manage.albums',
            [
                'albums' => $albums,
                'parentPaths' => app(AlbumService::class)->parentPaths($albums->getCollection()),
            ]);
    }
}
