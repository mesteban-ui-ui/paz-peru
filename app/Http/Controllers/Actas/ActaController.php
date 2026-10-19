<?php

namespace App\Http\Controllers\Actas;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActaRequest;
use App\Models\Acta;
use App\Models\Proyecto;
use App\Services\Actas\NumeracionActaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ActaController extends Controller
{
    public function __construct(private NumeracionActaService $numeracion)
    {
    }

    /** GET /proyectos/{proyecto}/actas/proximo → número que recibiría la próxima acta (solo lectura). */
    public function proximo(Proyecto $proyecto): JsonResponse
    {
        $siguiente = $this->numeracion->siguiente($proyecto->id, null, false);

        return response()->json([
            'success' => true,
            'proximo' => $siguiente['n_acta'],
        ]);
    }

    /** GET /proyectos/{proyecto}/actas → lista unificada (salidas + actas históricas) para reimprimir. */
    public function index(Proyecto $proyecto): JsonResponse
    {
        $desdeSalidas = $this->actasDesdeSalidas($proyecto);

        $historicas = Acta::where('proyecto_id', $proyecto->id)
            ->orderByDesc('anio')
            ->orderByDesc('numero')
            ->limit(200)
            ->get(['id', 'n_acta', 'fecha', 'nombre', 'lugar', 'distrito', 'estado'])
            ->map(fn (Acta $a) => [
                'id'           => $a->id,
                'n_acta'       => $a->n_acta,
                'fecha'        => $a->fecha?->format('Y-m-d'),
                'nombre'       => $a->nombre,
                'lugar'        => $a->lugar,
                'distrito'     => $a->distrito,
                'estado'       => $a->estado,
                'source'       => 'acta',
                'url_imprimir' => route('proyectos.actas.imprimir', [$proyecto->id, $a->id]),
            ])
            ->reject(fn (array $a) => $desdeSalidas->contains('n_acta', $a['n_acta']));

        $actas = $desdeSalidas
            ->concat($historicas)
            ->sortByDesc(fn (array $a) => $a['fecha'] ?? '')
            ->values();

        return response()->json([
            'success' => true,
            'actas'   => $actas,
        ]);
    }

    /** Agrupa las filas de salidas_proyecto_* por número de acta. */
    private function actasDesdeSalidas(Proyecto $proyecto): Collection
    {
        $tabla = 'salidas_proyecto_'.$proyecto->tablaSuffix();

        if (! Schema::hasTable($tabla)) {
            return collect();
        }

        $numeros = DB::table($tabla)
            ->select('n_acta')
            ->whereNotNull('n_acta')
            ->where('n_acta', '!=', '')
            ->groupBy('n_acta')
            ->orderByRaw('MAX(id) DESC')
            ->limit(200)
            ->pluck('n_acta');

        if ($numeros->isEmpty()) {
            return collect();
        }

        return DB::table($tabla)
            ->whereIn('n_acta', $numeros)
            ->orderByDesc('id')
            ->get()
            ->groupBy('n_acta')
            ->map(function (Collection $items, $nActa) {
                $primero = $items->first();
                $items = $items->sortBy('id')->values();

                return [
                    'id'               => 'salida-'.$primero->id,
                    'n_acta'           => $nActa,
                    'fecha'            => $primero->fecha ? substr((string) $primero->fecha, 0, 10) : null,
                    'hora'             => $primero->hora ?? null,
                    'nombre'           => $primero->nombre,
                    'dni'              => $primero->dni ?? null,
                    'lugar'            => $primero->lugar,
                    'distrito'         => $primero->distrito,
                    'nombre_encargado' => $primero->nombre_encargado ?? null,
                    'persona_id'       => $primero->persona_id ?? null,
                    'tipo_uso'         => $primero->tipo_uso ?? null,
                    'estado'           => $items->contains(fn ($i) => ($i->estado ?? 'pendiente') !== 'aceptado')
                        ? 'pendiente'
                        : 'aceptado',
                    'source'           => 'salida',
                    'items'            => $items->map(fn ($i) => [
                        'producto'       => ($i->producto_label ?? null) ?: (($i->producto ?? null) ?: ($i->producto_code ?? null)),
                        'producto_code'  => $i->producto_code ?? null,
                        'producto_label' => $i->producto_label ?? null,
                        'um'             => $i->um ?? null,
                        'cantidad'       => (float) $i->cantidad,
                    ])->values(),
                ];
            })
            ->values();
    }

    /** POST /proyectos/{proyecto}/actas → guarda el acta y devuelve la URL para imprimirla. */
    public function store(StoreActaRequest $request, Proyecto $proyecto): JsonResponse
    {
        $datos = $request->validated();

        $acta = DB::transaction(function () use ($datos, $proyecto) {
            // El número se asigna aquí, bloqueando el proyecto: nunca se repite.
            $numero = $this->numeracion->siguiente($proyecto->id);

            $acta = Acta::create([
                'proyecto_id' => $proyecto->id,
                'anio'        => $numero['anio'],
                'numero'      => $numero['numero'],
                'n_acta'      => $numero['n_acta'],
                'fecha'       => $datos['fecha'],
                'hora'        => $datos['hora'] ?? null,
                'nombre'      => $datos['nombre'],
                'dni'         => $datos['dni'] ?? null,
                'lugar'       => $datos['lugar'],
                'distrito'    => $datos['distrito'],
                'tipo_uso'    => $datos['tipo_uso'] ?? null,
                'estado'      => 'emitida',
                'created_by'  => Auth::id(),
            ]);

            foreach (array_values($datos['items']) as $i => $item) {
                $acta->items()->create([
                    'orden'    => $i + 1,
                    'producto' => $item['producto'],
                    'um'       => $item['um'] ?? null,
                    'cantidad' => $item['cantidad'],
                ]);
            }

            return $acta;
        }, 3);

        return response()->json([
            'success'      => true,
            'id'           => $acta->id,
            'n_acta'       => $acta->n_acta,
            'url_imprimir' => route('proyectos.actas.imprimir', [$proyecto->id, $acta->id]) . '?auto=1',
        ], 201);
    }

    /** GET /proyectos/{proyecto}/actas/{acta}/imprimir → hoja A4 lista para imprimir o guardar como PDF. */
    public function imprimir(Proyecto $proyecto, Acta $acta): View
    {
        abort_unless($acta->proyecto_id === $proyecto->id, 404);

        $acta->load('items');

        return view('actas.imprimir', [
            'acta'     => $acta,
            'proyecto' => $proyecto,
            'org'      => config('actas.organizacion'),
            'tiposUso' => config('actas.tipos_uso'),
        ]);
    }
}
