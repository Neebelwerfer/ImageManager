<?php

namespace App\Livewire;

use App\Models\Image;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

#[Layout('layouts.app')]
class ImageShow extends Component
{
    public Image $image;

    public function back()
    {
        return $this->redirect(route('collection'), true);
    }

    public function mount($imageUuid)
    {
        if(!isset($imageUuid) or empty($imageUuid)) {
            abort(404, 'Image not found');
        }

        // Assign only after the check: a typed property cannot hold null.
        $image = Image::visibleTo(Auth::id())->find($imageUuid);
        if($image === null) {
            abort(404, 'Image not found');
        }
        $this->image = $image;
    }

    #[On('deleteImage')]
    public function delete()
    {
        if($this->image->owner_id !== Auth::id()) {
            abort(404, 'Image not found');
        }

        $this->image->delete();
        return $this->redirect(route('collection'), true);
    }

    public function render()
    {
        return view('livewire.image-show');
    }
}
