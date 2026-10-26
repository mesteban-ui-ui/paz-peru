<?php

namespace App\Http\Controllers\Actas;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActaRequest;
use App\Models\Acta;
use App\Models\Proyecto;
use App\Models\Salida;
use App\Services\Actas\NumeracionActaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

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

    /** GET /proyectos/{proyecto}/actas → actas persistidas con filtros y paginación opcional. */
    public function index(Request $request, Proyecto $proyecto): JsonResponse
    {
        $query = Acta::where('proyecto_id', $proyecto->id)
            ->with(['items', 'salida:id,n_acta,estado']);

        $buscar = trim((string) $request->input('q', ''));
        if ($buscar !== '') {
            $query->where(function (Builder $sub) use ($buscar) {
                $like = '%'.$buscar.'%';
                $sub->where('n_acta', 'like', $like)
                    ->orWhere('nombre', 'like', $like)
                    ->orWhere('dni', 'like', $like)
                    ->orWhere('lugar', 'like', $like)
                    ->orWhere('distrito', 'like', $like)
                    ->orWhere('tipo_uso', 'like', $like)
                    ->orWhereHas('salida', fn (Builder $s) => $s->where('n_acta', 'like', $like))
                    ->orWhereHas('items', fn (Builder $i) => $i->where('producto', 'like', $like));
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        if ($request->input('origen') === 'salida') {
            $query->whereNotNull('salida_id');
        } elseif ($request->input('origen') === 'acta') {
            $query->whereNull('salida_id');
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->input('fecha_desde'));
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->input('fecha_hasta'));
        }

        $query->orderByDesc('created_at')->orderByDesc('id');

        $paginar = $request->has('page') || $request->has('per_page');
        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));

        if ($paginar) {
            $pagina = $query->paginate($perPage)->withQueryString();
            $coleccion = $pagina->getCollection();
        } else {
            $pagina = null;
            $coleccion = $query->limit(200)->get();
        }

        $actas = $coleccion->map(fn (Acta $a) => [
            'id'           => $a->id,
            'n_acta'       => $a->n_acta,
            'fecha'        => $a->fecha?->format('Y-m-d'),
            'created_at'   => $a->created_at?->toDateTimeString(),
            'hora'         => $a->hora ? substr((string) $a->hora, 0, 5) : null,
            'nombre'       => $a->nombre,
            'nombres'      => $a->nombres,
            'apellidos'    => $a->apellidos,
            'nombre_encargado' => $a->nombre_encargado,
            'dni'          => $a->dni,
            'lugar'        => $a->lugar,
            'distrito'     => $a->distrito,
            'tipo_uso'     => $a->tipo_uso,
            'estado'       => $a->estado,
            'salida_id'    => $a->salida_id,
            'salida_n_acta' => $a->salida?->n_acta,
            'source'       => $a->salida_id ? 'salida' : 'acta',
            'items'        => $a->items->map(fn ($i) => [
                'producto' => $i->producto,
                'um'       => $i->um,
                'cantidad' => (float) $i->cantidad,
            ])->values(),
            'url_imprimir' => route('proyectos.actas.imprimir', [$proyecto->id, $a->id]),
        ])->values();

        return response()->json([
            'success' => true,
            'actas'   => $actas,
            'meta'    => [
                'total'        => $pagina?->total() ?? $actas->count(),
                'current_page' => $pagina?->currentPage() ?? 1,
                'last_page'    => $pagina?->lastPage() ?? 1,
                'per_page'     => $pagina?->perPage() ?? $actas->count(),
            ],
        ]);
    }

    /** GET /proyectos/{proyecto}/actas/panel → pantalla de gestión de actas. */
    public function panel(Proyecto $proyecto): Response
    {
        return Inertia::render('Actas/Index', [
            'proyecto' => $proyecto,
        ]);
    }

    /** POST /proyectos/{proyecto}/actas → guarda el acta y devuelve la URL para imprimirla. */
    public function store(StoreActaRequest $request, Proyecto $proyecto): JsonResponse
    {
        $datos = $request->validated();
        $salidaId = $datos['salida_id'] ?? null;

        if ($salidaId !== null) {
            $salida = Salida::where('id', $salidaId)
                ->where('proyecto_id', $proyecto->id)
                ->first();

            if (! $salida) {
                throw ValidationException::withMessages([
                    'salida_id' => 'La salida seleccionada no pertenece a este proyecto.',
                ]);
            }

            if (Acta::where('proyecto_id', $proyecto->id)->where('salida_id', $salidaId)->exists()) {
                throw ValidationException::withMessages([
                    'salida_id' => 'Esta salida ya tiene un acta vinculada.',
                ]);
            }
        }

        $acta = DB::transaction(function () use ($datos, $proyecto, $salidaId) {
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
                'salida_id'   => $salidaId,
                'vinculo_origen' => $salidaId ? 'manual' : null,
                'vinculo_confirmado' => $salidaId !== null,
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

    /** PATCH /proyectos/{proyecto}/actas/{acta}/desvincular → quita el vínculo sin borrar el acta. */
    public function desvincular(Proyecto $proyecto, Acta $acta): JsonResponse
    {
        abort_unless($acta->proyecto_id === $proyecto->id, 404);

        if ($acta->salida_id === null) {
            return response()->json([
                'success' => false,
                'message' => 'El acta no está vinculada a una salida.',
            ], 422);
        }

        $acta->update([
            'salida_id' => null,
            'vinculo_origen' => 'desvinculado',
            'vinculo_confirmado' => false,
        ]);

        return response()->json(['success' => true]);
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
