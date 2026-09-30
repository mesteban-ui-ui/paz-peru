<?php

namespace App\Services;

use App\Models\CuentaGeneral;
use App\Models\Subcuenta;
use Illuminate\Support\Facades\DB;

/**
 * Único lugar donde se calculan saldos de Cuentas y Subcuentas.
 *
 * Reglas (ver SPEC.md, sección "Reglas de arquitectura"):
 *  - El dinero se calcula en CENTAVOS ENTEROS (nunca con floats acumulados).
 *  - Orden contable de una cuenta: numero ASC, id ASC.
 *  - Orden de una subcuenta: id ASC.
 *  - Se recorre una sola vez y solo se escriben las filas cuyo saldo cambió.
 *  - Las firmas públicas se mantienen igual que antes: no hay que tocar controladores.
 */
class SaldosService
{
    /**
     * Recalcula TODOS los saldos acumulados de una cuenta general.
     * Devuelve el saldo final (float, 2 decimales).
     */
    public static function recalcularCuenta($cuentaId): float
    {
        return DB::transaction(function () use ($cuentaId) {

            // Bloquea la cuenta: dos recálculos simultáneos se ponen en fila.
            $cuenta = CuentaGeneral::query()->lockForUpdate()->find($cuentaId);
            if (! $cuenta) {
                return 0.0;
            }

            $saldo = self::aCentavos($cuenta->saldo_inicial);
            $subcuentasAfectadas = [];

            $filas = DB::table('movimientos')
                ->where('cuenta_general_id', $cuentaId)
                ->orderBy('numero')
                ->orderBy('id')
                ->get(['id', 'deudor', 'acreedor', 'saldo', 'subcuenta_id']);

            foreach ($filas as $fila) {
                $saldo += self::aCentavos($fila->deudor) - self::aCentavos($fila->acreedor);

                // Solo escribe si el saldo guardado es distinto del calculado.
                if (self::aCentavos($fila->saldo) !== $saldo) {
                    DB::table('movimientos')
                        ->where('id', $fila->id)
                        ->update(['saldo' => self::formatear($saldo)]);
                }

                if ($fila->subcuenta_id) {
                    $subcuentasAfectadas[$fila->subcuenta_id] = true;
                }
            }

            // Cada subcuenta se recalcula UNA sola vez (antes se hacía por cada movimiento).
            foreach (array_keys($subcuentasAfectadas) as $subcuentaId) {
                self::recalcularSubcuenta($subcuentaId);
            }

            return $saldo / 100;
        }, 3); // hasta 3 intentos si MySQL detecta un deadlock
    }

    /**
     * Recalcula los saldos de una subcuenta y actualiza subcuentas.saldo_actual.
     */
    public static function recalcularSubcuenta($subcuentaId): float
    {
        return DB::transaction(function () use ($subcuentaId) {

            $subcuenta = Subcuenta::query()->lockForUpdate()->find($subcuentaId);
            if (! $subcuenta) {
                return 0.0;
            }

            $saldo = self::aCentavos($subcuenta->saldo_inicial);

            $filas = DB::table('subcuentas_movimientos')
                ->where('subcuenta_id', $subcuentaId)
                ->orderBy('id')
                ->get(['id', 'deudor', 'acreedor', 'saldo']);

            foreach ($filas as $fila) {
                $saldo += self::aCentavos($fila->deudor) - self::aCentavos($fila->acreedor);

                if (self::aCentavos($fila->saldo) !== $saldo) {
                    DB::table('subcuentas_movimientos')
                        ->where('id', $fila->id)
                        ->update(['saldo' => self::formatear($saldo)]);
                }
            }

            DB::table('subcuentas')
                ->where('id', $subcuentaId)
                ->update([
                    'saldo_actual' => self::formatear($saldo),
                    'updated_at'   => now(),
                ]);

            return $saldo / 100;
        }, 3);
    }

    /**
     * Saldo actual de una cuenta SIN modificar la BD.
     * Usa SUM() en MySQL: el saldo final no depende del orden de los movimientos,
     * así que no hace falta cargar todos los registros en memoria.
     */
    public static function obtenerSaldoActualCuenta($cuentaId): float
    {
        $saldoInicial = DB::table('cuentas_generales')
            ->where('id', $cuentaId)
            ->value('saldo_inicial');

        if ($saldoInicial === null) {
            return 0.0;
        }

        $totales = DB::table('movimientos')
            ->where('cuenta_general_id', $cuentaId)
            ->selectRaw('COALESCE(SUM(deudor), 0) AS total_deudor, COALESCE(SUM(acreedor), 0) AS total_acreedor')
            ->first();

        $saldo = self::aCentavos($saldoInicial)
            + self::aCentavos($totales->total_deudor)
            - self::aCentavos($totales->total_acreedor);

        return $saldo / 100;
    }

    /**
     * Saldo actual de TODAS las cuentas en una sola consulta agrupada.
     * Antes, listar N cuentas hacía N consultas (una por cuenta); ahora es 1.
     * Devuelve [cuenta_id => saldo].
     */
    public static function obtenerSaldosPorLote(): array
    {
        $iniciales = DB::table('cuentas_generales')->pluck('saldo_inicial', 'id');

        $totales = DB::table('movimientos')
            ->selectRaw('cuenta_general_id, COALESCE(SUM(deudor), 0) AS total_deudor, COALESCE(SUM(acreedor), 0) AS total_acreedor')
            ->groupBy('cuenta_general_id')
            ->get()
            ->keyBy('cuenta_general_id');

        $saldos = [];

        foreach ($iniciales as $cuentaId => $saldoInicial) {
            $fila = $totales->get($cuentaId);

            $centavos = self::aCentavos($saldoInicial)
                + ($fila ? self::aCentavos($fila->total_deudor) : 0)
                - ($fila ? self::aCentavos($fila->total_acreedor) : 0);

            $saldos[$cuentaId] = $centavos / 100;
        }

        return $saldos;
    }

    // ---------------------------------------------------------------
    // Utilidades de dinero (centavos enteros)
    // ---------------------------------------------------------------

    /** "1234.56" | 1234.56 | null  ->  123456 */
    private static function aCentavos(mixed $valor): int
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        return (int) round(((float) $valor) * 100);
    }

    /** 123456 -> "1234.56"  (string exacto para guardar en DECIMAL) */
    private static function formatear(int $centavos): string
    {
        $signo = $centavos < 0 ? '-' : '';
        $abs   = abs($centavos);

        return sprintf('%s%d.%02d', $signo, intdiv($abs, 100), $abs % 100);
    }
}
