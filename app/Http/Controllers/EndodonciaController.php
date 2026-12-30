<?php

namespace App\Http\Controllers;

use App\Domain\Endodoncia\Modelos\PruebaVitalidad;
use App\Domain\Endodoncia\Modelos\TratamientoEndodoncia;
use App\Domain\HistoriaClinica\Modelos\Atencion;
use App\Http\Controllers\Concerns\RegistroDeAtencion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EndodonciaController extends Controller
{
    use RegistroDeAtencion;

    public function show(Request $request, Atencion $atencion)
    {
        $this->auditar($request, $atencion, 'ver_endodoncia');

        return view('endodoncia.show', [
            'atencion' => $atencion, 'paciente' => $atencion->historiaClinica->paciente, 'editable' => $this->editable($request, $atencion),
            'tratamientos' => TratamientoEndodoncia::with('conductos')->where('atencion_id', $atencion->id)->orderBy('pieza_fdi')->get(),
            'pruebas' => PruebaVitalidad::where('atencion_id', $atencion->id)->orderBy('id')->get(),
            'piezas' => DB::table('catalogo_pieza_fdi')->orderBy('codigo')->pluck('codigo'),
        ]);
    }

    public function prueba(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate([
            'pieza_fdi' => ['required', 'integer', Rule::exists('catalogo_pieza_fdi', 'codigo')],
            'tipo' => ['required', Rule::in(array_keys(PruebaVitalidad::TIPOS))],
            'resultado' => ['required', Rule::in(array_keys(PruebaVitalidad::RESULTADOS))],
            'pieza_control_fdi' => ['nullable', 'integer', 'different:pieza_fdi', Rule::exists('catalogo_pieza_fdi', 'codigo')],
        ], ['pieza_control_fdi.different' => 'La pieza de control debe ser otra pieza, sana, del mismo paciente.']);
        PruebaVitalidad::create($d + ['atencion_id' => $atencion->id]);

        return back()->with('exito', 'Prueba registrada.');
    }

    public function quitarPrueba(Request $request, Atencion $atencion, int $prueba)
    {
        $this->exigirEdicion($request, $atencion);
        PruebaVitalidad::where('atencion_id', $atencion->id)->findOrFail($prueba)->delete();

        return back();
    }

    public function tratamiento(Request $request, Atencion $atencion)
    {
        $this->exigirEdicion($request, $atencion);
        $d = $request->validate([
            'pieza_fdi' => ['required', 'integer', Rule::exists('catalogo_pieza_fdi', 'codigo'), Rule::unique('tratamiento_endodoncia')->where('atencion_id', $atencion->id)],
            'diagnostico_pulpar' => ['required', Rule::in(array_keys(TratamientoEndodoncia::PULPAR))],
            'diagnostico_periapical' => ['required', Rule::in(array_keys(TratamientoEndodoncia::PERIAPICAL))],
            'tecnica_instrumentacion' => ['nullable', 'max:120'], 'tecnica_obturacion' => ['nullable', 'max:120'],
            'cemento' => ['nullable', 'max:80'], 'sesiones' => ['required', 'integer', 'between:1,10'], 'complicaciones' => ['nullable', 'max:2000'],
            'conductos' => ['array'],
            'conductos.*.nombre' => ['nullable', Rule::in(array_keys(TratamientoEndodoncia::CONDUCTOS))],
            'conductos.*.longitud' => ['nullable', 'required_with:conductos.*.nombre', 'numeric', 'between:5,40'],
            'conductos.*.referencia' => ['nullable', 'required_with:conductos.*.nombre', 'max:40'],
            'conductos.*.lima' => ['nullable', 'max:20'],
        ], [
            'pieza_fdi.unique' => 'Esa pieza ya tiene ficha en esta atención.',
            'conductos.*.longitud.required_with' => 'Cada conducto necesita su longitud de trabajo.',
            'conductos.*.referencia.required_with' => 'Cada longitud necesita su referencia cuspídea: sin ella la medida no sirve.',
            'conductos.*.longitud.between' => 'La longitud de trabajo debe estar entre 5 y 40 mm.',
        ]);
        $conductos = collect($d['conductos'] ?? [])->filter(fn ($c) => filled($c['nombre'] ?? null));
        if ($conductos->pluck('nombre')->duplicates()->isNotEmpty()) {
            return back()->withErrors(['conductos' => 'Hay un conducto repetido.'])->withInput();
        }

        DB::transaction(function () use ($d, $atencion, $conductos) {
            $t = TratamientoEndodoncia::create(collect($d)->except('conductos')->all() + ['atencion_id' => $atencion->id]);
            foreach ($conductos as $c) {
                $t->conductos()->create(['nombre' => $c['nombre'], 'longitud_trabajo_mm' => $c['longitud'], 'referencia_cuspidea' => $c['referencia'], 'lima_maestra' => $c['lima'] ?? null, 'obturado' => ! empty($c['obturado'])]);
            }
        });

        return back()->with('exito', 'Ficha de endodoncia de la pieza '.$d['pieza_fdi'].' registrada.');
    }

    public function quitarTratamiento(Request $request, Atencion $atencion, TratamientoEndodoncia $tratamiento)
    {
        $this->exigirEdicion($request, $atencion);
        abort_unless($tratamiento->atencion_id === $atencion->id, 404);
        DB::transaction(function () use ($tratamiento) {
            $tratamiento->conductos()->delete();
            $tratamiento->delete();
        });

        return back();
    }
}
