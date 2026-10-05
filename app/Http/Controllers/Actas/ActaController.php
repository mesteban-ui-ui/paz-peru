<?php

namespace App\Http\Controllers\Actas;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActaRequest;
use App\Models\Acta;
use App\Models\Proyecto;
use App\Services\Actas\NumeracionActaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    /** GET /proyectos/{proyecto}/actas → lista para volver a imprimir. */
    public function index(Proyecto $proyecto): JsonResponse
    {
        $actas = Acta::where('proyecto_id', $proyecto->id)
            ->orderByDesc('anio')
            ->orderByDesc('numero')
            ->limit(200)
            ->get(['id', 'n_acta', 'fecha', 'nombre', 'lugar', 'distrito', 'estado']);

        return response()->json([
            'success' => true,
            'actas'   => $actas->map(fn (Acta $a) => [
                'id'          => $a->id,
                'n_acta'      => $a->n_acta,
                'fecha'       => $a->fecha?->format('Y-m-d'),
                'nombre'      => $a->nombre,
                'lugar'       => $a->lugar,
                'distrito'    => $a->distrito,
                'estado'      => $a->estado,
                'url_imprimir' => route('proyectos.actas.imprimir', [$proyecto->id, $a->id]),
            ]),
        ]);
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
