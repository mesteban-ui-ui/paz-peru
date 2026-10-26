<?php

namespace App\Services\Salidas;

use App\Models\Acta;
use App\Models\Proyecto;
use App\Models\Salida;
use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class SalidaActaService
{
    public function partesActa(string $nActa): array
    {
        if (! preg_match('/^AE\s*-\s*(\d+)\s*-\s*(\d{4})$/', trim($nActa), $m)) {
            throw new InvalidArgumentException('El número de acta no tiene el formato AE - número - año.');
        }

        return [
            'anio' => (int) $m[2],
            'numero' => (int) $m[1],
        ];
    }

    public function crearCabecera(Proyecto $proyecto, array $item, ?int $personaId, ?int $createdBy = null): Salida
    {
        $this->partesActa((string) ($item['n_acta'] ?? ''));

        return Salida::create([
            'proyecto_id' => $proyecto->id,
            'n_acta' => trim((string) $item['n_acta']),
            'persona_id' => $personaId,
            'nombre_encargado' => $item['nombre_encargado'] ?? null,
            'nombre' => trim((string) ($item['nombre'] ?? '')),
            'nombres' => $this->limpiar($item['nombres'] ?? null),
            'apellidos' => $this->limpiar($item['apellidos'] ?? null),
            'dni' => $this->limpiar($item['dni'] ?? null),
            'lugar' => $item['lugar'] ?? null,
            'distrito' => $item['distrito'] ?? null,
            'fecha' => $item['fecha'] ?? now()->toDateString(),
            'hora' => $item['hora'] ?? null,
            'tipo_uso' => $item['tipo_uso'] ?? null,
            'estado' => 'pendiente',
            'created_by' => $createdBy,
        ]);
    }

    public function actualizarCabecera(Salida $salida, array $item, ?int $personaId): void
    {
        $this->partesActa((string) ($item['n_acta'] ?? $salida->n_acta));

        $salida->update([
            'n_acta' => trim((string) ($item['n_acta'] ?? $salida->n_acta)),
            'persona_id' => $personaId,
            'nombre_encargado' => $item['nombre_encargado'] ?? $salida->nombre_encargado,
            'nombre' => trim((string) ($item['nombre'] ?? $salida->nombre)),
            'nombres' => $this->limpiar($item['nombres'] ?? $salida->nombres),
            'apellidos' => $this->limpiar($item['apellidos'] ?? $salida->apellidos),
            'dni' => $this->limpiar($item['dni'] ?? $salida->dni),
            'lugar' => $item['lugar'] ?? $salida->lugar,
            'distrito' => $item['distrito'] ?? $salida->distrito,
            'fecha' => $item['fecha'] ?? $salida->fecha,
            'hora' => $item['hora'] ?? $salida->hora,
            'tipo_uso' => $item['tipo_uso'] ?? $salida->tipo_uso,
        ]);
    }

    public function crearActa(Salida $salida, array $items): Acta
    {
        $partes = $this->partesActa($salida->n_acta);

        $acta = Acta::create([
            'proyecto_id' => $salida->proyecto_id,
            'anio' => $partes['anio'],
            'numero' => $partes['numero'],
            'n_acta' => $salida->n_acta,
            'fecha' => $salida->fecha ?? now()->toDateString(),
            'hora' => $salida->hora,
            'nombre' => $salida->nombre ?: trim(($salida->nombres ?? '').' '.($salida->apellidos ?? '')),
            'dni' => $salida->dni,
            'lugar' => $salida->lugar ?? '',
            'distrito' => $salida->distrito ?? '',
            'tipo_uso' => $salida->tipo_uso,
            'estado' => 'emitida',
            'salida_id' => $salida->id,
            'vinculo_origen' => 'manual',
            'vinculo_confirmado' => true,
            'created_by' => $salida->created_by,
        ]);

        $this->reemplazarItems($acta, $items);

        return $acta->fresh(['items']);
    }

    public function sincronizarActa(Salida $salida): ?Acta
    {
        $acta = Acta::where('salida_id', $salida->id)
            ->where('n_acta', $salida->n_acta)
            ->first()
            ?? Acta::where('salida_id', $salida->id)
                ->where('estado', 'emitida')
                ->first()
            ?? Acta::where('salida_id', $salida->id)->first();

        if (! $acta) {
            return null;
        }

        $partes = $this->partesActa($salida->n_acta);

        $acta->update([
            'anio' => $partes['anio'],
            'numero' => $partes['numero'],
            'n_acta' => $salida->n_acta,
            'fecha' => $salida->fecha ?? $acta->fecha,
            'hora' => $salida->hora,
            'nombre' => $salida->nombre ?: trim(($salida->nombres ?? '').' '.($salida->apellidos ?? '')),
            'dni' => $salida->dni,
            'lugar' => $salida->lugar ?? $acta->lugar,
            'distrito' => $salida->distrito ?? $acta->distrito,
            'tipo_uso' => $salida->tipo_uso,
        ]);

        $this->reemplazarItems($acta, $this->itemsDeSalida($salida));

        return $acta->fresh(['items']);
    }

    public function numeroOcupado(int $proyectoId, string $nActa, ?int $exceptoActaId = null): bool
    {
        $partes = $this->partesActa($nActa);

        return Acta::where('proyecto_id', $proyectoId)
            ->where('anio', $partes['anio'])
            ->where('numero', $partes['numero'])
            ->when($exceptoActaId, fn ($query) => $query->where('id', '!=', $exceptoActaId))
            ->exists();
    }

    public function marcarAnulada(Salida $salida, string $motivo): void
    {
        $salida->update(['estado' => 'anulada']);

        Acta::where('salida_id', $salida->id)->update([
            'estado' => 'anulada',
            'motivo_anulacion' => $motivo,
        ]);
    }

    public function itemsDeSalida(Salida $salida): Collection
    {
        $proyecto = $salida->proyecto;
        if (! $proyecto) {
            return collect();
        }

        $tabla = 'salidas_proyecto_'.$proyecto->tablaSuffix();
        if (! Schema::hasTable($tabla)) {
            return collect();
        }

        return DB::table($tabla)
            ->where('salida_id', $salida->id)
            ->orderBy('id')
            ->get()
            ->values();
    }

    private function reemplazarItems(Acta $acta, iterable $items): void
    {
        $acta->items()->delete();

        $orden = 1;
        foreach ($items as $item) {
            $datos = (array) $item;
            $acta->items()->create([
                'orden' => $orden++,
                'producto' => $datos['producto_label'] ?? $datos['producto'] ?? $datos['producto_code'] ?? 'Producto',
                'um' => $datos['um'] ?? null,
                'cantidad' => $datos['cantidad'] ?? 0,
            ]);
        }
    }

    private function limpiar(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }
}
