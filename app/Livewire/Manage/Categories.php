<?php

namespace App\Livewire\Manage;

use App\Livewire\Concerns\CreatesCollections;
use App\Models\ImageCategory;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.manage')]
class Categories extends Component
{
    use CreatesCollections;
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;

    private const CATEGORIES_PER_PAGE = 50;

    #[Validate('required|min:1')]
    public string $name = '';


    public function create()
    {
        $this->validate();

        $created = $this->createCollection('category', $this->name, messages: ['taken' => 'Category already exists']);
        if(is_string($created)) return $this->addError('name', $created);
        $this->resetPage(); // the list is filtered by the typed name, a later page may no longer exist
    }

    public function render()
    {
        return view('livewire.manage.categories',
            [
                'categories' => ImageCategory::owned(Auth::user()->id)
                    // Only my images count, as before (a category is private to its owner anyway).
                    ->withCount(['images' => fn ($images) => $images->where('images.owner_id', Auth::id())])
                    ->where('name', 'like', '%' . $this->name . '%')
                    ->orderByRaw('lower(name)')->orderBy('id')->paginate(self::CATEGORIES_PER_PAGE)
            ]);
    }
}
