<?php

namespace Tests\Feature\Contabilidad;

use App\Models\CuentaGeneral;
use App\Models\Movimiento;
use App\Models\Subcuenta;
use App\Services\SaldosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaldosServiceTest extends TestCase
{
    use RefreshDatabase;

    /** Cuenta sin movimientos: el saldo es el saldo inicial. */
    public function test_cuenta_sin_movimientos_devuelve_saldo_inicial(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta sin movimientos',
            'saldo_inicial' => 500,
        ]);

        $saldo = SaldosService::obtenerSaldoActualCuenta($cuenta->id);

        $this->assertEquals(500.0, $saldo);
    }

    /** El orden contable oficial es numero ASC, luego id ASC (no la fecha, no el id de creación). */
    public function test_movimientos_con_mismo_numero_respetan_el_orden_por_id(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta de prueba',
            'saldo_inicial' => 0,
        ]);

        // Mismo "numero" en los tres: el orden real depende del id (orden de inserción).
        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-01-05', // fecha "fuera de orden" a propósito
            'deudor' => 100,
            'acreedor' => 0,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-01-01',
            'deudor' => 0,
            'acreedor' => 30,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-01-10',
            'deudor' => 50,
            'acreedor' => 0,
        ]);

        // 0 + 100 - 30 + 50 = 120, sin importar el orden de las fechas.
        $saldo = SaldosService::obtenerSaldoActualCuenta($cuenta->id);
        $this->assertEquals(120.0, $saldo);

        SaldosService::recalcularCuenta($cuenta->id);

        $saldos = Movimiento::where('cuenta_general_id', $cuenta->id)
            ->orderBy('numero')
            ->orderBy('id')
            ->pluck('saldo')
            ->map(fn ($v) => (float) $v)
            ->all();

        // Acumulado fila a fila, en el orden numero+id: 100, 70, 120
        $this->assertEquals([100.0, 70.0, 120.0], $saldos);
    }

    /** Recalcular dos veces seguidas debe dar exactamente el mismo resultado. */
    public function test_recalcular_dos_veces_es_idempotente(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta idempotente',
            'saldo_inicial' => 1000,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-02-01',
            'deudor' => 250.55,
            'acreedor' => 0,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 2,
            'fecha_operacion' => '2026-02-02',
            'deudor' => 0,
            'acreedor' => 80.30,
        ]);

        $primeraVez = SaldosService::recalcularCuenta($cuenta->id);
        $segundaVez = SaldosService::recalcularCuenta($cuenta->id);

        $this->assertEquals($primeraVez, $segundaVez);
        $this->assertEquals(1170.25, $segundaVez);
    }

    /**
     * El fondo (subcuenta) toma su historial del propio libro contable:
     * los asientos de `movimientos` que llevan su `subcuenta_id`.
     * Al recalcular la cuenta general, cada fondo afectado se recalcula UNA sola vez
     * y queda con el saldo correcto.
     */
    public function test_recalcular_cuenta_actualiza_saldo_de_subcuenta(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta con fondo',
            'saldo_inicial' => 0,
        ]);

        $fondo = Subcuenta::create([
            'cuenta_id' => $cuenta->id,
            'nombre' => 'Fondo de viáticos',
            'saldo_inicial' => 200,
        ]);

        // El movimiento en la cuenta general que queda ligado al fondo.
        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-03-01',
            'deudor' => 100,
            'acreedor' => 0,
            'subcuenta_id' => $fondo->id,
        ]);

        SaldosService::recalcularCuenta($cuenta->id);

        // 200 inicial + 100 deudor = 300
        $this->assertEquals(300.0, (float) $fondo->fresh()->saldo_actual);
    }

    /**
     * El saldo inicial del fondo es un dato de apertura, NO un asiento:
     * no puede duplicarse por aparecer dos veces (una como `saldo_inicial`
     * y otra como movimiento).
     */
    public function test_el_saldo_inicial_del_fondo_no_se_duplica(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta sin asientos',
            'saldo_inicial' => 0,
        ]);

        $fondo = Subcuenta::create([
            'cuenta_id' => $cuenta->id,
            'nombre' => 'Fondo con saldo inicial',
            'saldo_inicial' => 1000,
        ]);

        $this->assertEquals(1000.0, SaldosService::obtenerSaldoActualSubcuenta($fondo->id));

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-03-01',
            'deudor' => 0,
            'acreedor' => 250,
            'subcuenta_id' => $fondo->id,
        ]);

        // 1000 - 250 = 750 (y no 750 - 1000 por el doble conteo)
        $this->assertEquals(750.0, SaldosService::obtenerSaldoActualSubcuenta($fondo->id));

        SaldosService::recalcularSubcuenta($fondo->id);

        $this->assertEquals(750.0, (float) $fondo->fresh()->saldo_actual);
    }

    /**
     * El lote usa la misma fórmula que el saldo individual.
     */
    public function test_el_lote_devuelve_los_mismos_saldos_que_el_calculo_individual(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta para lote',
            'saldo_inicial' => 0,
        ]);

        $fondoA = Subcuenta::create([
            'cuenta_id' => $cuenta->id,
            'nombre' => 'Fondo A',
            'saldo_inicial' => 500,
        ]);

        $fondoB = Subcuenta::create([
            'cuenta_id' => $cuenta->id,
            'nombre' => 'Fondo B',
            'saldo_inicial' => 0,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-03-01',
            'deudor' => 120.55,
            'acreedor' => 0,
            'subcuenta_id' => $fondoA->id,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 2,
            'fecha_operacion' => '2026-03-02',
            'deudor' => 0,
            'acreedor' => 30.25,
            'subcuenta_id' => $fondoB->id,
        ]);

        $lote = SaldosService::obtenerSaldosSubcuentasPorLote([$fondoA->id, $fondoB->id]);

        $this->assertEquals(
            SaldosService::obtenerSaldoActualSubcuenta($fondoA->id),
            $lote[$fondoA->id]
        );
        $this->assertEquals(
            SaldosService::obtenerSaldoActualSubcuenta($fondoB->id),
            $lote[$fondoB->id]
        );
        $this->assertEquals(620.55, $lote[$fondoA->id]);
        $this->assertEquals(-30.25, $lote[$fondoB->id]);
    }
}
