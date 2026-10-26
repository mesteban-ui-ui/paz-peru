<?php

namespace Tests\Feature\Contabilidad;

use App\Enums\UserRole;
use App\Models\CuentaGeneral;
use App\Models\Movimiento;
use App\Models\Subcuenta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El saldo que muestra el listado de fondos (/cuentas/{id}/fondos) tiene que
 * ser EXACTAMENTE el mismo que muestra el detalle del fondo (/fondos/{id}/detalle).
 *
 * Antes ambos se calculaban por caminos distintos (el listado con el espejo
 * `subcuentas_movimientos` + `saldo_inicial`, el detalle con el libro `movimientos`),
 * por lo que discrepaban.
 */
class FondosSaldoTest extends TestCase
{
    use RefreshDatabase;

    private function cuentaConFondo(): array
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta de fondos',
            'saldo_inicial' => 0,
        ]);

        $fondo = Subcuenta::create([
            'cuenta_id' => $cuenta->id,
            'nombre' => 'Fondo de prueba',
            'saldo_inicial' => 1000,
            'saldo_actual' => 1000,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-03-01',
            'descripcion' => 'Ingreso al fondo',
            'deudor' => 250.75,
            'acreedor' => 0,
            'subcuenta_id' => $fondo->id,
        ]);

        Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 2,
            'fecha_operacion' => '2026-03-02',
            'descripcion' => 'Salida del fondo',
            'deudor' => 0,
            'acreedor' => 120.25,
            'subcuenta_id' => $fondo->id,
        ]);

        return [$cuenta, $fondo];
    }

    public function test_el_saldo_del_listado_coincide_con_el_del_detalle(): void
    {
        [$cuenta, $fondo] = $this->cuentaConFondo();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $listado = $this->actingAs($admin)
            ->get("/cuentas/{$cuenta->id}/fondos")
            ->assertOk()
            ->viewData('page')['props'];

        $detalle = $this->actingAs($admin)
            ->get("/fondos/{$fondo->id}/detalle")
            ->assertOk()
            ->viewData('page')['props'];

        $saldoListado = null;
        foreach ($listado['fondos'] as $item) {
            if ($item['id'] == $fondo->id) {
                $saldoListado = (float) $item['saldo_actual'];
            }
        }

        $saldoDetalle = (float) $detalle['subcuenta']['saldo_actual'];

        // 1000 + 250.75 - 120.25 = 1130.50
        $this->assertEquals(1130.50, $saldoListado);
        $this->assertEquals(1130.50, $saldoDetalle);
        $this->assertEquals($saldoDetalle, $saldoListado);
    }

    public function test_el_detalle_expone_el_saldo_actual_y_los_movimientos_del_libro(): void
    {
        [$cuenta, $fondo] = $this->cuentaConFondo();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $props = $this->actingAs($admin)
            ->get("/fondos/{$fondo->id}/detalle")
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertEquals(1130.50, (float) $props['subcuenta']['saldo_actual']);
        $this->assertCount(2, $props['movimientos']);

        // Orden contable: numero ASC, luego id ASC
        $this->assertEquals(1, $props['movimientos'][0]['numero']);
        $this->assertEquals(2, $props['movimientos'][1]['numero']);
    }

    public function test_el_listado_expone_el_conteo_de_movimientos_y_la_ultima_actividad(): void
    {
        [$cuenta, $fondo] = $this->cuentaConFondo();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $props = $this->actingAs($admin)
            ->get("/cuentas/{$cuenta->id}/fondos")
            ->assertOk()
            ->viewData('page')['props'];

        $item = null;
        foreach ($props['fondos'] as $fila) {
            if ($fila['id'] == $fondo->id) {
                $item = $fila;
            }
        }

        $this->assertNotNull($item);
        $this->assertEquals(2, (int) $item['movimientos_count']);
        $this->assertEquals('2026-03-02', $item['ultima_actividad']);
    }

    public function test_crear_un_fondo_no_crea_un_asiento_por_el_saldo_inicial(): void
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta para crear fondo',
            'saldo_inicial' => 0,
        ]);

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post('/fondos', [
                'cuenta_id' => $cuenta->id,
                'nombre' => 'Fondo nuevo',
                'saldo_inicial' => 750,
            ])
            ->assertRedirect();

        $fondo = Subcuenta::where('nombre', 'Fondo nuevo')->firstOrFail();

        $this->assertEquals(750.0, (float) $fondo->saldo_actual);
        $this->assertEquals(0, $fondo->movimientos()->count());
    }
}
