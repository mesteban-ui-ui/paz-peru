<?php

use App\Models\Acta;
use App\Models\Proyecto;
use App\Models\Salida;
use App\Models\User;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Support\Facades\DB;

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

function insertarSalidaActaTest(Proyecto $proyecto, string $nActa = 'AE - 2 - 2026'): int
{
    ProyectoTablasService::ensure($proyecto);
    $tabla = 'salidas_proyecto_'.$proyecto->tablaSuffix();

    $salida = Salida::create([
        'proyecto_id'      => $proyecto->id,
        'n_acta'           => $nActa,
        'nombre_encargado' => 'Encargado',
        'nombre'           => 'Juan Pérez',
        'nombres'          => 'Juan',
        'apellidos'        => 'Pérez',
        'dni'              => '12345678',
        'lugar'            => 'Huánuco',
        'distrito'         => 'Amarilis',
        'fecha'            => '2026-10-15',
        'hora'             => '14:30',
        'tipo_uso'         => 'comunidad',
        'estado'           => 'pendiente',
    ]);

    DB::table($tabla)->insert([
        'salida_id'        => $salida->id,
        'n_acta'           => $nActa,
        'nombre_encargado' => 'Encargado',
        'nombre'           => 'Juan Pérez',
        'nombres'          => 'Juan',
        'apellidos'        => 'Pérez',
        'dni'              => '12345678',
        'lugar'            => 'Huánuco',
        'distrito'         => 'Amarilis',
        'fecha'            => '2026-10-15',
        'hora'             => '14:30',
        'tipo_uso'         => 'comunidad',
        'producto_code'    => 'P001',
        'producto'         => 'Kit familiar',
        'producto_label'   => 'Kit familiar',
        'um'               => 'und',
        'cantidad'         => 2,
        'estado'           => 'aceptado',
        'created_at'       => '2026-10-19 15:23:13',
        'updated_at'       => '2026-10-19 15:23:13',
    ]);

    return $salida->id;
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

it('vincula un acta histórica con una salida del mismo proyecto', function () {
    $proyecto = proyectoActaTest();
    $salidaId = insertarSalidaActaTest($proyecto);
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest(['salida_id' => $salidaId]))
        ->assertCreated();

    $this->assertDatabaseHas('actas', [
        'proyecto_id' => $proyecto->id,
        'salida_id'   => $salidaId,
    ]);

    $this->getJson("/proyectos/{$proyecto->id}/actas")
        ->assertOk()
        ->assertJsonFragment([
            'source'        => 'salida',
            'salida_id'     => $salidaId,
            'salida_n_acta' => 'AE - 2 - 2026',
        ]);
});

it('rechaza una salida inexistente o ya vinculada', function () {
    $proyecto = proyectoActaTest('Proyecto A');
    $salidaPropia = insertarSalidaActaTest($proyecto);
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest(['salida_id' => 999999]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('salida_id');

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest(['salida_id' => $salidaPropia]))
        ->assertCreated();

    $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest(['salida_id' => $salidaPropia]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('salida_id');
});

it('desvincula un acta sin eliminarla', function () {
    $proyecto = proyectoActaTest();
    $salidaId = insertarSalidaActaTest($proyecto);
    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $actaId = $this->postJson("/proyectos/{$proyecto->id}/actas", payloadActaTest(['salida_id' => $salidaId]))
        ->assertCreated()
        ->json('id');

    $this->patchJson("/proyectos/{$proyecto->id}/actas/{$actaId}/desvincular")
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseHas('actas', [
        'id' => $actaId,
        'salida_id' => null,
        'vinculo_origen' => 'desvinculado',
    ]);

    $this->assertDatabaseCount('actas', 1);

    $this->patchJson("/proyectos/{$proyecto->id}/actas/{$actaId}/desvincular")
        ->assertStatus(422);
});
