<?php

namespace App\Http\Controllers\Catalogos;

use App\Actions\Catalogos\AdministrarCatalogos;
use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\Proveedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProveedorController extends Controller
{
    public function index(Request $request): View
    {
        $texto = fn (string $campo) => is_string($request->query($campo)) ? trim($request->query($campo)) : '';
        [$q, $moneda] = [$texto('q'), $texto('moneda')];

        return view('catalogos.proveedores.index', [
            'q' => $q,
            'moneda' => $moneda,
            'proveedores' => $request->user()->can('catalogos.proveedores.consultar')
                ? Proveedor::query()
                    ->when($q !== '', fn ($consulta) => $consulta->where('nombre', 'like', "%$q%"))
                    ->when($moneda !== '', fn ($consulta) => $consulta->where('moneda_base', $moneda))
                    ->orderBy('nombre')->orderBy('id')->paginate(20)->withQueryString()
                : null,
        ]);
    }

    public function show(int $proveedor): View
    {
        return view('catalogos.proveedores.show', ['proveedor' => Proveedor::findOrFail($proveedor)]);
    }

    public function create(): View
    {
        return view('catalogos.proveedores.form', ['proveedor' => new Proveedor]);
    }

    public function edit(int $proveedor): View
    {
        return view('catalogos.proveedores.form', ['proveedor' => Proveedor::findOrFail($proveedor)]);
    }

    public function guardar(Request $request, AdministrarCatalogos $catalogos, ?int $proveedor = null): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:200'],
            'moneda_base' => ['required', Rule::in(Producto::MONEDAS)],
        ], ['required' => 'Falta :attribute.', 'in' => ':attribute: ese valor no está en la lista.'], ['nombre' => 'Nombre', 'moneda_base' => 'Moneda base']);
        $envio = $request->validate(['envio' => ['nullable', 'uuid']])['envio'] ?? null;
        $catalogos->guardarProveedor($request->user(), $proveedor, $datos, $envio);

        return to_route('catalogos.proveedores')->with('estado', 'Proveedor guardado.');
    }

    public function destroy(Request $request, int $proveedor, AdministrarCatalogos $catalogos): RedirectResponse
    {
        $catalogos->eliminar($request->user(), 'proveedores', $proveedor);

        return to_route('catalogos.proveedores')->with('estado', 'Proveedor eliminado.');
    }
}
