<?php

namespace App\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;

/** The browser-side upload page (M3). All the work happens in resources/js/Images/UploadPage.js. */
#[Layout('layouts.app')]
class UploadImages extends Component
{
    public function render()
    {
        return view('livewire.upload-images', [
            'concurrency' => config('upload.concurrency'),
        ]);
    }
}
