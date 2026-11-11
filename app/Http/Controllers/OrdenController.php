<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class OrdenController extends Controller
{
    /**
     * Solo permitimos identificadores de tabla seguros (sin comillas, espacios,
     * puntos, paréntesis, etc.) para evitar inyección SQL en Schema::* / DB::table().
     * La regla vive en ProyectoTablasService para que sea única en todo el sistema.
     */
    protected function tablaValida($tabla): bool
    {
        return ProyectoTablasService::isValidIdentifier($tabla);
    }

    // 📋 Vista principal: la lista se deriva de los proyectos reales
    public function index()
    {
        $tablas = [];

        foreach (Proyecto::orderBy('nombre')->get() as $proyecto) {
            $suffix = $proyecto->tablaSuffix();

            foreach (['am_caja_proyecto_', 'am_banco_proyecto_'] as $prefijo) {
                $tabla = $prefijo.$suffix;

                if (Schema::hasTable($tabla)) {
                    $tablas[] = $tabla;
                }
            }
        }

        return Inertia::render('Orden/Index', [
            'tablas' => $tablas,
        ]);
    }

    // 📊 Cargar datos de tabla
    public function cargar($tabla)
    {
        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['error' => 'Tabla inválida'], 422);
        }

        $data = DB::table($tabla)->orderBy('orden')->orderBy('id')->get();

        return response()->json($data);
    }

    // 🔼 Subir
    public function subir($tabla, $id)
    {
        return $this->mover($tabla, $id, 'up');
    }

    // 🔽 Bajar
    public function bajar($tabla, $id)
    {
        return $this->mover($tabla, $id, 'down');
    }

    private function mover($tabla, $id, $direccion)
    {
        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['error' => 'Tabla inválida'], 422);
        }

        DB::beginTransaction();

        try {
            $actual = DB::table($tabla)->where('id', $id)->lockForUpdate()->first();

            if (! $actual) {
                DB::rollBack();

                return response()->json(['error' => 'No existe'], 404);
            }

            if ($direccion === 'up') {
                $otro = DB::table($tabla)
                    ->where('orden', '<', $actual->orden)
                    ->orderBy('orden', 'desc')
                    ->orderBy('id', 'desc')
                    ->lockForUpdate()
                    ->first();
            } else {
                $otro = DB::table($tabla)
                    ->where('orden', '>', $actual->orden)
                    ->orderBy('orden', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $otro) {
                DB::rollBack();

                return response()->json(['ok' => false, 'message' => 'No hay más registros']);
            }

            // Intercambia solo el ORDEN. El id de cada fila nunca cambia.
            DB::table($tabla)->where('id', $actual->id)->update(['orden' => $otro->orden]);
            DB::table($tabla)->where('id', $otro->id)->update(['orden' => $actual->orden]);

            $this->recalcularSaldosDesde($tabla, min($actual->orden, $otro->orden));

            DB::commit();

            return response()->json(['ok' => true]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // 🆕 Mover a posición específica
    public function moverAPosicion($tabla, $id, Request $request)
    {
        $nuevaPosicion = (int) $request->nueva_posicion;

        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['error' => 'Tabla inválida'], 422);
        }

        DB::beginTransaction();

        try {
            // Orden actual, de arriba hacia abajo
            $registros = DB::table($tabla)->orderBy('orden')->orderBy('id')->lockForUpdate()->get();
            $ids = $registros->pluck('id')->toArray();

            $posicionActual = array_search((int) $id, $ids);
            if ($posicionActual === false) {
                DB::rollBack();

                return response()->json(['error' => 'Registro no encontrado'], 404);
            }

            if ($posicionActual + 1 == $nuevaPosicion) {
                DB::rollBack();

                return response()->json(['ok' => true, 'message' => 'Ya está en esa posición']);
            }

            // Reordenar el array de ids (no de la BD todavía)
            $idsReordenados = $ids;
            $elemento = array_splice($idsReordenados, $posicionActual, 1);
            array_splice($idsReordenados, $nuevaPosicion - 1, 0, $elemento);

            // Reescribir orden = 1, 2, 3... según la nueva secuencia. El id no se toca.
            foreach ($idsReordenados as $i => $idFila) {
                DB::table($tabla)->where('id', $idFila)->update(['orden' => $i + 1]);
            }

            $this->recalcularSaldosDesde($tabla, 1);

            DB::commit();

            return response()->json(['ok' => true]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // 🆕 Agregar registro en posición específica por mes/año
    public function agregar($tabla, Request $request)
    {
        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['error' => 'Tabla inválida'], 422);
        }

        $request->validate([
            'fecha' => 'required|date',
            'posicion' => 'required|integer|min:1',
            'descripcion' => 'nullable|string|max:255',
            'n_acta' => 'nullable|string|max:100',
            'presupuestario' => 'nullable|string|max:255',
            'actividad' => 'nullable|string|max:255',
            'ingresos' => 'nullable|numeric|min:0',
            'egresos' => 'nullable|numeric|min:0',
        ]);

        $posicion = (int) $request->posicion;

        DB::beginTransaction();

        try {
            $ingresos = (float) ($request->ingresos ?? 0);
            $egresos = (float) ($request->egresos ?? 0);

            $columns = Schema::getColumnListing($tabla);

            $nActaFinal = null;
            if (in_array('n_acta', $columns)) {
                $nActaFinal = trim((string) ($request->n_acta ?? ''));
                $prefix = str_starts_with($tabla, 'am_banco_proyecto_')
                    ? 'B'
                    : (str_starts_with($tabla, 'am_caja_proyecto_') ? 'C' : null);

                if ($nActaFinal !== '' && $prefix !== null) {
                    if (preg_match('/^\d+$/', $nActaFinal)) {
                        $nActaFinal = $prefix.'-'.str_pad($nActaFinal, 3, '0', STR_PAD_LEFT);
                    } elseif (preg_match('/^[cbCB]\s*-?\s*(\d+)$/', $nActaFinal, $mNum)) {
                        $nActaFinal = $prefix.'-'.str_pad($mNum[1], 3, '0', STR_PAD_LEFT);
                    } elseif (! preg_match('/^[cbCB]-/i', $nActaFinal)) {
                        $nActaFinal = $prefix.'-'.ltrim($nActaFinal, '-');
                    } else {
                        $nActaFinal = preg_replace('/^[cbCB]-/i', $prefix.'-', $nActaFinal);
                    }

                    $existe = DB::table($tabla)
                        ->where('n_acta', $nActaFinal)
                        ->lockForUpdate()
                        ->first() !== null;

                    if ($existe) {
                        DB::rollBack();

                        return response()->json([
                            'error' => "El N° {$nActaFinal} ya está registrado. Use otro número.",
                        ], 422);
                    }
                }
            }

            // Abrir un hueco en el ORDEN para la nueva fila (los id de las demás no cambian)
            DB::table($tabla)
                ->where('orden', '>=', $posicion)
                ->lockForUpdate()
                ->increment('orden');

            $insertData = [
                'orden' => $posicion,
                'fecha' => $request->fecha,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (in_array('descripcion', $columns)) {
                $insertData['descripcion'] = $request->descripcion ?? '';
            }
            if (in_array('n_acta', $columns)) {
                $insertData['n_acta'] = $nActaFinal ?? '';
            }
            if (in_array('presupuestario', $columns)) {
                $insertData['presupuestario'] = $request->presupuestario ?? '----------';
            }
            if (in_array('actividad', $columns)) {
                $insertData['actividad'] = $request->actividad ?? '----------';
            }
            if (in_array('ingresos', $columns)) {
                $insertData['ingresos'] = $ingresos;
            }
            if (in_array('egresos', $columns)) {
                $insertData['egresos'] = $egresos;
            }
            if (in_array('saldo', $columns)) {
                $insertData['saldo'] = 0;
            }

            DB::table($tabla)->insert($insertData);

            if (in_array('saldo', $columns)) {
                $this->recalcularSaldosDesde($tabla, $posicion);
            }

            DB::commit();

            return response()->json(['ok' => true, 'message' => 'Registro agregado en posición '.$posicion]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // Recalcular saldos acumulados desde una posición de orden en adelante
    private function recalcularSaldosDesde($tabla, $ordenInicio)
    {
        $prev = DB::table($tabla)
            ->where('orden', '<', $ordenInicio)
            ->orderByDesc('orden')
            ->orderByDesc('id')
            ->first();

        $saldo = $prev ? (float) $prev->saldo : 0;

        $rows = DB::table($tabla)
            ->where('orden', '>=', $ordenInicio)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        foreach ($rows as $r) {
            $ing = isset($r->ingresos) ? (float) $r->ingresos : 0;
            $eg = isset($r->egresos) ? (float) $r->egresos : 0;
            $saldo = round($saldo + $ing - $eg, 2);

            DB::table($tabla)->where('id', $r->id)->update([
                'saldo' => $saldo,
                'updated_at' => now(),
            ]);
        }
    }
}
