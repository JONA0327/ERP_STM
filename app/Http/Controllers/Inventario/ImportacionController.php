<?php

namespace App\Http\Controllers\Inventario;

use App\Actions\Inventario\ImportarProductos;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Subir, revisar y confirmar. El archivo pendiente queda en disco privado y su ruta, en la sesión. */
class ImportacionController extends Controller
{
    private const CARPETA = 'importaciones';

    public function show(Request $request, ImportarProductos $importar): View
    {
        $ruta = $request->session()->get('importacion');

        $filas = $ruta && Storage::disk('local')->exists($ruta)
            ? $importar->analizar($request->user(), $importar->leer(Storage::disk('local')->path($ruta)))
            : null;

        return view('inventario.productos.importar', [
            'filas' => $filas,
            'revision' => $filas === null ? null : $importar->huella($ruta, $filas),
        ]);
    }

    public function store(Request $request, ImportarProductos $importar): RedirectResponse
    {
        $archivo = $request->validate(
            ['archivo' => ['bail', 'required', 'file', 'extensions:xlsx', 'max:2048']],
            ['archivo.required' => 'Elige un archivo.', 'archivo.extensions' => 'El archivo debe ser .xlsx.', 'archivo.max' => 'El archivo pasa de 2 MB.'],
        )['archivo'];

        // Se lee antes de guardarlo: si no sirve, no queda nada en disco.
        $importar->leer($archivo->getRealPath());
        $this->limpiar($request);
        $request->session()->put('importacion', $archivo->store(self::CARPETA, 'local'));

        return to_route('inventario.productos.importar');
    }

    public function confirmar(Request $request, ImportarProductos $importar): RedirectResponse
    {
        $revision = $request->validate(['revision' => ['required', 'string']], ['revision.required' => 'Revisa el archivo antes de guardar.'])['revision'];
        $ruta = $request->session()->get('importacion');

        if (! $ruta || ! Storage::disk('local')->exists($ruta)) {
            throw ValidationException::withMessages(['archivo' => 'No hay ningún archivo pendiente. Súbelo otra vez.']);
        }

        // Si algo falla, el archivo sigue pendiente para revisarlo otra vez.
        $total = $importar->aplicar($request->user(), $importar->leer(Storage::disk('local')->path($ruta)), $ruta, $revision);
        $request->session()->forget('importacion');
        Storage::disk('local')->delete($ruta);

        return to_route('inventario.productos')->with('estado', sprintf(
            'Importación terminada: %d nuevos, %d actualizados, %d sin cambios, %d con error.',
            $total['crear'] ?? 0, $total['actualizar'] ?? 0, $total['igual'] ?? 0, $total['error'] ?? 0,
        ));
    }

    /** Borra el pendiente anterior y los que alguien dejó sin confirmar hace más de un día. */
    private function limpiar(Request $request): void
    {
        $disco = Storage::disk('local');
        $disco->delete(array_filter([
            $request->session()->pull('importacion'),
            ...array_filter($disco->files(self::CARPETA), fn (string $ruta) => $disco->lastModified($ruta) < now()->subDay()->getTimestamp()),
        ]));
    }
}
