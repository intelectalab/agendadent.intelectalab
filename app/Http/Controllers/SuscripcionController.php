<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Acciones\ControlarCuota;
use App\Domain\Acceso\Modelos\CuotaUso;
use App\Domain\Acceso\Modelos\Suscripcion;
use App\Domain\Acceso\Modelos\Usuario;
use App\Support\Tenancy\ContextoEmpresa;

/** Lo contratado y lo que se está usando (§16). Los topes los fija el contrato, no la clínica. */
class SuscripcionController extends Controller
{
    public function index()
    {
        $usuarios = Usuario::where('empresa_id', app(ContextoEmpresa::class)->empresaId())->where('activo', true)->get();
        $periodo = ControlarCuota::periodo();

        return view('suscripcion.index', [
            'suscripcion' => Suscripcion::vigente(),
            'periodo' => $periodo,
            'licencias' => $usuarios->countBy('tipo_licencia'),
            'temporales' => $usuarios->where('tipo_licencia', 'temporal')->values(),
            'pendientes' => $usuarios->whereNotNull('licencia_pendiente')->values(),
            'usos' => CuotaUso::with('usuario')->orderByDesc('periodo')->limit(60)->get()->groupBy('periodo'),
            'sedes' => \App\Domain\Empresa\Modelos\Sede::count(),
        ]);
    }
}
