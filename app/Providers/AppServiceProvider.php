<?php

namespace App\Providers;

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
        // Si la extensión Redis no está instalada (ej. PHP en local sin php-redis),
        // usar file/sync para que la app funcione sin Redis.
        if (! extension_loaded('redis')) {
            if (config('cache.default') === 'redis') {
                config(['cache.default' => 'file']);
            }
            if (config('session.driver') === 'redis') {
                config(['session.driver' => 'file']);
            }
            if (config('queue.default') === 'redis') {
                config(['queue.default' => 'sync']);
            }
        }
    }
}
