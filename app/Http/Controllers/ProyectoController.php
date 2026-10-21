<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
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

    /**
     * Cambia el estado de un proyecto (solo admin).
     */
    public function updateEstado(Request $request, Proyecto $proyecto)
    {
        $datos = $request->validate([
            'estado' => ['required', 'string', 'in:En Proceso,Pausado,Terminado'],
        ]);

        $estadoAnterior = $proyecto->estado;

        if ($estadoAnterior === $datos['estado']) {
            return response()->json([
                'ok' => true,
                'message' => 'El proyecto ya está en ese estado.',
                'proyecto' => $this->serialize($proyecto),
            ]);
        }

        $proyecto->estado = $datos['estado'];

        if ($datos['estado'] === 'Terminado') {
            if (! $proyecto->fecha_fin) {
                $proyecto->fecha_fin = now();
            }
        } elseif ($estadoAnterior === 'Terminado') {
            $proyecto->fecha_fin = null;
        }

        $proyecto->save();

        try {
            ActivityLog::create([
                'user_id' => $request->user()?->id,
                'action' => 'update',
                'model' => 'proyectos',
                'model_id' => $proyecto->id,
                'changes' => [
                    'old' => ['estado' => $estadoAnterior],
                    'new' => ['estado' => $proyecto->estado],
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Estado del proyecto actualizado.',
            'proyecto' => $this->serialize($proyecto),
        ]);
    }

    /**
     * Cambia la descripción de un proyecto (solo admin).
     */
    public function updateDescripcion(Request $request, Proyecto $proyecto)
    {
        $datos = $request->validate([
            'descripcion' => ['nullable', 'string', 'max:2000'],
        ]);

        $descripcion = trim($datos['descripcion'] ?? '');
        $anterior = $proyecto->descripcion;

        $proyecto->descripcion = $descripcion !== '' ? $descripcion : null;
        $proyecto->save();

        try {
            ActivityLog::create([
                'user_id' => $request->user()?->id,
                'action' => 'update',
                'model' => 'proyectos',
                'model_id' => $proyecto->id,
                'changes' => [
                    'old' => ['descripcion' => $anterior],
                    'new' => ['descripcion' => $proyecto->descripcion],
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Descripción actualizada.',
            'proyecto' => $this->serialize($proyecto),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serialize(Proyecto $proyecto): array
    {
        return [
            'id' => $proyecto->id,
            'nombre' => $proyecto->nombre,
            'estado' => $proyecto->estado,
            'descripcion' => $proyecto->descripcion,
            'fecha_inicio' => $proyecto->fecha_inicio,
            'fecha_fin' => $proyecto->fecha_fin,
        ];
    }
}
