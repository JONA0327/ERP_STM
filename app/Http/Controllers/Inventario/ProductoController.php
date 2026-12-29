<?php

namespace App\Http\Controllers\Inventario;

use App\Actions\Inventario\AdministrarProductos;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\ProductoRequest;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductoController extends Controller
{
    public function index(Request $request): View
    {
        $texto = fn (string $campo) => is_string($request->query($campo)) ? $request->query($campo) : '';
        $filtros = ['q' => $texto('q'), 'categoria' => $texto('categoria'), 'familia' => $texto('familia'), 'estado' => $texto('estado')];
        $consulta = $request->user()->can('inventario.productos.consultar');

        return view('inventario.productos.index', [
            ...$filtros,
            'familias' => $consulta ? $this->usados('familia') : [],
            'productos' => $consulta ? Producto::query()
                ->when($filtros['q'] !== '', fn ($q) => $q->where(fn ($q) => $q->where('no_parte', 'like', "%{$filtros['q']}%")->orWhere('descripcion', 'like', "%{$filtros['q']}%")))
                ->when($filtros['categoria'] !== '', fn ($q) => $q->where('categoria', $filtros['categoria']))
                ->when($filtros['familia'] !== '', fn ($q) => $q->where('familia', $filtros['familia']))
                ->when($filtros['estado'] === 'activo', fn ($q) => $q->where('activo', true))
                ->when($filtros['estado'] === 'inactivo', fn ($q) => $q->where('activo', false))
                ->orderBy('no_parte')->paginate(20)->withQueryString() : null,
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new Producto);
    }

    public function store(ProductoRequest $request, AdministrarProductos $productos): RedirectResponse
    {
        return $this->volver($productos->crear($request->user(), $request->validated()), 'Producto creado.');
    }

    public function show(Producto $producto): View
    {
        return view('inventario.productos.show', ['producto' => $producto]);
    }

    public function edit(Producto $producto): View
    {
        return $this->formulario($producto);
    }

    public function update(ProductoRequest $request, Producto $producto, AdministrarProductos $productos): RedirectResponse
    {
        $datos = $request->validated();
        $productos->actualizar($request->user(), $producto, array_diff_key($datos, ['version' => 0]), (int) $datos['version']);

        return $this->volver($producto, 'Producto actualizado.');
    }

    public function estado(Request $request, Producto $producto, AdministrarProductos $productos): RedirectResponse
    {
        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];
        $productos->cambiarActivo($request->user(), $producto, $activo);

        // Se puede pedir desde la lista o desde el detalle: se vuelve a donde estaba.
        return back(fallback: route('inventario.productos.mostrar', $producto))
            ->with('estado', $producto->no_parte.($activo ? ' quedó activo.' : ' quedó desactivado.'));
    }

    private function formulario(Producto $producto): View
    {
        return view('inventario.productos.form', [
            'producto' => $producto,
            'sugerencias' => ['familia' => $this->usados('familia'), 'tipo_equipo' => $this->usados('tipo_equipo')],
        ]);
    }

    /** Valores ya capturados, para filtrar y sugerir. */
    private function usados(string $columna): array
    {
        return Producto::whereNotNull($columna)->distinct()->orderBy($columna)->pluck($columna)->all();
    }

    private function volver(Producto $producto, string $estado): RedirectResponse
    {
        return to_route('inventario.productos.mostrar', $producto)->with('estado', $estado);
    }
}
