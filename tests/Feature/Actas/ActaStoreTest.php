<?php

use App\Models\Acta;
use App\Models\Proyecto;
use App\Models\User;

function proyectoActaTest(string $nombre = 'Proyecto Actas Test'): Proyecto
{
    return Proyecto::create([
        'nombre'       => $nombre,
        'fecha_inicio' => '2026-01-01',
    ]);
}

function payloadActaTest(array $sobrescribir = []): array
{
    return array_merge([
        'fecha'    => '2026-10-15',
        'hora'     => '14:30',
        'nombre'   => 'Juan Pérez',
        'dni'      => '12345678',
        'lugar'    => 'Huánuco',
        'distrito' => 'Amarilis',
        'tipo_uso' => 'comunidad',
        'items'    => [
            ['producto' => 'Kit familiar', 'um' => 'und', 'cantidad' => 2],
        ],
    ], $sobrescribir);
}

it('asigna el número de acta correcto al guardar', function () {
    $proyecto = proyectoActaTest();
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $respuesta = $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest());

    $respuesta->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('n_acta', 'AE - 1 - '.date('Y'));

    $this->assertDatabaseHas('actas', [
        'proyecto_id' => $proyecto->id,
        'n_acta'      => 'AE - 1 - '.date('Y'),
        'numero'      => 1,
        'dni'         => '12345678',
    ]);
});

it('asigna números consecutivos a dos actas seguidas del mismo proyecto', function () {
    $proyecto = proyectoActaTest();
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest())
        ->assertCreated()
        ->assertJsonPath('n_acta', 'AE - 1 - '.date('Y'));

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest())
        ->assertCreated()
        ->assertJsonPath('n_acta', 'AE - 2 - '.date('Y'));

    $this->assertSame(2, Acta::where('proyecto_id', $proyecto->id)->count());
});

it('rechaza un ítem con cantidad cero', function () {
    $proyecto = proyectoActaTest();
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $respuesta = $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest([
        'items' => [
            ['producto' => 'Kit familiar', 'um' => 'und', 'cantidad' => 0],
        ],
    ]));

    $respuesta->assertStatus(422)
        ->assertJsonValidationErrors('items.0.cantidad');

    $this->assertDatabaseCount('actas', 0);
});

it('devuelve 404 al imprimir el acta de otro proyecto', function () {
    $proyectoA = proyectoActaTest('Proyecto A');
    $proyectoB = proyectoActaTest('Proyecto B');
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $idActa = $this->postJson("/proyectos/{$proyectoA->id}/actas", payloadActaTest())
        ->assertCreated()
        ->json('id');

    $this->getJson("/proyectos/{$proyectoB->id}/actas/{$idActa}/imprimir")
        ->assertNotFound();

    $this->getJson("/proyectos/{$proyectoA->id}/actas/{$idActa}/imprimir")
        ->assertOk();
});
