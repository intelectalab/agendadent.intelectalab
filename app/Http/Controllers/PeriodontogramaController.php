<?php

namespace App\Http\Controllers;

use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Domain\Periodoncia\Modelos\Periodontograma;
use App\Http\Controllers\Concerns\RegistroDeAtencion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PeriodontogramaController extends Controller
{
    use RegistroDeAtencion;

    public function show(Request $request, Atencion $atencion)
    {
        $this->auditar($request, $atencion, 'ver_periodontograma');
        $actual = Periodontograma::with('piezas', 'mediciones')->where('atencion_id', $atencion->id)->first();
        $previo = $actual?->previo ?? self::ultimo($atencion->historia_clinica_id, $atencion->id);
        $previo?->load('piezas', 'mediciones', 'atencion');
        $versiones = Periodontograma::with('atencion')->where('historia_clinica_id', $atencion->historia_clinica_id)->orderBy('id')->get();

        return view('periodontogramas.show', [
            'atencion' => $atencion, 'paciente' => $atencion->historiaClinica->paciente,
            'perio' => $actual, 'previo' => $previo, 'versiones' => $versiones,
            'editable' => $this->editable($request, $atencion),
        ]);
    }

    /** Crea el de esta atención, partiendo de las medidas del anterior para no tipear todo de nuevo. */
    public function iniciar(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        abort_if(Periodontograma::where('atencion_id', $atencion->id)->exists(), 409);

        DB::transaction(function () use ($atencion) {
            $previo = self::ultimo($atencion->historia_clinica_id, $atencion->id);
            $perio = Periodontograma::create(['historia_clinica_id' => $atencion->historia_clinica_id, 'atencion_id' => $atencion->id, 'periodontograma_previo_id' => $previo?->id]);
            if ($previo) {
                foreach ($previo->piezas as $p) {
                    $perio->piezas()->create($p->only('pieza_fdi', 'ausente', 'movilidad', 'furca'));
                }
                foreach ($previo->mediciones as $m) {
                    $perio->mediciones()->create($m->only('pieza_fdi', 'sitio', 'profundidad_sondaje', 'recesion', 'sangrado', 'placa'));
                }
            }
        });

        return redirect()->route('periodontogramas.show', $atencion)->with('exito', 'Periodontograma listo para registrar las medidas.');
    }

    public function guardar(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $perio = Periodontograma::where('atencion_id', $atencion->id)->firstOrFail();
        $request->validate([
            'ps.*.*' => ['nullable', 'integer', 'between:0,15'],
            'rec.*.*' => ['nullable', 'integer', 'between:-5,15'],
            'mov.*' => ['nullable', 'integer', 'between:0,3'],
            'furca.*' => ['nullable', 'integer', 'between:0,3'],
        ], ['between' => 'Hay un valor fuera de rango (sondaje 0 a 15 mm, recesión -5 a 15 mm, movilidad y furca 0 a 3).']);

        $piezas = array_merge(Periodontograma::SUPERIOR, Periodontograma::INFERIOR);
        $sitios = array_merge(Periodontograma::VESTIBULAR, Periodontograma::LINGUAL);
        $num = fn ($v) => $v === null || $v === '' ? null : (int) $v;

        DB::transaction(function () use ($request, $perio, $piezas, $sitios, $num) {
            $perio->piezas()->delete();
            $perio->mediciones()->delete();
            foreach ($piezas as $p) {
                $ausente = (bool) $request->input("ausente.$p");
                $perio->piezas()->create(['pieza_fdi' => $p, 'ausente' => $ausente, 'movilidad' => $num($request->input("mov.$p")), 'furca' => $num($request->input("furca.$p"))]);
                if ($ausente) {
                    continue;
                }
                foreach ($sitios as $s) {
                    $ps = $num($request->input("ps.$p.$s"));
                    $rec = $num($request->input("rec.$p.$s"));
                    $sang = (bool) $request->input("bop.$p.$s");
                    $placa = (bool) $request->input("placa.$p.$s");
                    if ($ps === null && $rec === null && ! $sang && ! $placa) {
                        continue;
                    }
                    $perio->mediciones()->create(['pieza_fdi' => $p, 'sitio' => $s, 'profundidad_sondaje' => $ps, 'recesion' => $rec, 'sangrado' => $sang, 'placa' => $placa]);
                }
            }
            $perio->touch();
        });

        return redirect()->route('periodontogramas.show', $atencion)->with('exito', 'Medidas guardadas. Quedan fijas al firmar la atención.');
    }

    private static function ultimo(int $historiaId, int $excepto): ?Periodontograma
    {
        return Periodontograma::where('historia_clinica_id', $historiaId)->where('atencion_id', '!=', $excepto)->orderByDesc('id')->first();
    }
}
