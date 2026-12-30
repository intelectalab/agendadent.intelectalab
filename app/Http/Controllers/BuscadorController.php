<?php

namespace App\Http\Controllers;

use App\Domain\Pacientes\Modelos\Paciente;
use Illuminate\Http\Request;

/** Buscador rápido (Ctrl+K): pacientes y accesos directos según los permisos del usuario. */
class BuscadorController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = $request->user();
        $q = trim(mb_substr((string) $request->query('q'), 0, 60));

        $acciones = collect([
            ['Ir al inicio', 'inicio', route('inicio'), true],
            ['Agenda de hoy', 'agenda', route('agenda.index'), $u->tienePermiso('ver_agenda')],
            ['Nueva cita', 'agenda', route('agenda.citas.create'), $u->tienePermiso('gestionar_citas')],
            ['Pacientes', 'pacientes', route('pacientes.index'), $u->tienePermiso('ver_pacientes')],
            ['Registrar paciente', 'pacientes', route('pacientes.create'), $u->tienePermiso('registrar_paciente')],
            ['Caja', 'caja', route('caja.index'), $u->tienePermiso('abrir_cerrar_caja')],
            ['Cierres de caja', 'caja', route('caja.historial'), $u->tienePermiso('ver_cierres_caja')],
            ['Recordatorios de control', 'controles', route('controles.index'), $u->tienePermiso('gestionar_controles')],
            ['Trazabilidad por lote (implantes e inyectables)', 'inventario', route('implantes.lotes'), $u->tienePermiso('ver_historia_clinica')],
            ['Mensajes de WhatsApp', 'controles', route('mensajes.index'), $u->tienePermiso('gestionar_controles')],
            ['Dashboard gerencial', 'tablero', route('dashboard'), $u->tienePermiso('ver_dashboard')],
            ['Inventario', 'inventario', route('inventario.index'), $u->tienePermiso('gestionar_inventario')],
            ['Nuevo producto de inventario', 'inventario', route('inventario.create'), $u->tienePermiso('gestionar_inventario')],
            ['Gastos', 'gastos', route('gastos.index'), $u->tienePermiso('ver_gastos')],
            ['Registrar gasto', 'gastos', route('gastos.create'), $u->tienePermiso('registrar_gastos')],
            ['Reportes', 'reportes', route('reportes.index'), $u->tienePermiso('ver_reportes')],
            ['Servicios y precios', 'servicios', route('servicios.index'), $u->tienePermiso('gestionar_servicios')],
            ['Textos de consentimiento', 'firma', route('plantillas.index'), $u->tienePermiso('gestionar_plantillas')],
            ['Usuarios', 'usuarios', route('usuarios.index'), $u->tienePermiso('gestionar_usuarios')],
            ['Auditoría de accesos', 'auditoria', route('auditoria.index'), $u->tienePermiso('ver_auditoria_accesos')],
            ['Mi cuenta y seguridad', 'escudo', route('cuenta.index'), true],
        ])->filter(fn ($a) => $a[3])
            ->filter(fn ($a) => $q === '' || str_contains($this->normalizar($a[0]), $this->normalizar($q)))
            ->map(fn ($a) => ['tipo' => 'accion', 'titulo' => $a[0], 'icono' => $a[1], 'url' => $a[2]])
            ->values();

        $pacientes = collect();
        if ($q !== '' && $u->tienePermiso('ver_pacientes')) {
            $pacientes = Paciente::with('historiaClinica')
                ->where(function ($w) use ($q) {
                    $w->where('numero_documento', 'like', "%{$q}%")
                        ->orWhereRaw("concat_ws(' ', nombres, apellido_paterno, apellido_materno) ilike ?", ["%{$q}%"])
                        ->orWhereRaw("concat_ws(' ', apellido_paterno, apellido_materno, nombres) ilike ?", ["%{$q}%"])
                        ->orWhereHas('historiaClinica', fn ($h) => $h->where('numero', 'ilike', "%{$q}%"));
                })
                ->orderBy('apellido_paterno')->orderBy('nombres')->limit(6)->get()
                ->map(fn ($p) => [
                    'tipo' => 'paciente',
                    'titulo' => $p->nombreCompleto(),
                    'detalle' => $p->tipo_documento.' '.$p->numero_documento.($p->historiaClinica ? ' · '.$p->historiaClinica->numero : ''),
                    'icono' => 'pacientes',
                    'url' => route('pacientes.show', $p),
                ]);
        }

        return response()->json(['pacientes' => $pacientes->values(), 'acciones' => $acciones]);
    }

    private function normalizar(string $t): string
    {
        return mb_strtolower(\Illuminate\Support\Str::ascii($t));
    }
}
