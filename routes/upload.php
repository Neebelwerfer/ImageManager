<?php

use App\Http\Controllers\ImageUploadController;
use App\Livewire\UploadImages;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    // M3: the browser-side upload page, and the endpoint it sends one image to per request.
    Route::get('upload', UploadImages::class)
        ->name('upload');

    Route::post('upload/image', [ImageUploadController::class, 'store'])
        ->name('upload.image.store');
});
