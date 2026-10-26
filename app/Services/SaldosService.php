<?php

namespace App\Services;

use App\Models\CuentaGeneral;
use App\Models\Subcuenta;
use Illuminate\Support\Facades\DB;

/**
 * Único lugar donde se calculan saldos de Cuentas y Subcuentas.
 *
 * Reglas de arquitectura:
 *  - El dinero se calcula en CENTAVOS ENTEROS (nunca con floats acumulados).
 *  - Orden contable de una cuenta: numero ASC, id ASC.
 *  - Orden de una subcuenta: numero ASC, id ASC.
 *  - La fuente de verdad es SIEMPRE la tabla `movimientos` (el libro contable).
 *    La tabla `subcuentas_movimientos` es un espejo legacy: incompleto y con
 *    una fila "Saldo inicial" que duplicaba el saldo inicial. No se usa para
 *    calcular saldos.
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
     *
     * 👉 Fuente de verdad: la tabla `movimientos` (el libro contable).
     *    La antigua tabla espejo `subcuentas_movimientos` queda fuera del
     *    cálculo: estaba incompleta (solo una parte de los asientos) y
     *    arrastraba una fila "Saldo inicial" que duplicaba el saldo inicial.
     */
    public static function recalcularSubcuenta($subcuentaId): float
    {
        return DB::transaction(function () use ($subcuentaId) {

            $subcuenta = Subcuenta::query()->lockForUpdate()->find($subcuentaId);
            if (! $subcuenta) {
                return 0.0;
            }

            $saldo = self::aCentavos($subcuenta->saldo_inicial);

            $filas = DB::table('movimientos')
                ->where('subcuenta_id', $subcuentaId)
                ->orderBy('numero')
                ->orderBy('id')
                ->get(['id', 'deudor', 'acreedor']);

            foreach ($filas as $fila) {
                $saldo += self::aCentavos($fila->deudor) - self::aCentavos($fila->acreedor);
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
     * Saldo actual de UNA subcuenta SIN modificar la BD.
     *
     * 👉 saldo = saldo_inicial + SUM(deudor) - SUM(acreedor)
     *    sobre los asientos de `movimientos` que apuntan a esa subcuenta.
     *
     * Es la MISMA fórmula que usa el detalle del fondo, de modo que la
     * columna "Saldo Actual" del listado y el detalle nunca discrepan.
     */
    public static function obtenerSaldoActualSubcuenta($subcuentaId): float
    {
        $saldoInicial = DB::table('subcuentas')
            ->where('id', $subcuentaId)
            ->value('saldo_inicial');

        if ($saldoInicial === null) {
            return 0.0;
        }

        $totales = DB::table('movimientos')
            ->where('subcuenta_id', $subcuentaId)
            ->selectRaw('COALESCE(SUM(deudor), 0) AS total_deudor, COALESCE(SUM(acreedor), 0) AS total_acreedor')
            ->first();

        $centavos = self::aCentavos($saldoInicial)
            + self::aCentavos($totales->total_deudor)
            - self::aCentavos($totales->total_acreedor);

        return $centavos / 100;
    }

    /**
     * Saldo actual de VARIAS subcuentas con solo 2 consultas.
     * Devuelve [subcuenta_id => saldo].
     */
    public static function obtenerSaldosSubcuentasPorLote(array $subcuentaIds): array
    {
        $subcuentaIds = array_values(array_unique(array_map('intval', $subcuentaIds)));

        if ($subcuentaIds === []) {
            return [];
        }

        $iniciales = DB::table('subcuentas')
            ->whereIn('id', $subcuentaIds)
            ->pluck('saldo_inicial', 'id');

        $totales = DB::table('movimientos')
            ->whereIn('subcuenta_id', $subcuentaIds)
            ->selectRaw('subcuenta_id, COALESCE(SUM(deudor), 0) AS total_deudor, COALESCE(SUM(acreedor), 0) AS total_acreedor')
            ->groupBy('subcuenta_id')
            ->get()
            ->keyBy('subcuenta_id');

        $saldos = [];

        foreach ($iniciales as $subcuentaId => $saldoInicial) {
            $fila = $totales->get($subcuentaId);

            $centavos = self::aCentavos($saldoInicial)
                + ($fila ? self::aCentavos($fila->total_deudor) : 0)
                - ($fila ? self::aCentavos($fila->total_acreedor) : 0);

            $saldos[$subcuentaId] = $centavos / 100;
        }

        return $saldos;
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
