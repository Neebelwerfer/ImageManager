<?php

use App\Http\Controllers\ImageUploadController;
use App\Http\Controllers\UploadController;
use App\Livewire\Upload;
use App\Livewire\UploadImages;
use App\Livewire\Upload\ProcessMultiple;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    // M3: the browser-side upload page. The old Upload component is removed in T3.7.
    Route::get('upload', UploadImages::class)
        ->name('upload');

    Route::get('upload/{ulid}', ProcessMultiple::class)
        ->name('upload.multiple');

    Route::post('media/upload', [UploadController::class, 'uploadImages'])
        ->name('media.upload');

    Route::post('media/upload/start',  [UploadController::class, 'uploadStart'])
        ->name('media.upload.start');

    // M3: one browser-made image per request. The routes above are the old pipeline, removed in T3.7.
    Route::post('upload/image', [ImageUploadController::class, 'store'])
        ->name('upload.image.store');

    Route::post('media/upload/cancel',  [UploadController::class, 'uploadCancel'])
        ->name('media.upload.cancel');

    Route::post('media/upload/complete',  [UploadController::class, 'uploadComplete'])
        ->name('media.upload.complete');
});
