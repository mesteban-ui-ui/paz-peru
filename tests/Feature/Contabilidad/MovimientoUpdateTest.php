<?php

namespace Tests\Feature\Contabilidad;

use App\Enums\UserRole;
use App\Models\CuentaGeneral;
use App\Models\Movimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovimientoUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function cuentaConMovimiento(): array
    {
        $cuenta = CuentaGeneral::create([
            'nombre' => 'Cuenta de pruebas',
            'saldo_inicial' => 0,
        ]);

        $movimiento = Movimiento::create([
            'cuenta_general_id' => $cuenta->id,
            'numero' => 1,
            'fecha_operacion' => '2026-03-01',
            'descripcion' => 'Descripción original',
            'deudor' => 100,
            'acreedor' => 0,
        ]);

        return [$cuenta, $movimiento];
    }

    public function test_el_admin_puede_actualizar_un_movimiento(): void
    {
        [$cuenta, $movimiento] = $this->cuentaConMovimiento();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->put("/movimientos/{$movimiento->id}", [
                'fecha_operacion' => '2026-04-10',
                'descripcion' => 'Descripción editada',
                'comentario' => 'Observación',
                'deudor' => 125.5,
                'acreedor' => 0,
                'medio_pago' => 'Transferencia',
                'subcuenta_id' => null,
                'es_pendiente' => false,
                'movimiento_pendiente_id' => null,
            ])
            ->assertRedirect("/cuentas/{$cuenta->id}")
            ->assertSessionHas('success', 'Movimiento actualizado correctamente.');

        $this->assertDatabaseHas('movimientos', [
            'id' => $movimiento->id,
            'fecha_operacion' => '2026-04-10 00:00:00',
            'descripcion' => 'Descripción editada',
            'deudor' => 125.5,
            'medio_pago' => 'Transferencia',
        ]);
    }

    public function test_la_edicion_rechaza_datos_invalidos(): void
    {
        [$cuenta, $movimiento] = $this->cuentaConMovimiento();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->put("/movimientos/{$movimiento->id}", [
                'fecha_operacion' => 'no-es-fecha',
                'descripcion' => '',
            ])
            ->assertSessionHasErrors(['fecha_operacion', 'descripcion']);

        $this->assertDatabaseHas('movimientos', [
            'id' => $movimiento->id,
            'descripcion' => 'Descripción original',
        ]);
    }
}
