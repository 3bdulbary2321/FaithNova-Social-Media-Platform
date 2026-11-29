<?php

namespace App\Providers;

use App\Observers\NotificationObserver;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\ServiceProvider;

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
        DatabaseNotification::observe(NotificationObserver::class);

        // `composer run dev` also starts the WebSocket server that pushes live updates to both apps.
        DevCommands::artisan('reverb:start', 'reverb');
    }
}
