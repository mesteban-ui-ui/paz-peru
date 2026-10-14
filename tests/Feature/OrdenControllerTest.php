<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const TABLA_ORDEN_TEST = 'am_caja_proyecto_test_orden';

beforeEach(function () {
    Schema::dropIfExists(TABLA_ORDEN_TEST);

    Schema::create(TABLA_ORDEN_TEST, function (Blueprint $table) {
        $table->id();
        $table->integer('orden')->default(0);
        $table->date('fecha')->nullable();
        $table->decimal('ingresos', 16, 2)->default(0);
        $table->decimal('egresos', 16, 2)->default(0);
        $table->decimal('saldo', 16, 2)->default(0);
        $table->timestamps();
    });

    DB::table(TABLA_ORDEN_TEST)->insert([
        [
            'orden' => 1, 'fecha' => '2026-01-01',
            'ingresos' => 100, 'egresos' => 0, 'saldo' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'orden' => 2, 'fecha' => '2026-01-02',
            'ingresos' => 50, 'egresos' => 0, 'saldo' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'orden' => 3, 'fecha' => '2026-01-03',
            'ingresos' => 0, 'egresos' => 30, 'saldo' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ],
    ]);
});

afterEach(function () {
    Schema::dropIfExists(TABLA_ORDEN_TEST);
});

it('sube un registro sin cambiar los ids y recalcula los saldos', function () {
    $tabla = TABLA_ORDEN_TEST;

    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $filasAntes = DB::table($tabla)->orderBy('orden')->get();
    $idsAntes = DB::table($tabla)->orderBy('id')->pluck('id')->all();

    $idFila1 = $filasAntes[0]->id; // ingresos = 100
    $idFila2 = $filasAntes[1]->id; // ingresos = 50  (la que sube)
    $idFila3 = $filasAntes[2]->id; // egresos  = 30

    $ordenAntesFila2 = (int) $filasAntes[1]->orden;

    $response = $this->post("/orden/{$tabla}/subir/{$idFila2}");

    $response->assertOk()->assertJson(['ok' => true]);

    // 5) Los id de las 3 filas NO cambiaron.
    $idsDespues = DB::table($tabla)->orderBy('id')->pluck('id')->all();
    expect($idsDespues)->toBe($idsAntes);

    // 6) El orden de la fila que subió es menor que antes.
    $ordenDespuesFila2 = (int) DB::table($tabla)->where('id', $idFila2)->value('orden');
    expect($ordenDespuesFila2)->toBeLessThan($ordenAntesFila2)
        ->and($ordenDespuesFila2)->toBe(1);

    // Además, se intercambió con la que estaba justo encima.
    expect((int) DB::table($tabla)->where('id', $idFila1)->value('orden'))->toBe(2);

    // 7) Saldos acumulados correctos tras el movimiento.
    //    Nuevo orden: fila2 (50) -> fila1 (100) -> fila3 (-30)
    //    => 50, 150, 120
    $saldos = DB::table($tabla)->pluck('saldo', 'id');

    expect((float) $saldos[$idFila2])->toBe(50.0)
        ->and((float) $saldos[$idFila1])->toBe(150.0)
        ->and((float) $saldos[$idFila3])->toBe(120.0);
});
