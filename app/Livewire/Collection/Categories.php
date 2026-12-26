<?php

namespace App\Livewire\Collection;

use App\Models\Image;
use App\Models\ImageCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

// 'folderChanged' is also what the Create Category modal sends when it is done.
#[On('folderChanged')]
#[Layout('layouts.collection')]
class Categories extends Component
{
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;

    public $name = '';

    /** How long a category card keeps the same cover image. */
    private const COVER_CACHE_SECONDS = 3600;

    /**
     * One of the category's images as its cover, remembered for a while (as Album::coverImage does for folders). Only
     * for the view (protected: the browser cannot call it), which lists my own categories.
     */
    protected function getImageFromCategory(ImageCategory $category): ?Image
    {
        $key = 'category-thumbnail-' . $category->id;
        $uuid = Cache::get($key);
        // A remembered image may have left the category (or been deleted) since: then a new cover is chosen at once.
        $image = $uuid ? $category->images()->whereKey($uuid)->first() : null;
        if ($image === null) {
            $image = $category->images()->first();
            if ($image === null) {
                return null;
            }
            Cache::set($key, $image->uuid, self::COVER_CACHE_SECONDS);
        }

        return $image;
    }

    public function render()
    {
        return view('livewire.collection.categories',
            [
                'categories' => ImageCategory::owned(Auth::id())->where('name', 'like', '%' . $this->name . '%')->orderByRaw('lower(name)')->orderBy('id')->paginate(20)
            ]);
    }
}
