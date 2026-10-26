<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Acta extends Model
{
    protected $fillable = [
        'proyecto_id',
        'anio',
        'numero',
        'n_acta',
        'fecha',
        'hora',
        'nombre',
        'dni',
        'lugar',
        'distrito',
        'tipo_uso',
        'estado',
        'salida_id',
        'vinculo_origen',
        'vinculo_confirmado',
        'motivo_anulacion',
        'acta_canonica_id',
        'created_by',
    ];

    protected $casts = [
        'fecha' => 'date',
        'vinculo_confirmado' => 'boolean',
    ];

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ActaItem::class)->orderBy('orden')->orderBy('id');
    }

    public function salida(): BelongsTo
    {
        return $this->belongsTo(Salida::class);
    }

    public function actaCanonica(): BelongsTo
    {
        return $this->belongsTo(self::class, 'acta_canonica_id');
    }
}
