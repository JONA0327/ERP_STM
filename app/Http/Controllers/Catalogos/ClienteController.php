<?php

namespace App\Http\Controllers\Catalogos;

use App\Actions\Catalogos\AdministrarCatalogos;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClienteController extends Controller
{
    public function index(Request $request): View
    {
        $texto = fn (string $campo) => is_string($request->query($campo)) ? trim($request->query($campo)) : '';
        [$q, $moneda, $agente] = [$texto('q'), $texto('moneda'), $texto('agente')];
        $usuario = $request->user();

        return view('catalogos.clientes.index', [
            'q' => $q,
            'moneda' => $moneda,
            'agente' => $agente,
            'agentes' => $usuario->can('catalogos.clientes.ver_todos') ? $this->agentesDeCartera() : collect(),
            'disponibles' => User::vendedores()->pluck('id')->flip(),
            'clientes' => $usuario->can('catalogos.clientes.consultar')
                ? Cliente::visiblesPara($usuario)->with('agente')
                    ->when($q !== '', fn ($consulta) => $consulta->where(function ($c) use ($q) {
                        $c->where('nombre', 'like', "%$q%")->orWhere('alias', 'like', "%$q%");
                        // El RFC se guarda sin guiones ni espacios; solo un guion no debe coincidir con todos.
                        if (($rfc = str_replace([' ', '-'], '', $q)) !== '') {
                            $c->orWhere('rfc', 'like', "%$rfc%");
                        }
                    }))
                    ->when($moneda !== '', fn ($consulta) => $consulta->where('moneda_base', $moneda))
                    ->when(ctype_digit($agente), fn ($consulta) => $consulta->where('agente_id', $agente))
                    ->orderBy('alias')->orderBy('id')->paginate(20)->withQueryString()
                : null,
        ]);
    }

    public function show(Request $request, int $cliente): View
    {
        return view('catalogos.clientes.show', ['cliente' => Cliente::visiblesPara($request->user())->with('agente')->findOrFail($cliente)]);
    }

    public function create(Request $request): View
    {
        return $this->formulario($request->user(), new Cliente);
    }

    public function edit(Request $request, int $cliente): View
    {
        return $this->formulario($request->user(), Cliente::visiblesPara($request->user())->with('agente')->findOrFail($cliente));
    }

    public function guardar(Request $request, AdministrarCatalogos $catalogos, ?int $cliente = null): RedirectResponse
    {
        // Un cliente ajeno no existe para quien no puede verlo, envíe lo que envíe.
        if ($cliente !== null) {
            Cliente::visiblesPara($request->user())->findOrFail($cliente);
        }

        if (is_string($request->input('rfc'))) {
            $request->merge(['rfc' => Str::upper(str_replace([' ', '-'], '', $request->input('rfc')))]);
        }

        $texto = fn (int $largo, string $presencia = 'required') => [$presencia, 'string', "max:$largo"];
        $etiquetas = array_merge(...array_values(Cliente::SECCIONES));
        $datos = $request->validate([
            'alias' => $texto(100),
            'nombre' => $texto(254),
            'moneda_base' => ['required', Rule::in(Producto::MONEDAS)],
            'agente_id' => ['required', 'integer'],
            'rfc' => ['required', 'string', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u'],
            'regimen_fiscal' => ['required', Rule::in(array_keys(Cliente::REGIMENES))],
            'uso_cfdi' => ['required', Rule::in(array_keys(Cliente::USOS_CFDI))],
            'codigo_postal' => ['required', 'digits:5'],
            'calle' => $texto(150),
            'numero_exterior' => $texto(30),
            'numero_interior' => $texto(30, 'nullable'),
            'colonia' => $texto(150),
            'localidad' => $texto(150, 'nullable'),
            'municipio' => $texto(150),
            'estado' => $texto(100),
            'pais' => $texto(100),
        ], [
            'required' => 'Falta :attribute.',
            'in' => ':attribute: ese valor no está en la lista.',
            'max' => ':attribute admite hasta :max caracteres.',
            'digits' => ':attribute son 5 dígitos.',
            'rfc.regex' => 'RFC: son 12 caracteres para empresas o 13 para personas físicas.',
        ], $etiquetas);

        $control = $request->validate(['envio' => ['nullable', 'uuid'], 'version' => [$cliente === null ? 'nullable' : 'required', 'integer']],
            ['version.required' => 'Vuelve a abrir el cliente antes de guardar.']);
        $guardado = $catalogos->guardarCliente($request->user(), $cliente, $datos, $control['envio'] ?? null,
            isset($control['version']) ? (int) $control['version'] : null);

        // Tras asignarlo a otro, puede que ya no sea visible para quien guardó.
        $visible = $request->user()->can('catalogos.clientes.consultar') && Cliente::visiblesPara($request->user())->whereKey($guardado->id)->exists();

        return ($visible ? to_route('catalogos.clientes.mostrar', $guardado->id) : to_route('catalogos.clientes'))
            ->with('estado', 'Cliente guardado.');
    }

    public function destroy(Request $request, int $cliente, AdministrarCatalogos $catalogos): RedirectResponse
    {
        $catalogos->eliminar($request->user(), 'clientes', $cliente);

        return to_route('catalogos.clientes')->with('estado', 'Cliente eliminado.');
    }

    /** Los agentes del catálogo son los usuarios activos con rol Vendedor. */
    public function agentes(Request $request): View
    {
        return view('catalogos.agentes', [
            'agentes' => $request->user()->can('catalogos.agentes.consultar')
                ? User::vendedores()->withCount('clientes')->orderBy('name')->orderBy('id')->paginate(20)
                : null,
        ]);
    }

    /** Vendedores activos y quienes aún conservan clientes, para poder localizarlos y reasignarlos. */
    private function agentesDeCartera(): Collection
    {
        $activos = User::vendedores()->pluck('id')->flip();

        return User::withTrashed()->where(fn ($q) => $q->whereIn('id', $activos->keys())->orWhereIn('id', Cliente::select('agente_id')))
            ->orderBy('name')->get(['id', 'name'])
            ->mapWithKeys(fn (User $u) => [$u->id => $activos->has($u->id) ? $u->name : $u->name.' (no disponible)']);
    }

    /** Sin «reasignar»: al crear solo puede asignarse a sí mismo y al editar no cambia. */
    private function formulario(User $usuario, Cliente $cliente): View
    {
        $agentes = User::vendedores()->orderBy('name')
            ->when($usuario->cannot('catalogos.clientes.reasignar'), fn ($q) => $q->whereKey($cliente->agente_id ?? $usuario->id))
            ->pluck('name', 'id');

        // El agente actual se conserva aunque ya no esté disponible para nuevas asignaciones.
        if ($cliente->agente && ! $agentes->has($cliente->agente_id)) {
            $agentes->put($cliente->agente_id, $cliente->agente->name.' (no disponible)');
        }

        return view('catalogos.clientes.form', ['cliente' => $cliente, 'agentes' => $agentes]);
    }
}
