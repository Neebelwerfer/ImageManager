<?php

namespace App\Providers;

use App\Services\AlbumService;
use App\Services\CategoryService;
use App\Services\ImageService;
use App\Services\TagService;
use Illuminate\Support\ServiceProvider;

class ImageProvider extends ServiceProvider
{
    /** One shared instance each per request; the container builds them from their constructors. */
    public $singletons = [
        AlbumService::class,
        CategoryService::class,
        TagService::class,
        ImageService::class,
    ];
}
