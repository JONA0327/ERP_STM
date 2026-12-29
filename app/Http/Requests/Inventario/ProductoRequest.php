<?php

namespace App\Http\Requests\Inventario;

use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Las reglas son estáticas porque la importación las aplica fila por fila. */
class ProductoRequest extends FormRequest
{
    private const DINERO = ['bail', 'nullable', 'regex:/^\d{1,10}(\.\d{1,4})?$/'];

    public function authorize(): bool
    {
        return $this->user()->can($this->route('producto') ? 'inventario.productos.editar' : 'inventario.productos.crear');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::normalizar($this->only('clave_unidad_sat', 'moneda_costo', 'moneda_precio', 'costo_compra', 'costo_compra_mxn')));
    }

    public function rules(): array
    {
        return [
            ...self::reglas($this->user()->can('inventario.costos.editar'), $this->route('producto')),
            ...$this->route('producto') ? ['version' => ['required', 'integer']] : [],
        ];
    }

    public function messages(): array
    {
        return self::mensajes();
    }

    public function attributes(): array
    {
        return Producto::ETIQUETAS;
    }

    /** Mayúsculas en claves; en pesos, el costo en pesos es el mismo costo. */
    public static function normalizar(array $datos): array
    {
        foreach (['clave_unidad_sat', 'moneda_costo', 'moneda_precio'] as $campo) {
            if (is_string($datos[$campo] ?? null)) {
                $datos[$campo] = mb_strtoupper($datos[$campo]);
            }
        }

        // Si solo viene uno de los dos, completa al otro; nunca borra el capturado.
        if (($datos['moneda_costo'] ?? null) === 'MXN') {
            $costo = $datos['costo_compra'] ?? $datos['costo_compra_mxn'] ?? null;

            if ($costo !== null) {
                $datos['costo_compra'] = $datos['costo_compra_mxn'] = $costo;
            }
        }

        return $datos;
    }

    /** Sin permiso de costos, esos campos no tienen regla: no entran en los datos validados. */
    public static function reglas(bool $conCostos, ?Producto $producto = null): array
    {
        $texto = ['nullable', 'string', 'max:255'];
        $nota = ['nullable', 'string', 'max:500'];

        $reglas = [
            'categoria' => ['bail', 'required', Rule::in(Producto::CATEGORIAS)],
            'no_parte' => ['bail', 'required', 'string', 'max:100', Rule::unique('productos')->ignore($producto)],
            'descripcion' => ['bail', 'required', 'string', 'max:255'],
            ...array_fill_keys(['tipo_equipo', 'familia', 'tamano_reductor', 'relacion', 'kw_motor', 'armazon_motor', 'polos_motor',
                'brida', 'diametro_salida', 'potencia_mecanica', 'potencia_termica'], $texto),
            'info_adicional_1' => $nota,
            'info_adicional_2' => $nota,
            'info_adicional_3' => $nota,
            'clave_prod_sat' => ['nullable', 'regex:/^\d{8}$/'],
            'clave_unidad_sat' => ['nullable', 'regex:/^[A-Z0-9]{2,3}$/'],
            'usa_lote' => ['boolean'],
            'usa_pedimento' => ['boolean'],
            'moneda_precio' => ['bail', 'nullable', 'required_with:precio_lista', Rule::in(Producto::MONEDAS)],
            'precio_lista' => self::DINERO,
        ];

        return $conCostos ? $reglas + [
            'moneda_costo' => ['bail', 'nullable', 'required_with:costo_compra,costo_compra_mxn', Rule::in(Producto::MONEDAS)],
            'costo_compra' => self::DINERO,
            'costo_compra_mxn' => self::DINERO,
        ] : $reglas;
    }

    public static function mensajes(): array
    {
        return [
            'required' => 'Falta :attribute.',
            'in' => ':attribute: ese valor no está en la lista.',
            'max.string' => ':attribute admite hasta :max caracteres.',
            'string' => ':attribute debe ser texto.',
            'boolean' => ':attribute es Sí o No.',
            'required_with' => 'Falta :attribute, porque capturaste un importe.',
            'no_parte.unique' => 'Ya existe un producto con ese número de parte.',
            'clave_prod_sat.regex' => 'Clave Prod SAT son 8 dígitos.',
            'clave_unidad_sat.regex' => 'Clave Unidad SAT son 2 o 3 letras o números.',
            'precio_lista.regex' => 'Precio Lista: número sin comas, hasta 4 decimales.',
            'costo_compra.regex' => 'Costo Compra: número sin comas, hasta 4 decimales.',
            'costo_compra_mxn.regex' => 'Costo Compra MXN: número sin comas, hasta 4 decimales.',
        ];
    }
}
