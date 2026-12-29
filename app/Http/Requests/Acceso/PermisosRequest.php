<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PermisosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('rol')
            ? $this->user()->can('update', $this->route('rol'))
            : $this->user()->can('asignarPermisos', $this->route('usuario'));
    }

    public function rules(): array
    {
        return [
            // Lo que había al abrir el formulario: versión del rol o huella de los adicionales.
            ...($this->route('rol') ? ['version' => ['bail', 'required', 'integer']] : ['huella' => ['bail', 'required', 'string']]),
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
