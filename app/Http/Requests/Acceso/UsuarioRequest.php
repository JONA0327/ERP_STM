<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->route('usuario');

        return $usuario ? $this->user()->can('update', $usuario) : $this->user()->can('acceso.usuarios.crear');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower($this->email)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255'],
            // Incluye las cuentas eliminadas: su correo no se reutiliza.
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($this->route('usuario'))],
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'Ya existe una cuenta con ese correo.'];
    }

    public function attributes(): array
    {
        return ['name' => 'nombre', 'email' => 'correo'];
    }
}
