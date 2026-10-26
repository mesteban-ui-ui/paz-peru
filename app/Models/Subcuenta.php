<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subcuenta extends Model
{
    protected $table = 'subcuentas';

    protected $fillable = [
        'cuenta_id',
        'nombre',
        'saldo_inicial',
        'saldo_actual',
        'descripcion',
    ];

    protected $casts = [
        'saldo_inicial' => 'decimal:2',
        'saldo_actual'  => 'decimal:2',
    ];

    /**
     * Se expone como atributo calculado para Inertia / JSON
     */
    protected $appends = ['saldo'];

    /**
     * Relación con cuenta general
     */
    public function cuenta()
    {
        return $this->belongsTo(CuentaGeneral::class, 'cuenta_id');
    }

    /**
     * Movimientos contables del fondo (libro mayor).
     * 👉 Fuente de verdad de los saldos.
     */
    public function movimientos()
    {
        return $this->hasMany(Movimiento::class, 'subcuenta_id')
            ->orderBy('numero')
            ->orderBy('id');
    }

    /**
     * Saldo real de la subcuenta.
     * 👉 Usa saldo_actual si existe
     * 👉 Si no hay movimientos aún, usa saldo_inicial
     */
    public function getSaldoAttribute()
    {
        if (!is_null($this->saldo_actual)) {
            return $this->saldo_actual;
        }

        return $this->saldo_inicial ?? 0;
    }

    /**
     * Última fecha con movimiento del fondo (para el listado).
     * El controlador la inyecta ya calculada para evitar N+1.
     */
    public function getUltimaActividadAttribute($value = null)
    {
        return $value ?? $this->movimientos()->max('fecha_operacion');
    }
}
