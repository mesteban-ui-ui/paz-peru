<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AmMovimientoController extends Controller
{
    /**
     * Solo se aceptan identificadores de tabla seguros (letras, dígitos y "_").
     * Evita inyección SQL cuando la tabla llega desde la ruta o el request.
     */
    protected function tablaValida($tabla): bool
    {
        return ProyectoTablasService::isValidIdentifier($tabla);
    }

    public function create(Proyecto $proyecto)
    {
        return inertia('proyectos/amcajacreate', [
            'proyecto' => $proyecto,
        ]);
    }

    public function store(Proyecto $proyecto, Request $request)
    {
        $data = $request->validate([
            'n_acta' => 'nullable|string|max:100',
            'prefix' => 'nullable|in:c,b,C,B',
            'fecha' => 'nullable|date',
            'descripcion' => 'nullable|string|max:255',
            'presupuestario' => 'nullable|string|max:255',
            'actividad' => 'nullable|string|max:255',
            'ingresos' => 'nullable|numeric',
            'egresos' => 'nullable|numeric',
            'inventario' => 'nullable',
            'cantidad' => 'nullable|integer|min:1',
            'meta' => 'nullable',
        ]);

        // Normalizar inventario flag
        $inventarioFlag = isset($data['inventario']) ? filter_var($data['inventario'], FILTER_VALIDATE_BOOLEAN) : false;
        $cantidad = isset($data['cantidad']) ? (int) $data['cantidad'] : 1;
        $metaRaw = $data['meta'] ?? null;

        // Determinar prefijo (c|b) y n_acta inicial
        $nActaInput = isset($data['n_acta']) ? trim($data['n_acta']) : '';
        $prefixInput = isset($data['prefix']) ? strtolower($data['prefix']) : null;

        if ($nActaInput !== '') {
            $first = strtolower(substr($nActaInput, 0, 1));
        } elseif ($prefixInput) {
            $first = $prefixInput;
        } else {
            $first = 'c';
        }
        if (! in_array($first, ['c', 'b'])) {
            $first = 'c';
        }

        // Sufijo inmutable de tablas dinámicas del proyecto
        $suffix = $proyecto->tablaSuffix();

        $tablaCaja = 'am_caja_proyecto_'.$suffix;
        $tablaBanco = 'am_banco_proyecto_'.$suffix;
        $tablaDestino = $first === 'c' ? $tablaCaja : $tablaBanco;

        // Asegurar existencia de tablas dinámicas (esquema unificado)
        ProyectoTablasService::ensure($proyecto);

        // Preparar valores
        $ingresos = isset($data['ingresos']) ? (float) $data['ingresos'] : 0.0;
        $egresos = isset($data['egresos']) ? (float) $data['egresos'] : 0.0;

        $presupuestarioVal = (isset($data['presupuestario']) && trim((string) $data['presupuestario']) !== '')
            ? $data['presupuestario']
            : '----------';

        $actividadVal = (isset($data['actividad']) && trim((string) $data['actividad']) !== '')
            ? $data['actividad']
            : '----------';

        $fechaVal = isset($data['fecha']) && $data['fecha']
            ? \Carbon\Carbon::parse($data['fecha'])->format('Y-m-d')
            : \Carbon\Carbon::now()->format('Y-m-d');

        // Payload full para la tabla AM
        $allData = [
            'n_acta' => $nActaInput,
            'fecha' => $fechaVal,
            'descripcion' => $data['descripcion'] ?? null,
            'presupuestario' => $presupuestarioVal,
            'actividad' => $actividadVal,
            'ingresos' => $ingresos,
            'egresos' => $egresos,
            'saldo' => 0, // se calculará
            'created_at' => now(),
            'updated_at' => now(),
        ];

        // Filtrar solo columnas existentes
        $columns = \Illuminate\Support\Facades\Schema::getColumnListing($tablaDestino);
        $insertData = array_intersect_key($allData, array_flip($columns));

        try {
            \Illuminate\Support\Facades\DB::beginTransaction();

            // Bloquear y obtener último registro para evitar race conditions
            $last = \Illuminate\Support\Facades\DB::table($tablaDestino)
                ->orderBy('orden', 'desc')
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();

            // Generar n_acta si no viene y si la columna existe
            $calculatedNActa = null;
            if (in_array('n_acta', $columns)) {
                if (trim($nActaInput) === '') {
                    [$maxNum] = $this->maxNumeroActa($tablaDestino);
                    $calculatedNActa = strtoupper($first) . '-' . str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);
                    $insertData['n_acta'] = $calculatedNActa;
                } else {
                    $finalNActa = $nActaInput;
                    // Normalizar si solo es número
                    if (preg_match('/^\d+$/', $finalNActa)) {
                        $finalNActa = strtoupper($first) . '-' . str_pad($finalNActa, 3, '0', STR_PAD_LEFT);
                    } elseif (preg_match('/^[cbCB]\s*-?\s*(\d+)$/', $finalNActa, $mNum)) {
                        $finalNActa = strtoupper($first) . '-' . str_pad($mNum[1], 3, '0', STR_PAD_LEFT);
                    } else {
                        if (! preg_match('/^[cbCB]-/i', $finalNActa)) {
                            $finalNActa = strtoupper($first) . '-' . ltrim($finalNActa, '-');
                        } else {
                            $finalNActa = preg_replace('/^[cbCB]-/i', strtoupper($first) . '-', $finalNActa);
                        }
                    }
                    $insertData['n_acta'] = $finalNActa;
                }

                $nActaFinal = $insertData['n_acta'] ?? null;
                if ($nActaFinal !== null && trim((string) $nActaFinal) !== '') {
                    $existe = \Illuminate\Support\Facades\DB::table($tablaDestino)
                        ->where('n_acta', $nActaFinal)
                        ->lockForUpdate()
                        ->first() !== null;

                    if ($existe) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        $mensaje = "El N° {$nActaFinal} ya está registrado. Use otro número.";

                        return response()->json([
                            'ok' => false,
                            'message' => $mensaje,
                            'errors' => ['n_acta' => [$mensaje]],
                        ], 422);
                    }
                }
            }

            $numeroNuevo = $this->extraerNumeroActa($insertData['n_acta'] ?? null);

            $ordenNuevo = $last ? ((int) $last->orden + 1) : 1;
            $previousSaldo = $last ? (float) $last->saldo : 0.0;

            if (in_array('orden', $columns) && $numeroNuevo !== null) {
                // Insertar según el N° de acta (después del número anterior),
                // no según el orden de creación.
                $filas = \Illuminate\Support\Facades\DB::table($tablaDestino)
                    ->select('id', 'orden', 'n_acta')
                    ->orderBy('orden')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $ordenPrevio = null;
                $numeroPrevio = null;

                foreach ($filas as $fila) {
                    $numero = $this->extraerNumeroActa($fila->n_acta);
                    if ($numero === null || $numero >= $numeroNuevo) {
                        continue;
                    }
                    if ($numeroPrevio === null || $numero > $numeroPrevio) {
                        $numeroPrevio = $numero;
                        $ordenPrevio = (int) $fila->orden;
                    }
                }

                $ordenNuevo = $ordenPrevio === null ? 1 : $ordenPrevio + 1;

                \Illuminate\Support\Facades\DB::table($tablaDestino)
                    ->where('orden', '>=', $ordenNuevo)
                    ->increment('orden');

                $prev = \Illuminate\Support\Facades\DB::table($tablaDestino)
                    ->where('orden', '<', $ordenNuevo)
                    ->orderByDesc('orden')
                    ->orderByDesc('id')
                    ->first();

                $previousSaldo = $prev ? (float) $prev->saldo : 0.0;
            }

            if (in_array('orden', $columns)) {
                $insertData['orden'] = $ordenNuevo;
            }

            // Calcular saldo del nuevo registro (la cadena se recalcula después de insertar)
            $saldoNuevo = round($previousSaldo + $ingresos - $egresos, 2);
            if (in_array('saldo', $columns)) {
                $insertData['saldo'] = $saldoNuevo;
            }

            // Normalizar campos NOT NULL con defaults seguros
            if (in_array('descripcion', $columns)) {
                if (! array_key_exists('descripcion', $insertData) || $insertData['descripcion'] === null) {
                    $insertData['descripcion'] = '';
                } else {
                    $desc = trim((string) $insertData['descripcion']);
                    $insertData['descripcion'] = $desc === '' ? '' : $desc;
                }
            }
            if (in_array('presupuestario', $columns)) {
                if (! array_key_exists('presupuestario', $insertData) || $insertData['presupuestario'] === null || trim((string)$insertData['presupuestario']) === '') {
                    $insertData['presupuestario'] = '----------';
                } else {
                    $insertData['presupuestario'] = trim((string)$insertData['presupuestario']);
                }
            }
            if (in_array('actividad', $columns)) {
                if (! array_key_exists('actividad', $insertData) || $insertData['actividad'] === null || trim((string)$insertData['actividad']) === '') {
                    $insertData['actividad'] = '----------';
                } else {
                    $insertData['actividad'] = trim((string)$insertData['actividad']);
                }
            }

            // Insertar movimiento AM (tabla dinámica)
            $amId = \Illuminate\Support\Facades\DB::table($tablaDestino)->insertGetId($insertData);

            // Recalcular saldos desde la posición donde quedó el nuevo registro
            if (in_array('saldo', $columns)) {
                $this->recalcularSaldosDesdeTabla($tablaDestino, $ordenNuevo);
                $saldoNuevo = (float) \Illuminate\Support\Facades\DB::table($tablaDestino)
                    ->where('id', $amId)
                    ->value('saldo');
            }

            // Determine which numero value to send to inventario: prefer lo guardado en insertData
            $numeroToSend = $insertData['n_acta'] ?? $calculatedNActa ?? null;

            \App\Models\ActivityLog::create([
                'user_id' => \Illuminate\Support\Facades\Auth::id(),
                'action' => 'create',
                'model' => $tablaDestino,
                'model_id' => $amId,
                'changes' => ['new' => $insertData],
            ]);

            \Illuminate\Support\Facades\DB::commit();

            // Respuesta JSON para peticiones AJAX
            if ($request->expectsJson()) {
                $payload = [
                    'ok' => true,
                    'message' => "Registro guardado en {$tablaDestino}",
                    'tabla' => $tablaDestino,
                    'previous_saldo' => $previousSaldo,
                    'saldo_saved' => $saldoNuevo,
                    'n_acta_saved' => $numeroToSend,
                    'am_id' => $amId,
                    // si hay inventario, incluimos redirect (con numero)
                ];

                if ($inventarioFlag) {
                    $params = http_build_query([
                        'am_table' => $tablaDestino,
                        'am_row_id' => $amId,
                        'descripcion' => $insertData['descripcion'] ?? '',
                        'numero' => $numeroToSend,
                    ]);
                    $payload['redirect'] = route('proyectos.inventarios.create', $proyecto->id).'?'.$params;
                }

                return response()->json($payload, 201);
            }

            // Redirección HTTP normal (form submit)
            if ($inventarioFlag) {
                $params = http_build_query([
                    'am_table' => $tablaDestino,
                    'am_row_id' => $amId,
                    'descripcion' => $insertData['descripcion'] ?? '',
                    'numero' => $numeroToSend,
                ]);

                return redirect()->to(route('proyectos.inventarios.create', $proyecto->id).'?'.$params);
            }

            return redirect()->back()->with('success', "Registro guardado en {$tablaDestino}");
        } catch (\Illuminate\Database\QueryException $qe) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Illuminate\Support\Facades\Log::error('QueryException AM guardar: '.$qe->getMessage(), [
                'tabla' => $tablaDestino,
                'payload' => $insertData,
            ]);

            $response = [
                'ok' => false,
                'message' => 'Database error during insert.',
                'error' => $qe->getMessage(),
            ];

            if (config('app.debug')) {
                if (method_exists($qe, 'getSql')) {
                    $response['sql'] = $qe->getSql();
                }
                if (method_exists($qe, 'getBindings')) {
                    $response['bindings'] = $qe->getBindings();
                }
                $response['payload'] = $insertData;
            }

            return response()->json($response, 500);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Exception AM guardar: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json([
                'ok' => false,
                'message' => 'Error al guardar el registro.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    protected function recalcularSaldosDesdeTabla(string $tabla, int $ordenInicio)
    {
        if (! Schema::hasTable($tabla)) {
            return;
        }

        DB::beginTransaction();
        try {
            $prev = DB::table($tabla)
                ->where('orden', '<', $ordenInicio)
                ->orderByDesc('orden')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $saldo = $prev ? (float) $prev->saldo : 0.0;

            $rows = DB::table($tabla)
                ->where('orden', '>=', $ordenInicio)
                ->orderBy('orden')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $r) {
                $ing = isset($r->ingresos) ? (float) $r->ingresos : 0.0;
                $eg = isset($r->egresos) ? (float) $r->egresos : 0.0;

                $saldo = round($saldo + $ing - $eg, 2);

                DB::table($tabla)->where('id', $r->id)->update([
                    'saldo' => $saldo,
                    'updated_at' => now(),
                ]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function recalcularTodoTabla(string $tabla)
    {
        if (! Schema::hasTable($tabla)) {
            return;
        }

        $first = DB::table($tabla)->orderBy('orden')->orderBy('id')->first();
        if (! $first) {
            return;
        } // tabla vacía

        $this->recalcularSaldosDesdeTabla($tabla, (int) $first->orden);
    }

    protected function reordenarPorNumeroActa(string $tabla): void
    {
        if (
            ! Schema::hasTable($tabla)
            || ! Schema::hasColumn($tabla, 'orden')
            || ! Schema::hasColumn($tabla, 'n_acta')
        ) {
            return;
        }

        $filas = DB::table($tabla)->select('id', 'n_acta', 'orden')->get()->all();

        usort($filas, function ($a, $b) {
            $numeroA = $this->extraerNumeroActa($a->n_acta) ?? PHP_INT_MAX;
            $numeroB = $this->extraerNumeroActa($b->n_acta) ?? PHP_INT_MAX;

            if ($numeroA === $numeroB) {
                return $a->id <=> $b->id;
            }

            return $numeroA <=> $numeroB;
        });

        $orden = 1;
        foreach ($filas as $fila) {
            if ((int) $fila->orden !== $orden) {
                DB::table($tabla)->where('id', $fila->id)->update(['orden' => $orden]);
            }

            $orden++;
        }
    }

    public function meta(Proyecto $proyecto, Request $request)
    {
        $prefix = strtolower($request->get('prefix', 'c'));

        if (! in_array($prefix, ['c', 'b'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Prefijo inválido. Solo se acepta C o B.',
            ], 422);
        }

        $base = $proyecto->tablaSuffix();
        $tabla = $prefix === 'c'
            ? 'am_caja_proyecto_'.$base
            : 'am_banco_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            return response()->json([
                'ok' => true,
                'next_n_acta' => strtoupper($prefix).'-001',
                'last_n_acta' => null,
                'previous_saldo' => 0,
                'tabla' => $tabla,
            ]);
        }

        $last = DB::table($tabla)->orderBy('orden', 'desc')->orderBy('id', 'desc')->first();

        [$maxNum, $maxActa] = $this->maxNumeroActa($tabla);

        $lastActa = $maxActa ?? ($last->n_acta ?? null);
        $nextActa = strtoupper($prefix).'-'.str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);

        return response()->json([
            'ok' => true,
            'next_n_acta' => $nextActa,
            'last_n_acta' => $lastActa,
            'previous_saldo' => $last->saldo ?? 0,
            'tabla' => $tabla,
        ]);
    }

    protected function extraerNumeroActa($nActa): ?int
    {
        if ($nActa === null) {
            return null;
        }

        $valor = trim((string) $nActa);

        if ($valor === '') {
            return null;
        }

        if (preg_match('/(\d+)(?!.*\d)/', $valor, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    protected function maxNumeroActa(string $tabla): array
    {
        $maxNum = 0;
        $maxActa = null;

        foreach (DB::table($tabla)->select('n_acta')->get() as $row) {
            $num = $this->extraerNumeroActa($row->n_acta);
            if ($num !== null && $num > $maxNum) {
                $maxNum = $num;
                $maxActa = $row->n_acta;
            }
        }

        return [$maxNum, $maxActa];
    }

    protected function generateNextNActa($lastNActa, $prefixUpper)
    {
        if (! $lastNActa) {
            return "{$prefixUpper}-001";
        }

        if (preg_match('/(\d+)$/', $lastNActa, $m)) {
            $num = $m[1];
            $len = strlen($num);
            $nextNum = str_pad(((int) $num) + 1, $len, '0', STR_PAD_LEFT);

            return preg_replace('/\d+$/', $nextNum, $lastNActa);
        }

        return "{$prefixUpper}-001";
    }

    public function datos(Proyecto $proyecto)
    {
        $base = $proyecto->tablaSuffix();
        $tablaCaja = 'am_caja_proyecto_'.$base;
        $tablaBanco = 'am_banco_proyecto_'.$base;

        $caja = [];
        $banco = [];

        if (Schema::hasTable($tablaCaja)) {
            $caja = DB::table($tablaCaja)->orderBy('orden')->orderBy('id')->get()->toArray();
        }

        if (Schema::hasTable($tablaBanco)) {
            $banco = DB::table($tablaBanco)->orderBy('orden')->orderBy('id')->get()->toArray();
        }

        return response()->json([
            'ok' => true,
            'caja' => $caja,
            'banco' => $banco,
        ]);
    }

    public function edit(Proyecto $proyecto, $id)
    {
        $base = $proyecto->tablaSuffix();

        // Buscar en ambas tablas (caja o banco) la fila por id
        $tablaCaja = 'am_caja_proyecto_'.$base;
        $tablaBanco = 'am_banco_proyecto_'.$base;

        $record = null;
        $tabla = null;

        if (Schema::hasTable($tablaCaja)) {
            $r = DB::table($tablaCaja)->where('id', $id)->first();
            if ($r) {
                $record = $r;
                $tabla = $tablaCaja;
            }
        }

        if (! $record && Schema::hasTable($tablaBanco)) {
            $r = DB::table($tablaBanco)->where('id', $id)->first();
            if ($r) {
                $record = $r;
                $tabla = $tablaBanco;
            }
        }

        if (! $record) {
            return redirect()->back()->with('error', 'Registro no encontrado.');
        }

        return inertia('proyectos/amcajaedit', [
            'proyecto' => $proyecto,
            'acta' => $record,
            'tabla' => $tabla,
        ]);
    }

    public function update(Proyecto $proyecto, Request $request, $id)
    {
        // Validar sólo descripcion
        $data = $request->validate([
            'descripcion' => 'nullable|string|max:50',
        ]);

        $base = $proyecto->tablaSuffix();
        $tablaCaja = 'am_caja_proyecto_'.$base;
        $tablaBanco = 'am_banco_proyecto_'.$base;

        // Determinar en qué tabla está el registro
        $tablaDestino = null;
        if (Schema::hasTable($tablaCaja) && DB::table($tablaCaja)->where('id', $id)->exists()) {
            $tablaDestino = $tablaCaja;
        } elseif (Schema::hasTable($tablaBanco) && DB::table($tablaBanco)->where('id', $id)->exists()) {
            $tablaDestino = $tablaBanco;
        } else {
            // Si la petición vino de Inertia, mejor redirect back con flash
            return redirect()->back()->with('error', 'Registro no encontrado.');
        }

        $update = [
            'descripcion' => isset($data['descripcion']) ? trim((string) $data['descripcion']) : '',
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();
            DB::table($tablaDestino)->where('id', $id)->update($update);
            if (Schema::hasColumn($tablaDestino, 'saldo')) {
                $ordenFila = (int) DB::table($tablaDestino)->where('id', $id)->value('orden');
                $this->recalcularSaldosDesdeTabla($tablaDestino, $ordenFila);
            }
            DB::commit();

            // Redirigir atrás para que Inertia actualice la página (no respondas con JSON plano)
            return redirect()->back()->with('success', 'Descripción actualizada correctamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error updating AM descripcion: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return redirect()->back()->with('error', 'Error al actualizar la descripción: '.$e->getMessage());
        }
    }

    public function editCaja(Proyecto $proyecto, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_caja_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            abort(404, 'Tabla de caja no existe.');
        }

        $record = DB::table($tabla)->where('id', $id)->first();

        if (! $record) {
            abort(404, 'Registro no encontrado en caja.');
        }

        $existing = DB::table($tabla)->where('id', '!=', $id)->whereNotNull('n_acta')->pluck('n_acta')->filter()->values()->all();

        return inertia('proyectos/amcajaedit', [
            'proyecto' => $proyecto,
            'acta' => $record,
            'tabla' => $tabla,
            'existingNActa' => $existing,
        ]);
    }

    public function updateCaja(Proyecto $proyecto, Request $request, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_caja_proyecto_'.$base;

        if (! Schema::hasTable($tabla) || ! DB::table($tabla)->where('id', $id)->exists()) {
            return redirect()->back()->with('error', 'Registro de caja no encontrado.');
        }

        $data = $request->validate([
            'n_acta' => 'nullable|string|max:50',
            'fecha' => 'nullable|date',
            'descripcion' => 'nullable|string|max:80',
            'presupuestario' => 'nullable|string|max:100',
            'actividad' => 'nullable|string|max:10',
            'ingresos' => 'nullable|numeric',
            'egresos' => 'nullable|numeric',
        ]);

        // Normalizar numeric -> decimal
        $ingresos = isset($data['ingresos']) ? (float) $data['ingresos'] : null;
        $egresos = isset($data['egresos']) ? (float) $data['egresos'] : null;

        $update = [
            'fecha' => $data['fecha'] ?? null,
            'descripcion' => isset($data['descripcion']) ? trim((string) $data['descripcion']) : '',
            'presupuestario' => $data['presupuestario'] ?? null,
            'actividad' => $data['actividad'] ?? null,
            // solo incluir ingresos/egresos si existen en la request
            'updated_at' => now(),
        ];

        $user = \Illuminate\Support\Facades\Auth::user();
        $role = null;
        if ($user) {
            $role = $user->role instanceof \BackedEnum ? $user->role->value : (is_object($user->role) && method_exists($user->role, 'value') ? $user->role->value : $user->role);
        }
        if ($user && $role === 'admin' && array_key_exists('n_acta', $data)) {
            $finalNActa = $data['n_acta'];
            if ($finalNActa !== null && trim((string)$finalNActa) !== '') {
                $finalNActa = trim((string)$finalNActa);
                if (preg_match('/^\d+$/', $finalNActa)) {
                    $finalNActa = 'C-' . $finalNActa;
                } elseif (preg_match('/^[cbCB]\s*-?\s*(\d+)$/', $finalNActa, $mNum)) {
                    $finalNActa = 'C-' . $mNum[1];
                } else {
                    if (! preg_match('/^[cbCB]-/i', $finalNActa)) {
                        $finalNActa = 'C-' . ltrim($finalNActa, '-');
                    } else {
                        $finalNActa = preg_replace('/^[cbCB]-/i', 'C-', $finalNActa);
                    }
                }
                $exists = DB::table($tabla)->where('n_acta', $finalNActa)->where('id', '!=', $id)->exists();
                if ($exists) {
                    return redirect()->back()->with('error', 'Ya existe otro registro con ese N° de Caja (' . $finalNActa . '). No se puede duplicar.');
                }
                $update['n_acta'] = $finalNActa;
            } else {
                $update['n_acta'] = null;
            }
        }

        // incluir columnas si la tabla las tiene
        $columns = Schema::getColumnListing($tabla);
        if (in_array('ingresos', $columns) && $ingresos !== null) {
            $update['ingresos'] = $ingresos;
        }
        if (in_array('egresos', $columns) && $egresos !== null) {
            $update['egresos'] = $egresos;
        }

        \Illuminate\Support\Facades\Log::info('AMCAJA_UPDATE', ['update' => $update, 'role' => $role, 'n_acta_in_data' => $data['n_acta'] ?? null]);

        try {
            DB::beginTransaction();

            $nActaAnterior = DB::table($tabla)->where('id', $id)->value('n_acta');

            $affected = DB::table($tabla)->where('id', $id)->update($update);
            \Illuminate\Support\Facades\Log::info('AMCAJA_AFFECTED', ['affected' => $affected]);

            $nActaActual = DB::table($tabla)->where('id', $id)->value('n_acta');
            $nActaCambio = (string) $nActaAnterior !== (string) $nActaActual;

            if ($nActaCambio) {
                $this->reordenarPorNumeroActa($tabla);

                if (in_array('saldo', $columns)) {
                    $this->recalcularTodoTabla($tabla);
                }
            } elseif (in_array('saldo', $columns)) {
                $ordenFila = (int) DB::table($tabla)->where('id', $id)->value('orden');
                $this->recalcularSaldosDesdeTabla($tabla, $ordenFila);
            }

            DB::commit();

            $contexto = collect($request->only(['anio', 'mes', 'tabla']))
                ->filter(fn ($valor) => $valor !== null && $valor !== '')
                ->all();

            return redirect()->route('proyectos.amcaja.edit', [
                'proyecto' => $proyecto->id,
                'id' => $id,
            ] + $contexto)->with('success', 'Registro actualizado correctamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error updateCaja: '.$e->getMessage());

            return redirect()->back()->with('error', 'Error al actualizar la caja.');
        }
    }

    public function destroyCaja(Proyecto $proyecto, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_caja_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            return response()->json(['message' => 'Tabla de caja no existe.'], 404);
        }

        try {
            DB::beginTransaction();

            $ordenEliminado = (int) DB::table($tabla)->where('id', $id)->value('orden');

            DB::table($tabla)->where('id', $id)->delete();

            $this->recalcularSaldosDesdeTabla($tabla, $ordenEliminado);

            DB::commit();

            return response()->json(['message' => 'Registro eliminado correctamente.']);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error destroyCaja: '.$e->getMessage());

            return response()->json(['message' => 'Error al eliminar registro.'], 500);
        }
    }

    public function editBanco(Proyecto $proyecto, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_banco_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            abort(404, 'Tabla de banco no existe.');
        }

        $record = DB::table($tabla)->where('id', $id)->first();

        if (! $record) {
            abort(404, 'Registro no encontrado en banco.');
        }

        $existing = DB::table($tabla)->where('id', '!=', $id)->whereNotNull('n_acta')->pluck('n_acta')->filter()->values()->all();

        return inertia('proyectos/ambancoedit', [
            'proyecto' => $proyecto,
            'acta' => $record,
            'tabla' => $tabla,
            'existingNActa' => $existing,
        ]);
    }

    public function updateBanco(Proyecto $proyecto, Request $request, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_banco_proyecto_'.$base;

        if (! Schema::hasTable($tabla) || ! DB::table($tabla)->where('id', $id)->exists()) {
            return redirect()->back()->with('error', 'Registro de banco no encontrado.');
        }

        // Validación
        $data = $request->validate([
            'n_acta' => 'nullable|string|max:50',
            'descripcion' => 'nullable|string|max:255',
            'presupuestario' => 'nullable|string|max:255',
            'actividad' => 'nullable|string|max:255',
            'fecha' => 'required|date',
            'ingresos' => 'nullable|numeric|min:0',
            'egresos' => 'nullable|numeric|min:0',
        ]);

        // Normalizar valores numéricos (evitar nulls)
        $data['ingresos'] = isset($data['ingresos']) ? number_format((float) $data['ingresos'], 2, '.', '') : '0.00';
        $data['egresos'] = isset($data['egresos']) ? number_format((float) $data['egresos'], 2, '.', '') : '0.00';

        // 'descripcion' es NOT NULL en la tabla: evitar que un vacío provoque
        // un error SQL y revierta toda la edición.
        if (! array_key_exists('descripcion', $data) || $data['descripcion'] === null) {
            $data['descripcion'] = '';
        } else {
            $data['descripcion'] = trim((string) $data['descripcion']);
        }

        // Filtramos solo columnas existentes por seguridad
        $columns = Schema::getColumnListing($tabla);
        $allowed = array_intersect_key($data, array_flip($columns));
        $allowed['updated_at'] = now();

        $user = \Illuminate\Support\Facades\Auth::user();
        $role = null;
        if ($user) {
            $role = $user->role instanceof \BackedEnum ? $user->role->value : (is_object($user->role) && method_exists($user->role, 'value') ? $user->role->value : $user->role);
        }
        if ($user && $role === 'admin' && array_key_exists('n_acta', $allowed)) {
            $finalNActa = $allowed['n_acta'];
            if ($finalNActa !== null && trim((string)$finalNActa) !== '') {
                $finalNActa = trim((string)$finalNActa);
                if (preg_match('/^\d+$/', $finalNActa)) {
                    $finalNActa = 'B-' . $finalNActa;
                } elseif (preg_match('/^[cbCB]\s*-?\s*(\d+)$/', $finalNActa, $mNum)) {
                    $finalNActa = 'B-' . $mNum[1];
                } else {
                    if (! preg_match('/^[cbCB]-/i', $finalNActa)) {
                        $finalNActa = 'B-' . ltrim($finalNActa, '-');
                    } else {
                        $finalNActa = preg_replace('/^[cbCB]-/i', 'B-', $finalNActa);
                    }
                }
                $exists = DB::table($tabla)->where('n_acta', $finalNActa)->where('id', '!=', $id)->exists();
                if ($exists) {
                    return redirect()->back()->with('error', 'Ya existe otro registro con ese N° de Banco (' . $finalNActa . '). No se puede duplicar.');
                }
                $allowed['n_acta'] = $finalNActa;
            } else {
                $allowed['n_acta'] = null;
            }
        } else {
            unset($allowed['n_acta']);
        }

        \Illuminate\Support\Facades\Log::info('AMBANCO_UPDATE', ['allowed' => $allowed, 'role' => $role, 'n_acta_in_data' => $data['n_acta'] ?? null]);

        try {
            DB::beginTransaction();

            $nActaAnterior = DB::table($tabla)->where('id', $id)->value('n_acta');

            $affected = DB::table($tabla)->where('id', $id)->update($allowed);
            \Illuminate\Support\Facades\Log::info('AMBANCO_AFFECTED', ['affected' => $affected]);

            $nActaActual = DB::table($tabla)->where('id', $id)->value('n_acta');
            $nActaCambio = (string) $nActaAnterior !== (string) $nActaActual;

            if ($nActaCambio) {
                $this->reordenarPorNumeroActa($tabla);

                if (in_array('saldo', $columns)) {
                    $this->recalcularTodoTabla($tabla);
                }
            } elseif (method_exists($this, 'recalcularSaldosDesdeTabla')) {
                $ordenFila = (int) DB::table($tabla)->where('id', $id)->value('orden');
                $this->recalcularSaldosDesdeTabla($tabla, $ordenFila);
            }

            DB::commit();

            $contexto = collect($request->only(['anio', 'mes', 'tabla']))
                ->filter(fn ($valor) => $valor !== null && $valor !== '')
                ->all();

            return redirect()->route('proyectos.ambanco.edit', [
                'proyecto' => $proyecto->id,
                'id' => $id,
            ] + $contexto)->with('success', 'Banco actualizado correctamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error updateBanco: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return redirect()->back()->with('error', 'Error al actualizar el banco: '.$e->getMessage());
        }
    }

    public function destroyBanco(Proyecto $proyecto, $id)
    {
        $base = $proyecto->tablaSuffix();
        $tabla = 'am_banco_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            return response()->json(['message' => 'Tabla de banco no existe.'], 404);
        }

        try {
            DB::beginTransaction();

            // Borrar registro
            $ordenEliminado = (int) DB::table($tabla)->where('id', $id)->value('orden');

            DB::table($tabla)->where('id', $id)->delete();

            // Recalcular saldos desde la posición del registro eliminado
            $this->recalcularSaldosDesdeTabla($tabla, $ordenEliminado);

            DB::commit();

            return response()->json(['message' => 'Registro de Banco eliminado correctamente.'], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error destroyBanco: '.$e->getMessage());

            return response()->json(['message' => 'Error al eliminar registro de Banco.'], 500);
        }
    }

    public function destroyCajaBulk(Proyecto $proyecto, Request $request)
    {
        return $this->destroyMultiple($proyecto, $request, 'caja');
    }

    public function destroyBancoBulk(Proyecto $proyecto, Request $request)
    {
        return $this->destroyMultiple($proyecto, $request, 'banco');
    }

    protected function destroyMultiple(Proyecto $proyecto, Request $request, string $tipo)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $base = $proyecto->tablaSuffix();
        $tabla = $tipo === 'caja'
            ? 'am_caja_proyecto_'.$base
            : 'am_banco_proyecto_'.$base;

        if (! Schema::hasTable($tabla)) {
            return response()->json(['message' => 'La tabla de '.$tipo.' no existe.'], 404);
        }

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        try {
            DB::beginTransaction();

            $eliminados = DB::table($tabla)->whereIn('id', $ids)->delete();

            $this->recalcularTodoTabla($tabla);

            DB::commit();

            return response()->json([
                'message' => 'Se eliminaron '.$eliminados.' registro(s) de '.$tipo.' correctamente.',
                'deleted' => $eliminados,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error destroyMultiple '.$tipo.': '.$e->getMessage());

            return response()->json(['message' => 'Error al eliminar los registros de '.$tipo.'.'], 500);
        }
    }

    public function recalcular(Proyecto $proyecto, Request $request)
    {
        $tabla = $request->input('tabla'); // am_caja_proyecto_xxx o am_banco_proyecto_xxx
        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['ok' => false, 'message' => 'Tabla inválida'], 422);
        }

        try {
            $this->recalcularTodoTabla($tabla);

            return response()->json(['ok' => true, 'message' => 'Recalculado correctamente.']);
        } catch (\Throwable $e) {
            Log::error('Error recalcular: '.$e->getMessage());

            return response()->json(['ok' => false, 'message' => 'Error al recalcular'], 500);
        }
    }

    public function subirConId($tabla, $id)
    {
        return $this->moverConId($tabla, $id, 'up');
    }

    public function bajarConId($tabla, $id)
    {
        return $this->moverConId($tabla, $id, 'down');
    }

    private function moverConId($tabla, $id, $direccion)
    {
        if (! $this->tablaValida($tabla) || ! Schema::hasTable($tabla)) {
            return response()->json(['ok' => false, 'message' => 'Tabla inválida'], 422);
        }

        DB::beginTransaction();
        try {
            $actual = DB::table($tabla)->where('id', $id)->lockForUpdate()->first();

            if (! $actual) {
                DB::rollBack();

                return response()->json(['ok' => false, 'message' => 'No existe'], 404);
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

            if (Schema::hasColumn($tabla, 'saldo')) {
                $this->recalcularSaldosDesdeTabla($tabla, min($actual->orden, $otro->orden));
            }

            DB::commit();

            return response()->json(['ok' => true]);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('moverConId ERROR', [
                'tabla' => $tabla,
                'id' => $id,
                'direccion' => $direccion,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
