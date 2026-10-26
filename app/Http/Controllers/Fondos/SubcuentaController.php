<?php

namespace App\Http\Controllers\Fondos;

use App\Models\Subcuenta;
use App\Http\Controllers\Controller;
use App\Models\CuentaGeneral;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use App\Models\Movimiento;
use Illuminate\Support\Facades\DB;
use App\Services\SaldosService;

class SubcuentaController extends Controller
{
    /**
     * LISTA DE FONDOS
     * 👉 ORDENADOS por la cuenta principal (NO por fecha)
     */
    /**
     * Fondos de UNA cuenta específica (antes vivía como closure en routes/web.php).
     */
    public function porCuenta($id)
    {
        $cuenta = CuentaGeneral::findOrFail($id);
        $fondos = $this->fondosListos(
            Subcuenta::withCount('movimientos')
                ->where('cuenta_id', $id)
                ->orderBy('id')
                ->get()
        );

        return Inertia::render('Fondos/Index', [
            "cuenta" => [
                'id' => $cuenta->id,
                'nombre' => $cuenta->nombre,
                'descripcion' => $cuenta->descripcion,
                'saldo_inicial' => floatval($cuenta->saldo_inicial ?? 0),
                'saldo_actual' => SaldosService::obtenerSaldoActualCuenta($id),
            ],
            "fondos" => $fondos,
        ]);
    }
    public function index()
    {
        $fondos = $this->fondosListos(
            Subcuenta::with('cuenta')
                ->withCount('movimientos')
                ->orderBy('cuenta_id', 'asc') // orden de la cuenta principal
                ->orderBy('id', 'asc')        // orden interno estable
                ->get()
        );

        return Inertia::render("Fondos/Index", [
            "fondos" => $fondos,
        ]);
    }

    /**
     * Enriquece una colección de fondos con los saldos y la última actividad,
     * calculados desde el libro contable (`movimientos`) en 2 consultas.
     *
     * 👉 El `saldo_actual` que se devuelve es EXACTAMENTE el mismo que muestra
     *    el detalle del fondo, porque ambos salen de SaldosService.
     */
    private function fondosListos($fondos)
    {
        if ($fondos->isEmpty()) {
            return $fondos;
        }

        $ids = $fondos->pluck('id')->all();

        $saldos = SaldosService::obtenerSaldosSubcuentasPorLote($ids);

        $ultimas = DB::table('movimientos')
            ->whereIn('subcuenta_id', $ids)
            ->groupBy('subcuenta_id')
            ->selectRaw('subcuenta_id, MAX(fecha_operacion) AS ultima_fecha')
            ->pluck('ultima_fecha', 'subcuenta_id')
            ->map(fn ($fecha) => $fecha ? Carbon::parse($fecha)->format('Y-m-d') : null);

        $fondos->each(function ($fondo) use ($saldos, $ultimas) {
            $fondo->setAttribute('saldo_actual', $saldos[$fondo->id] ?? 0.0);
            $fondo->setAttribute('ultima_actividad', $ultimas[$fondo->id] ?? null);
        });

        return $fondos;
    }

    /**
     * FORM CREAR
     */
    public function create()
    {
        return Inertia::render("Fondos/Create", [
            "cuentas" => CuentaGeneral::orderBy('id', 'asc')->get(),
        ]);
    }

    /**
     * DETALLE DE UN FONDO
     * 👉 Movimientos ordenados por ID (orden real)
     */
    public function show($id)
    {
        $subcuenta = Subcuenta::with('cuenta')->findOrFail($id);

        // Movimientos SOLO de esta subcuenta
        // ❌ NO por fecha
        // ✅ Por ID (orden lógico)
        $movimientos = Movimiento::where('subcuenta_id', $id)
            ->orderBy('numero')
            ->orderBy('id')
            ->get();

        // 👉 Mismo cálculo que el listado (SaldosService) => nunca discrepan.
        $subcuenta->setAttribute(
            'saldo_actual',
            SaldosService::obtenerSaldoActualSubcuenta($id)
        );

        return Inertia::render('Subcuentas/Show', [
            'subcuenta' => $subcuenta,
            'movimientos' => $movimientos,
        ]);
    }

    /**
     * GUARDAR
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            "cuenta_id"      => "required|exists:cuentas_generales,id",
            "nombre"         => "required|string",
            "saldo_inicial"  => "required|numeric",
            "descripcion"    => "nullable|string",
        ]);

        return DB::transaction(function () use ($data) {

            // Crear subcuenta
            // 👉 saldo_actual arranca igual al inicial: el saldo inicial es un
            //    dato de apertura, NO un asiento, por eso no se duplica.
            $sub = Subcuenta::create([
                "cuenta_id"     => $data["cuenta_id"],
                "nombre"        => $data["nombre"],
                "saldo_inicial" => $data["saldo_inicial"],
                "saldo_actual"  => $data["saldo_inicial"],
                "descripcion"   => $data["descripcion"] ?? null,
            ]);

            return redirect()->route("fondos.index");
        });
    }

    /**
     * EDITAR
     */
    public function edit($id)
    {
        return Inertia::render("Fondos/Edit", [
            "fondo"   => Subcuenta::findOrFail($id),
            "cuentas" => CuentaGeneral::orderBy('id', 'asc')->get(),
        ]);
    }

    /**
     * ACTUALIZAR
     */
    public function update(Request $request, $id)
    {
        $sub = Subcuenta::findOrFail($id);

        $data = $request->validate([
            "cuenta_id"   => "required|exists:cuentas_generales,id",
            "nombre"      => "required|string",
            "descripcion" => "nullable|string",
        ]);

        $sub->update($data);

        return redirect()->route("fondos.index");
    }
    public function detalle($id)
    {
        $movimientos = Movimiento::where('cuenta_general_id', $id)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get()
            ->values(); // IMPORTANTE

        return Inertia::render('Fondos/Detalle', [
            'movimientos' => $movimientos,
        ]);
    }

    /**
     * BORRAR
     */
    public function destroy($id)
    {
        Subcuenta::findOrFail($id)->delete();
        return redirect()->route("fondos.index");
    }

    /**
     * RECALCULAR SALDOS DE TODOS LOS FONDOS
     * 👉 Recalcula `subcuentas.saldo_actual` desde el libro contable (`movimientos`),
     *    que es la misma fuente que usa el listado y el detalle.
     */
    public function recalcularSaldos()
    {
        $ids = Subcuenta::pluck('id')->all();

        foreach ($ids as $id) {
            SaldosService::recalcularSubcuenta($id);
        }

        return redirect()
            ->route('fondos.index')
            ->with('success', 'Saldos de ' . count($ids) . ' fondo(s) recalculados correctamente.');
    }
}
