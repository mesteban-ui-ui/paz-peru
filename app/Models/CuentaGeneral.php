<?php

namespace App\Models;

use App\Services\SaldosService;
use Illuminate\Database\Eloquent\Model;

class CuentaGeneral extends Model
{
    protected $table = 'cuentas_generales';

    protected $fillable = [
        'nombre',
        'descripcion',
        'saldo_inicial',
    ];

    protected $casts = [
        'saldo_inicial' => 'decimal:2',
    ];

    // 👇 Ya NO se auto-calcula en cada carga (evita una consulta extra por cuenta).
    //    Cuando de verdad necesites el saldo, usa $cuenta->saldo (el accesor de abajo)
    //    o, para varias cuentas a la vez, SaldosService::obtenerSaldosPorLote().

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class, 'cuenta_general_id')
            ->orderBy('numero')   // 👈 mismo orden contable que SaldosService: numero, id
            ->orderBy('id');
    }

    public function subcuentas()
    {
        return $this->hasMany(Subcuenta::class, 'cuenta_id');
    }

    /**
     * Saldo actual real, calculado igual que en toda la app (SaldosService).
     * Antes tomaba el `saldo` del último movimiento por fecha_operacion,
     * lo que podía no coincidir con el orden contable oficial (numero, id).
     */
    public function getSaldoAttribute()
    {
        return SaldosService::obtenerSaldoActualCuenta($this->id);
    }
}
