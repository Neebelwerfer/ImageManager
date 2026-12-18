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
        abort_unless(Album::accessibleBy(Auth::id())->whereKey($album->id)->exists(), 404);

        $key = "album-thumbnail-".$album->id;
        $imageUuid = Cache::get($key);
        $image = $imageUuid ? $album->images()->whereKey($imageUuid)->first() : null; // a cached image may have left the album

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
                'albums' => Album::accessibleBy(Auth::id())->with('owner')->where('name', 'ilike', '%'.$this->name.'%')
                    ->orderByRaw('owner_id = ? desc', [Auth::id()])->orderBy('name')->paginate(20),
            ]);
    }
}
