<?php

namespace App\Http\Controllers;

use App\Domain\Agenda\Modelos\Cita;
use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\Consentimientos\Modelos\Consentimiento;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\Recetas\Modelos\Receta;
use App\Domain\HistoriaClinica\Acciones\FirmarAtencion;
use App\Domain\HistoriaClinica\Acciones\GuardarAtencion;
use App\Domain\HistoriaClinica\Excepciones\AtencionFirmadaInmutable;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Pacientes\Modelos\Paciente;
use App\Http\Requests\AtencionRequest;
use Illuminate\Http\Request;

class AtencionController extends Controller
{
    public function __construct(private RegistrarAccesoClinico $auditoria) {}

    public function create(Request $request, Paciente $paciente)
    {
        $this->exigirProfesional($request);

        $cita = $this->citaDelPaciente($request->query('cita'), $paciente);

        return view('atenciones.form', ['paciente' => $paciente, 'atencion' => null, 'corrige' => null, 'cita' => $cita]);
    }

    public function store(AtencionRequest $request, Paciente $paciente, GuardarAtencion $guardar)
    {
        $profesional = $this->exigirProfesional($request);
        $cita = $this->citaDelPaciente($request->input('cita'), $paciente);
        $atencion = $guardar->crear($paciente->historiaClinica, $profesional, $request->validated(), cita: $cita);
        $this->auditoria->registrar($request->user(), $paciente->id, 'registrar_atencion', "atencion:{$atencion->uuid}");

        return redirect()->route('atenciones.show', $atencion)->with('exito', 'Atención guardada como borrador. Puedes seguir editándola hasta firmarla.');
    }

    public function show(Request $request, Atencion $atencion)
    {
        $atencion->load(['historiaClinica.paciente', 'profesional', 'corrigeA', 'corregidaPor']);
        $paciente = $atencion->historiaClinica->paciente;
        $this->auditoria->registrar($request->user(), $paciente->id, 'ver_atencion', "atencion:{$atencion->uuid}");
        $esAutor = $request->user()->profesional()?->id === $atencion->profesional_id;

        $consentimientos = Consentimiento::with('plantilla', 'registradoPor')->where('atencion_id', $atencion->id)->orderBy('id')->get();
        $recetas = Receta::with('items')->where('atencion_id', $atencion->id)->orderBy('id')->get();
        $plantillas = PlantillaConsentimiento::where('activa', true)->orderBy('tipo')->orderBy('titulo')->get();
        $insumos = \App\Domain\Inventario\Modelos\MovimientoInventario::with('lote.producto')->where('atencion_id', $atencion->id)->orderBy('id')->get();
        $productos = $esAutor ? \App\Domain\Inventario\Modelos\Producto::where('activo', true)->orderBy('nombre')->get() : collect();
        $odontograma = \App\Domain\Odontograma\Modelos\Odontograma::with('hallazgos.catalogo')->where('atencion_id', $atencion->id)->first()
            ?? \App\Domain\Odontograma\Acciones\GestionarOdontograma::vigente($atencion->historia_clinica_id)?->load('hallazgos.catalogo');

        return view('atenciones.show', compact('atencion', 'paciente', 'esAutor', 'consentimientos', 'recetas', 'plantillas', 'odontograma', 'insumos', 'productos'));
    }

    public function edit(Request $request, Atencion $atencion)
    {
        if ($atencion->estaFirmada()) {
            throw new AtencionFirmadaInmutable;
        }
        $this->exigirAutor($request, $atencion);
        $atencion->load('historiaClinica.paciente', 'corrigeA');

        return view('atenciones.form', ['paciente' => $atencion->historiaClinica->paciente, 'atencion' => $atencion, 'corrige' => $atencion->corrigeA]);
    }

    public function update(AtencionRequest $request, Atencion $atencion, GuardarAtencion $guardar)
    {
        $this->exigirAutor($request, $atencion);
        $guardar->actualizar($atencion, $request->validated());

        return redirect()->route('atenciones.show', $atencion)->with('exito', 'Cambios guardados en el borrador.');
    }

    public function firmar(Request $request, Atencion $atencion, FirmarAtencion $firmar)
    {
        $firmar->ejecutar($atencion, $request->user());
        $this->auditoria->registrar($request->user(), $atencion->historiaClinica->paciente_id, 'firmar_atencion', "atencion:{$atencion->uuid}");

        return redirect()->route('atenciones.show', $atencion)->with('exito', 'Atención firmada. Desde ahora no admite cambios.');
    }

    /** Corregir = atención nueva enlazada; la original queda intacta y visible (CLAUDE.md 2.2). */
    public function corregir(Request $request, Atencion $atencion, GuardarAtencion $guardar)
    {
        abort_unless($atencion->estaFirmada(), 409, 'Solo se corrige una atención firmada. Un borrador se edita.');
        abort_if($atencion->corregidaPor()->exists(), 409, 'Esta atención ya tiene una corrección.');
        $profesional = $this->exigirProfesional($request);

        $nueva = $guardar->crear($atencion->historiaClinica, $profesional, [
            'tipo' => $atencion->tipo,
            'motivo_consulta' => $atencion->motivo_consulta,
            'anamnesis' => $atencion->anamnesis,
            'examen' => $atencion->examenTexto(),
            'plan_terapeutico' => $atencion->plan_terapeutico,
        ], corrige: $atencion);
        $this->auditoria->registrar($request->user(), $atencion->historiaClinica->paciente_id, 'corregir_atencion', "atencion:{$atencion->uuid}");

        return redirect()->route('atenciones.edit', $nueva)->with('exito', 'Se creó una corrección en borrador. La atención original no cambia.');
    }

    private function exigirProfesional(Request $request)
    {
        $profesional = $request->user()->profesional();
        abort_if($profesional === null, 403, 'Tu usuario no está vinculado a un profesional.');

        return $profesional;
    }

    private function exigirAutor(Request $request, Atencion $atencion): void
    {
        abort_unless($request->user()->profesional()?->id === $atencion->profesional_id, 403, 'Solo el profesional que registró la atención puede editarla.');
    }

    /** Cita de origen, solo si es de este paciente, sigue en atención y aún no tiene atención. */
    private function citaDelPaciente(?string $uuid, Paciente $paciente): ?Cita
    {
        if (! $uuid || ! \Illuminate\Support\Str::isUuid($uuid)) {
            return null;
        }

        return Cita::where('uuid', $uuid)->where('paciente_id', $paciente->id)
            ->where('estado', 'en_atencion')->whereDoesntHave('atencion')->first();
    }
}
