<?php

namespace App\Livewire;

use App\Support\UploadLimits;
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
            // The page refuses files over these before decoding them; the endpoint checks them again.
            'originalMaxBytes' => UploadLimits::ORIGINAL_MAX_BYTES,
            'originalMimeTypes' => UploadLimits::ORIGINAL_MIME_TYPES,
        ]);
    }
}
