<?php

use App\Enums\UserRole;
use App\Models\Proyecto;
use App\Models\User;

function proyectoPro(): Proyecto
{
    return Proyecto::create([
        'nombre' => 'Proyecto '.uniqid(),
        'estado' => 'En Proceso',
        'descripcion' => 'Proyecto de prueba',
        'fecha_inicio' => now()->toDateString(),
    ]);
}

test('un miembro no puede cambiar el estado de un proyecto', function () {
    $proyecto = proyectoPro();

    $this->actingAs(User::factory()->create(['role' => UserRole::Miembro]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado'])
        ->assertForbidden();

    expect($proyecto->fresh()->estado)->toBe('En Proceso');
});

test('un usuario del equipo no puede cambiar el estado de un proyecto', function () {
    $proyecto = proyectoPro();

    $this->actingAs(User::factory()->create(['role' => UserRole::Equipo]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado'])
        ->assertForbidden();

    expect($proyecto->fresh()->estado)->toBe('En Proceso');
});

test('un usuario sin sesión es redirigido al login', function () {
    $proyecto = proyectoPro();

    $this->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado'])
        ->assertStatus(401);

    $this->patch("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado'])
        ->assertRedirect(route('login'));
});

test('el admin puede cambiar el estado de un proyecto', function () {
    $proyecto = proyectoPro();

    $response = $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado']);

    $response->assertOk()->assertJsonPath('proyecto.estado', 'Pausado');

    expect($proyecto->fresh()->estado)->toBe('Pausado');
});

test('al marcar el proyecto como terminado se registra la fecha de fin', function () {
    $proyecto = proyectoPro();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Terminado'])
        ->assertOk();

    $proyecto->refresh();

    expect($proyecto->estado)->toBe('Terminado');
    expect($proyecto->fecha_fin)->not->toBeNull();
});

test('no se pisa una fecha de fin ya registrada', function () {
    $proyecto = proyectoPro();
    $proyecto->fecha_fin = '2020-01-15';
    $proyecto->save();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Terminado'])
        ->assertOk();

    expect((string) $proyecto->fresh()->fecha_fin)->toBe('2020-01-15');
});

test('al volver a En Proceso se borra la fecha de fin', function () {
    $proyecto = proyectoPro();
    $proyecto->estado = 'Terminado';
    $proyecto->fecha_fin = '2020-01-15';
    $proyecto->save();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'En Proceso'])
        ->assertOk();

    $proyecto->refresh();

    expect($proyecto->estado)->toBe('En Proceso');
    expect($proyecto->fecha_fin)->toBeNull();
});

test('al cambiar a Pausado tambien se borra la fecha de fin de un proyecto terminado', function () {
    $proyecto = proyectoPro();
    $proyecto->estado = 'Terminado';
    $proyecto->fecha_fin = '2020-01-15';
    $proyecto->save();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Pausado'])
        ->assertOk();

    expect($proyecto->fresh()->fecha_fin)->toBeNull();
});

test('un estado invalido es rechazado', function () {
    $proyecto = proyectoPro();

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Finalizado'])
        ->assertStatus(422);

    expect($proyecto->fresh()->estado)->toBe('En Proceso');
});

test('el cambio de estado queda registrado en la bitacora', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $proyecto = proyectoPro();

    $this->actingAs($admin)
        ->patchJson("/proyectos/{$proyecto->id}/estado", ['estado' => 'Terminado'])
        ->assertOk();

    $log = \App\Models\ActivityLog::where('model', 'proyectos')
        ->where('model_id', $proyecto->id)
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull();
    expect($log->changes['old']['estado'])->toBe('En Proceso');
    expect($log->changes['new']['estado'])->toBe('Terminado');
});
