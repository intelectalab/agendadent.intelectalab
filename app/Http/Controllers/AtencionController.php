<?php

namespace App\Http\Controllers;

use App\Domain\Auditoria\RegistrarAccesoClinico;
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

        return view('atenciones.form', ['paciente' => $paciente, 'atencion' => null, 'corrige' => null]);
    }

    public function store(AtencionRequest $request, Paciente $paciente, GuardarAtencion $guardar)
    {
        $profesional = $this->exigirProfesional($request);
        $atencion = $guardar->crear($paciente->historiaClinica, $profesional, $request->validated());
        $this->auditoria->registrar($request->user(), $paciente->id, 'registrar_atencion', "atencion:{$atencion->uuid}");

        return redirect()->route('atenciones.show', $atencion)->with('exito', 'Atención guardada como borrador. Puedes seguir editándola hasta firmarla.');
    }

    public function show(Request $request, Atencion $atencion)
    {
        $atencion->load(['historiaClinica.paciente', 'profesional', 'corrigeA', 'corregidaPor']);
        $paciente = $atencion->historiaClinica->paciente;
        $this->auditoria->registrar($request->user(), $paciente->id, 'ver_atencion', "atencion:{$atencion->uuid}");
        $esAutor = $request->user()->profesional()?->id === $atencion->profesional_id;

        return view('atenciones.show', compact('atencion', 'paciente', 'esAutor'));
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
}
