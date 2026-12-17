<?php

namespace App\Livewire\Collection;

use Livewire\Component;
use App\Models\Album;
use App\Models\Image;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;

#[Layout('layouts.collection')]
class Albums extends Component
{

    #[Url('name', except:"")]
    public $name="";

    public function getImageFromAlbum(Album $album)
    {
        // Public Livewire methods can be called with any id from the browser.
        abort_unless($album->owner_id === Auth::id(), 404);

        $key = "album-thumbnail-".$album->id;
        $imageUuid = Cache::get($key);
        $image = Image::find($imageUuid);

        if($image === null)
        {
            $image = $album->images()->first();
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
        return view('livewire.collection.albums',
            [
                'albums' => Album::owned(Auth::id())->where('name', 'like', '%'.$this->name.'%')->paginate(20),
            ]);
    }
}
