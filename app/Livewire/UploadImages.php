<?php

namespace App\Livewire;

use App\Services\TagService;
use App\Support\UploadLimits;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The browser-side upload page (M3). All the work happens in resources/js/Images/UploadPage.js. */
#[Layout('layouts.app')]
class UploadImages extends Component
{
    /**
     * Every limit the page applies before sending, taken from where the server keeps it, so the browser never has its
     * own copy that could drift (a lowered server limit would otherwise make every upload fail with a 422).
     * The endpoint checks all of them again.
     */
    public static function pageLimits(): array
    {
        return [
            'originalMaxBytes' => UploadLimits::ORIGINAL_MAX_BYTES,
            'originalMimeTypes' => UploadLimits::ORIGINAL_MIME_TYPES,
            'scaledLongSidePx' => UploadLimits::SCALED_LONG_SIDE_PX,
            'scaledShortSidePx' => UploadLimits::SCALED_SHORT_SIDE_PX,
            'thumbnailMaxSidePx' => UploadLimits::THUMBNAIL_MAX_SIDE_PX,
            'tagMinChars' => TagService::MIN_NAME_LENGTH_CHARS,
            'tagMaxChars' => TagService::MAX_NAME_LENGTH_CHARS,
            'dupPercentMin' => UploadLimits::DUP_PERCENT_MIN,
            'dupPercentMax' => UploadLimits::DUP_PERCENT_MAX,
            'dupPercentDefault' => UploadLimits::DUP_PERCENT_DEFAULT,
        ];
    }

    public function render()
    {
        return view('livewire.upload-images', [
            'budgetPoints' => config('upload.budget_points'),
            'limits' => self::pageLimits(),
        ]);
    }
}
