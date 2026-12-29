<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditoriaController extends Controller
{
    public function index(Request $request): View
    {
        return view('acceso.auditoria', [
            'eventos' => $request->user()->can('acceso.auditoria.consultar')
                ? Auditoria::with('actor')->latest('id')->paginate(25)
                : null,
        ]);
    }
}
