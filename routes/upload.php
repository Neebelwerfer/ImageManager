<?php

use App\Http\Controllers\ImageUploadController;
use App\Http\Controllers\UploadController;
use App\Livewire\Upload;
use App\Livewire\UploadImages;
use App\Livewire\Upload\ProcessMultiple;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('upload', Upload::class)
        ->name('upload');

    // M3 page. Replaces `upload` in T3.6. Must stay above upload/{ulid}, which would match "new".
    Route::get('upload/new', UploadImages::class)
        ->name('upload.browser');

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
