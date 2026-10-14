<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Http\Request;

class ProyectoController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN _]+$/u'],
            'estado' => 'required|in:En Proceso,Pausado,Terminado',
            'descripcion' => 'nullable|string',
            'fecha_inicio' => 'required|date',
        ]);

        // Guardar el proyecto
        $proyecto = Proyecto::create([
            'nombre' => $request->nombre,
            'estado' => $request->estado,
            'descripcion' => $request->descripcion,
            'fecha_inicio' => $request->fecha_inicio,
            'fecha_fin' => $request->estado === 'Terminado' ? now() : null,
        ]);

        // Normalizar el nombre para usar en tablas
        ProyectoTablasService::ensure($proyecto);

        return redirect()->back()->with('success', 'Proyecto y tablas creados correctamente.');
    }

    public function index()
    {
        $proyectos = Proyecto::all();

        return inertia('Proyecto', [
            'proyectos' => $proyectos,
        ]);
    }
}
