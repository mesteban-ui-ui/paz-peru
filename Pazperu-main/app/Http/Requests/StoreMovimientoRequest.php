<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cuenta_general_id' => 'required|exists:cuentas_generales,id',
            'fecha_operacion' => 'required|date',
            'medio_pago' => 'nullable|string',
            'descripcion' => 'required|string',
            'comentario' => 'nullable|string',
            'deudor' => 'nullable|numeric|min:0',
            'acreedor' => 'nullable|numeric|min:0',
            'subcuenta_id' => 'nullable|exists:subcuentas,id',
            'es_pendiente' => 'nullable|boolean',
            'movimiento_pendiente_id' => 'nullable|exists:movimientos,id',
        ];
    }
}
