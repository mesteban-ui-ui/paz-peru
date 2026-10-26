<?php

use App\Models\Proyecto;
use App\Models\User;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Support\Facades\DB;

function proyectoSalidaTest(string $nombre = 'Proyecto Salidas Test'): Proyecto
{
    return Proyecto::create([
        'nombre'       => $nombre,
        'fecha_inicio' => '2026-01-01',
    ]);
}

it('guarda la salida y aparece en el listado unificado de actas', function () {
    $proyecto = proyectoSalidaTest();
    ProyectoTablasService::ensure($proyecto);

    $suffix = $proyecto->tablaSuffix();
    $tablaInventario = 'inventario_proyecto_'.$suffix;
    $tablaSalidas = 'salidas_proyecto_'.$suffix;

    DB::table($tablaInventario)->insert([
        'codigo'         => 'P001',
        'fecha'          => '2026-10-15',
        'descripcion'    => 'Kit familiar',
        'categoria'      => 'Kits',
        'unidad_medida'  => 'und',
        'entradas'       => 10,
        'salidas'        => 0,
        'stock'          => 10,
        'precio'         => 0,
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);

    $this->actingAs(User::factory()->create(['role' => 'equipo']));

    $respuesta = $this->postJson("/proyectos/{$proyecto->id}/salidas", [
        'items' => [
            [
                'n_acta'           => 'AE - 1 - 2026',
                'nombre_encargado' => 'Encargado',
                'nombre'           => 'Juan Pérez',
                'lugar'            => 'Huánuco',
                'distrito'         => 'Amarilis',
                'fecha'            => '2026-10-15',
                'hora'             => '14:30',
                'dni'              => '12345678',
                'tipo_uso'         => 'comunidad',
                'producto_code'    => 'P001',
                'producto'         => 'Kit familiar',
                'producto_label'   => 'Kit familiar',
                'um'               => 'und',
                'cantidad'         => 2,
            ],
        ],
    ]);

    $respuesta->assertOk()->assertJsonPath('success', true);

    $salida = DB::table($tablaSalidas)->first();

    expect($salida)->not->toBeNull()
        ->and($salida->n_acta)->toBe('AE - 1 - 2026')
        ->and(substr((string) $salida->hora, 0, 5))->toBe('14:30')
        ->and($salida->dni)->toBe('12345678')
        ->and($salida->tipo_uso)->toBe('comunidad');

    // El acta se guarda como snapshot documental de la salida.
    $this->assertDatabaseCount('actas', 1);
    $this->assertDatabaseHas('actas', [
        'proyecto_id' => $proyecto->id,
        'n_acta'      => 'AE - 1 - 2026',
        'salida_id'   => $salida->salida_id,
        'estado'      => 'emitida',
    ]);

    $stock = DB::table($tablaInventario)->where('codigo', 'P001')->value('stock');
    expect((int) $stock)->toBe(8);

    $this->getJson("/proyectos/{$proyecto->id}/actas")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('actas.0.n_acta', 'AE - 1 - 2026')
        ->assertJsonPath('actas.0.source', 'salida')
        ->assertJsonPath('actas.0.dni', '12345678')
        ->assertJsonPath('actas.0.tipo_uso', 'comunidad')
        ->assertJsonPath('actas.0.items.0.producto', 'Kit familiar');
});

it('mantiene sincronizado el snapshot del acta al editar la salida', function () {
    $proyecto = proyectoSalidaTest('Proyecto Salidas Edicion');
    ProyectoTablasService::ensure($proyecto);

    $suffix = $proyecto->tablaSuffix();
    $tablaInventario = 'inventario_proyecto_'.$suffix;
    $tablaSalidas = 'salidas_proyecto_'.$suffix;

    DB::table($tablaInventario)->insert([
        'codigo'         => 'P001',
        'fecha'          => '2026-10-15',
        'descripcion'    => 'Kit familiar',
        'categoria'      => 'Kits',
        'unidad_medida'  => 'und',
        'entradas'       => 10,
        'salidas'        => 0,
        'stock'          => 10,
        'precio'         => 0,
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);

    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $this->postJson("/proyectos/{$proyecto->id}/salidas", [
        'items' => [[
            'n_acta'           => 'AE - 1 - 2026',
            'nombre_encargado' => 'Encargado',
            'nombre'           => 'Juan Pérez',
            'lugar'            => 'Huánuco',
            'distrito'         => 'Amarilis',
            'fecha'            => '2026-10-15',
            'hora'             => '14:30',
            'dni'              => '12345678',
            'tipo_uso'         => 'comunidad',
            'producto_code'    => 'P001',
            'producto'         => 'Kit familiar',
            'producto_label'   => 'Kit familiar',
            'um'               => 'und',
            'cantidad'         => 2,
        ]],
    ])->assertOk();

    $salida = DB::table($tablaSalidas)->first();

    $this->putJson("/proyectos/{$proyecto->id}/salidas/{$salida->id}", [
        'n_acta'         => 'AE - 1 - 2026',
        'nombre'         => 'Juan Pérez Actualizado',
        'lugar'          => 'Huánuco',
        'distrito'       => 'Amarilis',
        'fecha'          => '2026-10-15',
        'hora'           => '15:00',
        'dni'            => '12345678',
        'tipo_uso'       => 'comunidad',
        'producto_code'  => 'P001',
        'producto'       => 'Kit familiar',
        'producto_label' => 'Kit familiar',
        'um'             => 'und',
        'cantidad'       => 3,
    ])->assertOk();

    $this->assertDatabaseHas('salidas', [
        'id' => $salida->salida_id,
        'nombre' => 'Juan Pérez Actualizado',
    ]);

    $acta = DB::table('actas')->where('salida_id', $salida->salida_id)->where('estado', 'emitida')->first();
    expect($acta)->not->toBeNull()
        ->and($acta->nombre)->toBe('Juan Pérez Actualizado');

    $this->assertDatabaseHas('acta_items', [
        'acta_id' => $acta->id,
        'cantidad' => 3,
    ]);
});
