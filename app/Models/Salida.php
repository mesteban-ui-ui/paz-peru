<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Salida extends Model
{
    protected $fillable = [
        'proyecto_id',
        'n_acta',
        'persona_id',
        'nombre_encargado',
        'nombre',
        'nombres',
        'apellidos',
        'dni',
        'lugar',
        'distrito',
        'fecha',
        'hora',
        'tipo_uso',
        'estado',
        'created_by',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    public function acta(): HasOne
    {
        return $this->hasOne(Acta::class);
    }
}