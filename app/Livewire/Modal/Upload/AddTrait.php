<?php

namespace App\Livewire\Modal\Upload;

use App\Models\Traits;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;

class AddTrait extends ModalComponent
{
    public function selectTrait(Traits $trait)
    {
        abort_unless($trait->owner_id === Auth::id(), 404);

        $this->dispatch('traitSelected', $trait->id);
        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.modal.upload.add-trait',
            [
                'traits' => Traits::owned(Auth::id())->paginate(20),
            ]);
    }
}
