<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** El admin ve QUIÉN accedió a qué historia, pero no el contenido clínico. */
class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $registros = DB::table('auditoria_acceso as a')
            ->leftJoin('usuario as u', 'u.id', '=', 'a.usuario_id')
            ->leftJoin('paciente as p', 'p.id', '=', 'a.paciente_id')
            ->where('a.empresa_id', $request->user()->empresa_id) // tabla sin modelo: filtro explícito
            ->orderByDesc('a.ocurrido_en')->orderByDesc('a.id')
            ->limit(200)
            ->get(['a.ocurrido_en', 'a.accion', 'a.ip', 'u.nombre as usuario', 'p.nombres', 'p.apellido_paterno']);

        return view('auditoria.index', compact('registros'));
    }
}
