<?php

namespace App\Http\Middleware;

use App\Domain\Empresa\Modelos\Empresa;
use App\Support\Tenancy\ContextoEmpresa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * En el portal la empresa sale de la dirección (/portal/{empresa}). Corre antes de la
 * autenticación del paciente: una cuenta de otra clínica simplemente no existe aquí.
 */
class FijarEmpresaDelPortal
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(\Illuminate\Support\Str::isUuid((string) $request->route('empresa')), 404);
        $empresa = Empresa::where('uuid', (string) $request->route('empresa'))->where('estado', 'activa')->first();
        abort_unless($empresa, 404);
        app(ContextoEmpresa::class)->fijar($empresa->id);
        view()->share(['portalEmpresa' => $empresa, 'clinicaPortal' => $empresa->nombre_comercial ?? $empresa->razon_social]);

        $cuenta = Auth::guard('paciente')->user();
        if ($cuenta && $cuenta->empresa_id !== $empresa->id) {
            Auth::guard('paciente')->forgetUser();   // su cuenta es de otra clínica: aquí no existe
            $cuenta = null;
        }
        if ($cuenta && ! $cuenta->activo) {
            Auth::guard('paciente')->logout();

            return redirect()->route('portal.ingresar', $empresa->uuid)->withErrors(['correo' => 'Tu acceso al portal fue desactivado por la clínica.']);
        }

        return $next($request);
    }
}
