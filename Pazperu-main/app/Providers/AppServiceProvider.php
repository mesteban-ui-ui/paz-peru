<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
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
        Vite::prefetch(concurrency: 3);

        // SEGURIDAD: cualquier ruta con {tabla} (p. ej. /orden/{tabla}/subir/{id})
        // solo acepta tablas de Caja/Banco de un proyecto. Sin esto, la URL podía
        // apuntar a cualquier tabla existente (users, sessions, movimientos...).
        Route::pattern('tabla', 'am_(?:caja|banco)_proyecto_[a-z0-9_]+');
    }
}
