<?php

use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prepara el "sufijo inmutable" de tablas por proyecto.
 *
 * Motivo: hoy el nombre de las tablas dinámicas (inventario_proyecto_*,
 * salidas_proyecto_*, am_caja_proyecto_*, am_banco_proyecto_*, easy_proyecto_*)
 * se deriva del NOMBRE del proyecto en varios sitios (backend, frontend, slug).
 * Eso hace que renombrar un proyecto rompa sus tablas y que dos nombres que
 * normalizan igual compartan tablas.
 *
 * Esta migración agrega una columna `table_suffix` que se calcula UNA sola vez
 * (al crear el proyecto) y NO cambia al renombrar. Es puramente aditiva: no
 * renombra ni toca las tablas existentes, y el backfill usa la misma
 * normalización que la aplicación, así que las tablas actuales siguen
 * coincidiendo.
 */
return new class extends Migration
{
    private const SAFE_SUFFIX = '/^[\pL\pN_]+$/u';

    public function up(): void
    {
        if (! Schema::hasColumn('proyectos', 'table_suffix')) {
            Schema::table('proyectos', function (Blueprint $table) {
                $table->string('table_suffix', 191)->nullable()->after('nombre');
            });
        }

        // Backfill idempotente: sólo rellena los que estén vacíos.
        $usados = DB::table('proyectos')
            ->whereNotNull('table_suffix')
            ->pluck('table_suffix')
            ->all();

        $proyectos = DB::table('proyectos')
            ->orderBy('id')
            ->get(['id', 'nombre', 'table_suffix']);

        foreach ($proyectos as $p) {
            if (! empty($p->table_suffix)) {
                continue;
            }

            $base = ProyectoTablasService::suffix((string) $p->nombre);

            // Nombres heredados poco seguros: usamos un sufijo determinista por id.
            if ($base === '' || preg_match(self::SAFE_SUFFIX, $base) !== 1) {
                $base = 'proyecto_'.$p->id;
            }

            $candidate = $base;
            $i = 2;
            while (in_array($candidate, $usados, true)) {
                $candidate = $base.'_'.$i;
                $i++;
            }

            $usados[] = $candidate;

            DB::table('proyectos')
                ->where('id', $p->id)
                ->update(['table_suffix' => $candidate]);
        }

        Schema::table('proyectos', function (Blueprint $table) {
            $table->unique('table_suffix', 'proyectos_table_suffix_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('proyectos', 'table_suffix')) {
            return;
        }

        Schema::table('proyectos', function (Blueprint $table) {
            $table->dropUnique('proyectos_table_suffix_unique');
        });

        Schema::table('proyectos', function (Blueprint $table) {
            $table->dropColumn('table_suffix');
        });
    }
};
