<?php

namespace App\Services\Actas;

use App\Models\Acta;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Único lugar que decide el número de una acta nueva: "AE - N - AAAA".
 *
 * - Debe llamarse DENTRO de DB::transaction(): bloquea la fila del proyecto
 *   para que dos personas guardando a la vez no reciban el mismo número.
 * - Respeta las actas antiguas que aún viven en salidas_proyecto_*:
 *   el número nuevo siempre es mayor que el último de ambos lados.
 */
class NumeracionActaService
{
    public function siguiente(int $proyectoId, ?int $anio = null, bool $bloquear = true): array
    {
        $anio ??= (int) date('Y');

        $consulta = DB::table('proyectos')->where('id', $proyectoId);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }
        $proyecto = $consulta->first(['id', 'nombre', 'table_suffix']);

        if (! $proyecto) {
            abort(404, 'Proyecto no encontrado.');
        }

        $ultimoNuevo = (int) Acta::where('proyecto_id', $proyectoId)
            ->where('anio', $anio)
            ->max('numero');

        $suffix = $proyecto->table_suffix ?: ProyectoTablasService::suffix($proyecto->nombre);
        $ultimoAntiguo = $this->ultimoNumeroAntiguo($suffix, $anio);

        $numero = max($ultimoNuevo, $ultimoAntiguo) + 1;

        return [
            'anio'   => $anio,
            'numero' => $numero,
            'n_acta' => "AE - {$numero} - {$anio}",
        ];
    }

    /** Lee el mayor número usado en la tabla antigua del proyecto (si existe). */
    private function ultimoNumeroAntiguo(string $suffix, int $anio): int
    {
        $tabla = 'salidas_proyecto_' . $suffix;

        if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'n_acta')) {
            return 0;
        }

        $maximo = 0;

        DB::table($tabla)
            ->where('n_acta', 'like', "AE - % - {$anio}")
            ->pluck('n_acta')
            ->each(function ($nActa) use (&$maximo) {
                if (preg_match('/^AE\s*-\s*(\d+)\s*-\s*\d{4}$/', trim((string) $nActa), $m)) {
                    $maximo = max($maximo, (int) $m[1]);
                }
            });

        return $maximo;
    }
}
