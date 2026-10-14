<?php

namespace App\Models;

use App\Services\Proyectos\ProyectoTablasService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Proyecto extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'estado',
        'descripcion',
        'fecha_inicio',
        'fecha_fin',
    ];

    protected static function booted(): void
    {
        static::creating(function (Proyecto $proyecto) {
            if (empty($proyecto->table_suffix)) {
                $proyecto->table_suffix = ProyectoTablasService::uniqueSuffix($proyecto->nombre);
            }
        });
    }

    /**
     * Sufijo inmutable que identifica las tablas dinámicas del proyecto.
     * Se fija al crear y NO cambia al renombrar.
     */
    public function tablaSuffix(): string
    {
        return $this->table_suffix ?: ProyectoTablasService::suffix($this->nombre);
    }

    public static function findByIdOrName(string|int $value): self
    {
        $query = static::query();

        if (is_numeric($value)) {
            $query->where('id', (int) $value);
        } else {
            $query->where('nombre', $value);
        }

        return $query->firstOrFail();
    }

    // Relación con Inventario
    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'proyecto_id');
    }

    // Relación con Salida
    public function salidas()
    {
        return $this->hasMany(Salida::class, 'proyecto_id');
    }
}