<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha_operacion' => 'required|date',
            'medio_pago' => 'nullable|string',
            'descripcion' => 'required|string',
            'comentario' => 'nullable|string',
            'deudor' => 'nullable|numeric',
            'acreedor' => 'nullable|numeric',
            'subcuenta_id' => 'nullable|exists:subcuentas,id',
            'es_pendiente' => 'nullable|boolean',
            'movimiento_pendiente_id' => 'nullable|exists:movimientos,id',
        ];
    }
}
