<?php

use App\Http\Controllers\Actas\ActaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Actas (crear, listar e imprimir): SOLO usuarios autenticados
|--------------------------------------------------------------------------
| Se carga desde routes/web.php con:  require __DIR__ . '/actas.php';
*/
Route::middleware('auth')->group(function () {
    // "proximo" va antes de {acta} para que no lo confunda con un id.
    Route::get('/proyectos/{proyecto}/actas/proximo', [ActaController::class, 'proximo'])
        ->whereNumber('proyecto')
        ->name('proyectos.actas.proximo');

    Route::get('/proyectos/{proyecto}/actas', [ActaController::class, 'index'])
        ->whereNumber('proyecto')
        ->name('proyectos.actas.index');

    Route::get('/proyectos/{proyecto}/actas/panel', [ActaController::class, 'panel'])
        ->whereNumber('proyecto')
        ->name('proyectos.actas.panel');

    Route::post('/proyectos/{proyecto}/actas', [ActaController::class, 'store'])
        ->whereNumber('proyecto')
        ->name('proyectos.actas.store');

    Route::patch('/proyectos/{proyecto}/actas/{acta}/desvincular', [ActaController::class, 'desvincular'])
        ->whereNumber(['proyecto', 'acta'])
        ->name('proyectos.actas.desvincular');

    Route::get('/proyectos/{proyecto}/actas/{acta}/imprimir', [ActaController::class, 'imprimir'])
        ->whereNumber(['proyecto', 'acta'])
        ->name('proyectos.actas.imprimir');
});
