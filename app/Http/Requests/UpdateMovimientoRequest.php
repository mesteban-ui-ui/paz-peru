<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'fecha_operacion' => ['required', 'date'],
            'descripcion' => ['required', 'string'],
            'comentario' => ['nullable', 'string'],
            'deudor' => ['nullable', 'numeric'],
            'acreedor' => ['nullable', 'numeric'],
            'medio_pago' => ['nullable', 'string', 'max:50'],
            'subcuenta_id' => ['nullable', 'integer', 'exists:subcuentas,id'],
            'es_pendiente' => ['nullable', 'boolean'],
            'movimiento_pendiente_id' => ['nullable', 'integer', 'exists:movimientos,id'],
        ];
    }
}
