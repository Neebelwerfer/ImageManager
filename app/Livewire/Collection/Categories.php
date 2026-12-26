<?php

namespace App\Livewire\Collection;

use App\Models\Image;
use App\Models\ImageCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.collection')]
class Categories extends Component
{
    // The shared paging bar calls nextPage()/previousPage(): they exist only with this trait.
    use WithPagination;

    public $name = '';

    public function getImageFromCategory(ImageCategory $category)
    {
        // Public Livewire methods can be called with any id from the browser.
        abort_unless($category->owner_id === Auth::id(), 404);

        $key = "category-thumbnail-".$category->id;
        $imageUuid = Cache::get($key);
        $image = Image::find($imageUuid);
        if($image === null)
        {
            $image = $category->images()->first();
            if($image=== null)
            {
                return null;
            }
            Cache::set($key, $image->uuid, 3600);
        }
        return $image;
    }

    public function render()
    {
        return view('livewire.collection.categories',
            [
                'categories' => ImageCategory::owned(Auth::id())->where('name', 'like', '%' . $this->name . '%')->paginate(20)
            ]);
    }
}
