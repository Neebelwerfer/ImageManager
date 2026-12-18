<?php

namespace App\Livewire\Modal\Image;

use App\Models\Image;
use App\Services\ImageService;
use App\Services\TagService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use LivewireUI\Modal\ModalComponent;

// One text field with suggestions. With an image id it tags that image (owner only); without one (upload review)
// it hands the chosen tag back to the page that opened it.
class AddTag extends ModalComponent
{
    #[Validate('required|min:1')]
    public $name;

    #[Locked]
    public ?string $imageUuid = null;

    public function mount(?string $imageUuid = null)
    {
        if($imageUuid !== null) {
            abort_unless(Image::ownedBy(Auth::id())->whereKey($imageUuid)->exists(), 404);
        }
        $this->imageUuid = $imageUuid;
    }

    #[Computed()]
    public function suggestions(): array
    {
        $image = $this->imageUuid === null ? null : Image::ownedBy(Auth::id())->find($this->imageUuid);
        return app(TagService::class)->suggest(Auth::user(), (string) $this->name, $image);
    }

    public function pick(string $name)
    {
        $this->name = $name;
        $this->save();
    }

    public function save()
    {
        $this->validate();

        // Rules apply to new names only; getOrCreate reuses an existing tag even if it predates them.
        try {
            $tag = app(TagService::class)->getOrCreate($this->name);
        } catch (\Exception $e) {
            $this->addError('name', $e->getMessage());
            return;
        }

        if($this->imageUuid !== null) {
            $image = Image::ownedBy(Auth::id())->findOrFail($this->imageUuid);
            app(ImageService::class)->addTag(Auth::user(), $image, $tag);
            $this->dispatch('imageTagsChanged');
        } else {
            $this->dispatch('tagSelected', ['id' => $tag->id, 'name' => $tag->name]);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.modal.image.add-tag');
    }
}
