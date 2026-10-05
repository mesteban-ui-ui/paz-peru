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
        'created_by',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ActaItem::class)->orderBy('orden')->orderBy('id');
    }
}
