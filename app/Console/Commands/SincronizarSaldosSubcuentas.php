<?php

namespace App\Console\Commands;

use App\Services\SaldosService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SincronizarSaldosSubcuentas extends Command
{
    protected $signature = 'pazperu:sincronizar-saldos-subcuentas
                            {--cuenta= : Limitar a una cuenta general (id)}
                            {--limpiar-espejo : Vaciar la tabla legacy `subcuentas_movimientos`}';

    protected $description = 'Recalcula subcuentas.saldo_actual a partir del libro contable (tabla `movimientos`)';

    public function handle(): int
    {
        $query = DB::table('subcuentas');

        if ($this->option('cuenta')) {
            $query->where('cuenta_id', (int) $this->option('cuenta'));
        }

        $subcuentas = $query->orderBy('id')->get();

        if ($subcuentas->isEmpty()) {
            $this->warn('No hay fondos que sincronizar.');
            return self::SUCCESS;
        }

        $this->info("Sincronizando {$subcuentas->count()} fondo(s)...\n");
        $this->line(sprintf('%-5s %-28s %14s %14s %14s', 'id', 'nombre', 'saldo_actual', 'saldo_correcto', 'ajuste'));
        $this->line(str_repeat('-', 80));

        $ajustados = 0;

        foreach ($subcuentas as $sub) {
            $correcto = SaldosService::obtenerSaldoActualSubcuenta($sub->id);
            $anterior = (float) $sub->saldo_actual;

            $diferencia = round($correcto - $anterior, 2);

            if (abs($diferencia) >= 0.005) {
                SaldosService::recalcularSubcuenta($sub->id);
                $ajustados++;
            }

            $this->line(sprintf(
                '%-5d %-28s %14s %14s %14s',
                $sub->id,
                \Illuminate\Support\Str::limit((string) $sub->nombre, 28),
                number_format($anterior, 2),
                number_format($correcto, 2),
                $diferencia == 0.0 ? '—' : number_format($diferencia, 2)
            ));
        }

        $this->newLine();
        $this->info("Fondos corregidos: {$ajustados} de {$subcuentas->count()}.");

        if ($this->option('limpiar-espejo')) {
            $borradas = DB::table('subcuentas_movimientos')->delete();
            $this->info("Tabla espejo `subcuentas_movimientos` vaciada ({$borradas} filas).");
        }

        return self::SUCCESS;
    }
}
