<?php

use App\Enums\UserRole;
use App\Models\Proyecto;
use App\Models\User;

function proyectoDescripcion(): Proyecto
{
    return Proyecto::create([
        'nombre' => 'Proyecto '.uniqid(),
        'estado' => 'En Proceso',
        'descripcion' => 'Descripción inicial',
        'fecha_inicio' => now()->toDateString(),
    ]);
}

test('un miembro no puede cambiar la descripción', function () {
    $proyecto = proyectoDescripcion();

    $this->actingAs(User::factory()->create(['role' => UserRole::Miembro]))
        ->patchJson("/proyectos/{$proyecto->id}/descripcion", ['descripcion' => 'Otra'])
        ->assertForbidden();

    expect($proyecto->fresh()->descripcion)->toBe('Descripción inicial');
});

test('un usuario del equipo no puede cambiar la descripción', function () {
    $proyecto = proyectoDescripcion();

    $this->actingAs(User::factory()->create(['role' => UserRole::Equipo]))
        ->patchJson("/proyectos/{$proyecto->id}/descripcion", ['descripcion' => 'Otra'])
        ->assertForbidden();

    expect($proyecto->fresh()->descripcion)->toBe('Descripción inicial');
});

test('el admin puede actualizar la descripción', function () {
    $proyecto = proyectoDescripcion();

    $response = $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/descripcion", ['descripcion' => 'Nueva descripción completa']);

    $response->assertOk()->assertJsonPath('proyecto.descripcion', 'Nueva descripción completa');

    expect($proyecto->fresh()->descripcion)->toBe('Nueva descripción completa');
});

test('una descripción vacía se guarda como null', function () {
    $proyecto = proyectoDescripcion();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/descripcion", ['descripcion' => '   '])
        ->assertOk();

    expect($proyecto->fresh()->descripcion)->toBeNull();
});

test('el cambio de descripción queda registrado en la bitacora', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $proyecto = proyectoDescripcion();

    $this->actingAs($admin)
        ->patchJson("/proyectos/{$proyecto->id}/descripcion", ['descripcion' => 'Texto nuevo'])
        ->assertOk();

    $log = \App\Models\ActivityLog::where('model', 'proyectos')
        ->where('model_id', $proyecto->id)
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull();
    expect($log->changes['old']['descripcion'])->toBe('Descripción inicial');
    expect($log->changes['new']['descripcion'])->toBe('Texto nuevo');
});
