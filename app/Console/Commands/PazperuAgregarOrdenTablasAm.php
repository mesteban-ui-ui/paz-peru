<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PazperuAgregarOrdenTablasAm extends Command
{
    protected $signature = 'pazperu:agregar-orden-tablas-am';

    protected $description = 'Agrega (si falta) la columna orden a las tablas am_caja_proyecto_* y am_banco_proyecto_*, y la rellena con el valor de id.';

    public function handle(): int
    {
        $database = DB::getDatabaseName();

        $tablas = DB::table('information_schema.tables')
            ->where('table_schema', $database)
            ->where(function ($q) {
                $q->where('table_name', 'like', 'am_caja_proyecto_%')
                  ->orWhere('table_name', 'like', 'am_banco_proyecto_%');
            })
            ->pluck('table_name');

        if ($tablas->isEmpty()) {
            $this->warn('No se encontró ninguna tabla am_caja_proyecto_* ni am_banco_proyecto_*.');
            return self::SUCCESS;
        }

        foreach ($tablas as $tabla) {
            if (! Schema::hasColumn($tabla, 'orden')) {
                Schema::table($tabla, function ($table) {
                    $table->integer('orden')->default(0)->after('id');
                });
                $this->info("Columna 'orden' agregada en: {$tabla}");
            } else {
                $this->line("'{$tabla}' ya tenía la columna 'orden'.");
            }

            // orden = id deja el orden actual EXACTAMENTE igual a como está hoy.
            $actualizados = DB::table($tabla)->update(['orden' => DB::raw('id')]);
            $this->line("  → {$actualizados} filas con orden = id.");
        }

        $this->info('Listo.');
        return self::SUCCESS;
    }
}