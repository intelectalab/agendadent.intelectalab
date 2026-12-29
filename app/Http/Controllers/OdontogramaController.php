<?php

namespace App\Http\Controllers;

use App\Domain\Auditoria\RegistrarAccesoClinico;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Odontograma\Acciones\GestionarOdontograma;
use App\Domain\Odontograma\Modelos\CatalogoHallazgo;
use App\Domain\Odontograma\Modelos\Hallazgo;
use App\Domain\Odontograma\Modelos\Odontograma;
use Illuminate\Http\Request;

class OdontogramaController extends Controller
{
    public function __construct(private RegistrarAccesoClinico $auditoria, private GestionarOdontograma $gestion) {}

    /** Odontograma de la atención; si aún no tiene, muestra el vigente de la historia. */
    public function show(Request $request, Atencion $atencion)
    {
        $atencion->load('historiaClinica.paciente', 'profesional');
        $odontograma = Odontograma::where('atencion_id', $atencion->id)->first();

        return $this->pantalla($request, $atencion, $odontograma);
    }

    /** Una versión concreta, en modo lectura. */
    public function version(Request $request, Odontograma $odontograma)
    {
        $atencion = Atencion::with('historiaClinica.paciente', 'profesional')->findOrFail($odontograma->atencion_id);

        return $this->pantalla($request, $atencion, $odontograma, soloLectura: true);
    }

    public function iniciar(Request $request, Atencion $atencion)
    {
        $this->exigirAutor($request, $atencion);
        $this->gestion->iniciar($atencion, (string) $request->input('dentadura', 'permanente'));

        return redirect()->route('odontogramas.show', $atencion)->with('exito', 'Odontograma listo. Toca una superficie para marcar un hallazgo.');
    }

    public function dentadura(Request $request, Atencion $atencion)
    {
        $this->exigirAutor($request, $atencion);
        $this->gestion->cambiarDentadura($this->delaAtencion($atencion), (string) $request->input('dentadura'));

        return redirect()->route('odontogramas.show', $atencion);
    }

    public function agregar(Request $request, Atencion $atencion)
    {
        $this->exigirAutor($request, $atencion);
        $request->validate([
            'pieza_fdi' => ['required', 'integer'],
            'catalogo_hallazgo_id' => ['required', 'integer'],
            'superficie' => ['nullable', 'string'],
            'estado' => ['nullable', 'string'],
            'especificaciones' => ['nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ], ['catalogo_hallazgo_id.required' => 'Elige un hallazgo del catálogo.']);
        $h = $this->gestion->agregar($this->delaAtencion($atencion), $request->all());

        return redirect()->route('odontogramas.show', $atencion)->with('exito', "Hallazgo marcado en la pieza {$h->pieza_fdi}.");
    }

    public function quitar(Request $request, Atencion $atencion, int $hallazgo)
    {
        $this->exigirAutor($request, $atencion);
        $odontograma = $this->delaAtencion($atencion);
        $this->gestion->quitar(Hallazgo::where('odontograma_id', $odontograma->id)->findOrFail($hallazgo));

        return redirect()->route('odontogramas.show', $atencion)->with('exito', 'Hallazgo quitado.');
    }

    public function firmar(Request $request, Atencion $atencion)
    {
        $this->exigirAutor($request, $atencion);
        $odontograma = $this->delaAtencion($atencion);
        $this->gestion->firmar($odontograma);
        $this->auditoria->registrar($request->user(), $atencion->historiaClinica->paciente_id, 'firmar_odontograma', "odontograma:{$odontograma->uuid}");

        return redirect()->route('odontogramas.show', $atencion)->with('exito', $odontograma->nombre().' firmado. Desde ahora no admite cambios.');
    }

    private function pantalla(Request $request, Atencion $atencion, ?Odontograma $odontograma, bool $soloLectura = false)
    {
        $paciente = $atencion->historiaClinica->paciente;
        $this->auditoria->registrar($request->user(), $paciente->id, 'ver_odontograma', 'atencion:'.$atencion->uuid);

        $vigente = GestionarOdontograma::vigente($atencion->historia_clinica_id);
        $mostrado = $odontograma ?? $vigente;
        $mostrado?->load('hallazgos.catalogo', 'previo.atencion', 'atencion');

        $esAutor = $request->user()->profesional()?->id === $atencion->profesional_id && $request->user()->tienePermiso('registrar_atencion');
        $editable = ! $soloLectura && $esAutor && ! $atencion->estaFirmada() && $odontograma && ! $odontograma->estaFirmado();
        $puedeIniciar = ! $soloLectura && $esAutor && ! $atencion->estaFirmada() && ! $odontograma;

        $versiones = Odontograma::with('atencion')->where('historia_clinica_id', $atencion->historia_clinica_id)->orderBy('id')->get();
        $catalogo = CatalogoHallazgo::vigentes()->get();
        [$agregados, $quitados] = $mostrado ? GestionarOdontograma::cambios($mostrado) : [collect(), collect()];

        return view('odontogramas.show', compact(
            'atencion', 'paciente', 'odontograma', 'mostrado', 'vigente', 'editable', 'puedeIniciar', 'versiones', 'catalogo', 'agregados', 'quitados', 'soloLectura'
        ));
    }

    private function delaAtencion(Atencion $atencion): Odontograma
    {
        return Odontograma::where('atencion_id', $atencion->id)->firstOrFail();
    }

    private function exigirAutor(Request $request, Atencion $atencion): void
    {
        abort_unless($request->user()->profesional()?->id === $atencion->profesional_id, 403, 'Solo el profesional de la atención puede editar su odontograma.');
        abort_if($atencion->estaFirmada(), 409, 'La atención está firmada y no admite cambios.');
    }
}
