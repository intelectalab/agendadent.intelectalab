<?php

namespace App\Http\Controllers;

use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\Consentimientos\Acciones\RegistrarConsentimiento;
use App\Domain\Consentimientos\Modelos\Consentimiento;
use App\Domain\Consentimientos\Modelos\PlantillaConsentimiento;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Support\SedeActiva;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ConsentimientoController extends Controller
{
    public function __construct(private RegistrarAccesoClinico $auditoria) {}

    /** Documento listo para imprimir y que el paciente firme a mano. */
    public function imprimir(Request $request, Atencion $atencion, PlantillaConsentimiento $plantilla)
    {
        $atencion->load('historiaClinica.paciente', 'profesional');
        $paciente = $atencion->historiaClinica->paciente;
        $empresa = $request->user()->empresa;
        $texto = $plantilla->textoPara([
            'paciente' => $paciente->nombreCompleto(),
            'documento' => trim($paciente->tipo_documento.' '.$paciente->numero_documento),
            'profesional' => $atencion->profesional->nombreCompleto(),
            'colegiatura' => $atencion->profesional->numero_colegiatura,
            'clinica' => $empresa->razon_social,
            'fecha' => now(config('agendadent.zona_horaria'))->format('d/m/Y'),
            'procedimiento' => $request->query('procedimiento', '____________________'),
        ]);
        $this->auditoria->registrar($request->user(), $paciente->id, 'imprimir_consentimiento', "atencion:{$atencion->uuid}");

        return view('consentimientos.imprimir', compact('atencion', 'plantilla', 'paciente', 'empresa', 'texto') + ['sede' => SedeActiva::obtener()]);
    }

    public function store(Request $request, Atencion $atencion, RegistrarConsentimiento $registrar)
    {
        $datos = $request->validate([
            'plantilla' => ['required', 'uuid'],
            'medio' => ['required', Rule::in(array_keys(Consentimiento::MEDIOS))],
            'documento' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'documento.required' => 'Adjunta el consentimiento firmado y digitalizado.',
            'documento.mimes' => 'El archivo debe ser PDF, JPG o PNG.',
            'documento.max' => 'El archivo no puede pesar más de 10 MB.',
        ]);
        $plantilla = PlantillaConsentimiento::where('uuid', $datos['plantilla'])->firstOrFail();
        $registrar->ejecutar($atencion, $plantilla, $datos['medio'], $request->file('documento'), $request->user());
        $this->auditoria->registrar($request->user(), $atencion->historiaClinica->paciente_id, 'registrar_consentimiento', "atencion:{$atencion->uuid}");

        return redirect()->route('atenciones.show', $atencion)->with('exito', 'Consentimiento registrado. El documento queda guardado con su huella y no se puede reemplazar.');
    }

    public function documento(Request $request, Consentimiento $consentimiento)
    {
        $consentimiento->load('atencion.historiaClinica');
        $this->auditoria->registrar($request->user(), $consentimiento->atencion->historiaClinica->paciente_id, 'ver_consentimiento', "consentimiento:{$consentimiento->uuid}");
        abort_unless(Storage::disk('local')->exists($consentimiento->documento_ruta), 404);

        return Storage::disk('local')->response($consentimiento->documento_ruta, $consentimiento->documento_nombre);
    }
}
