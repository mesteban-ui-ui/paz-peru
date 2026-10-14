<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Support\Facades\DB;

class InventarioSalidaController extends Controller
{
    public function show($id)
    {
        $proyecto = Proyecto::findOrFail($id);

        ProyectoTablasService::ensure($proyecto);

        $suffix = $proyecto->tablaSuffix();

        $tablaInventario = 'inventario_proyecto_'.$suffix;
        $tablaSalidas = 'salidas_proyecto_'.$suffix;
        $tablaAmcaja = 'am_caja_proyecto_'.$suffix;
        $tablaAmbanco = 'am_banco_proyecto_'.$suffix;
        $tablaEasy = 'easy_proyecto_'.$suffix;

        $inventarios = DB::table($tablaInventario)->orderBy('fecha', 'asc')->get();
        $salidas = DB::table($tablaSalidas)->orderBy('fecha', 'asc')->get();
        $Amcaja = DB::table($tablaAmcaja)->orderBy('fecha', 'asc')->orderBy('orden')->get();
        $Ambanco = DB::table($tablaAmbanco)->orderBy('fecha', 'asc')->orderBy('orden')->get();
        $tablaEasy = DB::table($tablaEasy)->orderBy('created_at', 'asc')->get();

        // Cambia 'InventarioSalidas' por el nuevo componente organizado
        return inertia('ProyectosMovimientos/Show/ProyectoMovimientosShow', [
            'proyecto' => $proyecto,
            'inventarios' => $inventarios,
            'salidas' => $salidas,
            'caja' => $Amcaja,
            'banco' => $Ambanco,
            'easy' => $tablaEasy,
        ]);
    }
}
