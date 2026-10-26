<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'fecha'    => ['required', 'date'],
            'hora'     => ['nullable', 'date_format:H:i'],
            'nombre'   => ['required', 'string', 'max:150'],
            'dni'      => ['nullable', 'string', 'max:15'],
            'lugar'    => ['required', 'string', 'max:150'],
            'distrito' => ['required', 'string', 'max:150'],
            'tipo_uso' => ['nullable', Rule::in(array_keys(config('actas.tipos_uso')))],
            'salida_id' => ['nullable', 'integer', 'min:1'],

            'items'            => ['required', 'array', 'min:1', 'max:200'],
            'items.*.producto' => ['required', 'string', 'max:255'],
            'items.*.um'       => ['nullable', 'string', 'max:30'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'            => 'Agrega al menos un producto al acta.',
            'items.min'                 => 'Agrega al menos un producto al acta.',
            'items.*.producto.required' => 'Cada fila necesita un producto.',
            'items.*.cantidad.gt'       => 'La cantidad debe ser mayor que cero.',
        ];
    }
}
