<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Livewire updates do not pass the page's route middleware: an admin who lost the right keeps no admin actions.
        Livewire::addPersistentMiddleware([EnsureUserIsAdmin::class]);
    }
}
