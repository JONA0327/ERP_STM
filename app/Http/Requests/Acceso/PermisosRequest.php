<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PermisosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('rol'));
    }

    public function rules(): array
    {
        return [
            'version' => ['bail', 'required', 'integer'],
            'completo' => ['required'],
            // Sin casillas marcadas no llega nada: significa quitar todo.
            'permisos' => ['array'],
            'permisos.*' => ['bail', 'string', Rule::in(array_keys(config('permisos')))],
        ];
    }

    public function messages(): array
    {
        return [
            'in' => 'Se recibió un permiso que no existe.',
            'completo.required' => 'El formulario llegó incompleto y no se guardó nada.',
        ];
    }
}
