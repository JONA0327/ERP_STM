<?php

namespace App\Http\Requests\Acceso;

use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class RolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->route('rol') || $this->user()->can('update', $this->route('rol'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => Str::squish($this->input('nombre'))]);
        }
    }

    /** 'activo' y 'clave' no se aceptan aquí. */
    public function rules(): array
    {
        return [
            'nombre' => ['bail', 'required', 'string', 'max:100', function (string $campo, string $valor, Closure $fallar) {
                $repetido = Role::whereRaw('lower(nombre) = ?', [mb_strtolower($valor)])
                    ->when($this->route('rol'), fn ($consulta, $rol) => $consulta->whereKeyNot($rol->id))
                    ->exists();

                if ($repetido) {
                    $fallar('Ya existe un rol con ese nombre.');
                }
            }],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['nombre.required' => 'Escribe el nombre del rol.', 'max' => 'El campo :attribute admite hasta :max caracteres.'];
    }
}
