<?php

use App\Http\Controllers\ImageController;
use App\Http\Controllers\ImageGridController;
use App\Livewire\Collection;
use App\Livewire\Collection\Albums as CollectionAlbums;
use App\Livewire\Collection\Categories as CollectionCategories;
use App\Livewire\Collection\Deleted as CollectionDeleted;
use App\Livewire\Collection\Images;
use App\Livewire\Collection\Show\Collection as ShowCollection;
use App\Livewire\ImageShow;
use App\Livewire\Manage;
use App\Livewire\Manage\Albums;
use App\Livewire\Manage\Categories;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('manage', Manage::class)
        ->name('manage');

    Route::get('manage/categories', Categories::class)
        ->name('manage.categories');

    Route::get('manage/albums', Albums::class)
        ->name('manage.albums');

    Route::get('images/{image}', [ImageController::class, 'getImage']);
    Route::get('thumbnail/{thumbnail}', [ImageController::class, 'getThumbnail']);
    Route::get('grid/list', [ImageGridController::class, 'list'])->name('grid.list');
    Route::get('grid/cards', [ImageGridController::class, 'cards'])->name('grid.cards');
    Route::get('deleted-thumbnail/{uuid}', [ImageController::class, 'getDeletedThumbnail'])
        ->name('deleted.thumbnail');

    Route::get('collection/images/{imageUuid}', ImageShow::class)
        ->name('image.show');

    Route::get('collection/images', Images::class)
        ->name('collection');

    Route::get('collection/categories', CollectionCategories::class)
        ->name('collection.category');

    Route::get('collection/albums', CollectionAlbums::class)
        ->name('collection.album');

    // Before the catch-all below, or "deleted" would be read as a collection type.
    Route::get('collection/deleted', CollectionDeleted::class)
        ->name('collection.deleted');

    Route::get('collection/{collectionType}/{collectionID?}', ShowCollection::class)
        ->name('collection.type.show');
});
