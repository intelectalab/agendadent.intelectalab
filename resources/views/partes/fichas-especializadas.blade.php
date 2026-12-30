@php
    // Fichas clínicas especializadas de la atención. Cada una se edita mientras la atención es borrador.
    $fichas = [
        ['Periodontograma', 'Sondaje de seis sitios, sangrado, placa, movilidad y furca', route('periodontogramas.show', $atencion), \App\Domain\Periodoncia\Modelos\Periodontograma::where('atencion_id', $atencion->id)->exists()],
        ['Endodoncia', 'Vitalidad, diagnóstico pulpar y periapical, conductometría', route('endodoncia.show', $atencion), \App\Domain\Endodoncia\Modelos\TratamientoEndodoncia::where('atencion_id', $atencion->id)->exists() || \App\Domain\Endodoncia\Modelos\PruebaVitalidad::where('atencion_id', $atencion->id)->exists()],
        ['Implantes', 'Marca, medidas, lote, torque, controles y pasaporte', route('implantes.show', $atencion), \App\Domain\Implantes\Modelos\ImplanteColocado::where('atencion_id', $atencion->id)->exists() || \App\Domain\Implantes\Modelos\ImplanteControl::where('atencion_id', $atencion->id)->exists()],
        ['Estética facial', 'Sesión con consentimiento e inyectables por lote', route('estetica.show', $atencion), \App\Domain\Estetica\Modelos\SesionEstetica::where('atencion_id', $atencion->id)->exists()],
        ['Ortodoncia', 'Control del caso, arcos, aparatología, recementados e imágenes', route('ortodoncia.atencion', $atencion), \App\Domain\Ortodoncia\Modelos\ControlOrtodoncia::where('atencion_id', $atencion->id)->exists()],
    ];
@endphp
<div class="tarjeta" style="margin-top:20px">
    <div class="titulo-tarjeta"><h2>Fichas especializadas</h2><span class="sub derecha">Quedan fijas al firmar la atención</span></div>
    <div class="fichas">
        @foreach ($fichas as [$nombre, $detalle, $url, $tiene])
            <a class="ficha-link" href="{{ $url }}">
                <strong>{{ $nombre }}</strong>
                <span class="sub">{{ $detalle }}</span>
                <span @class(['etiqueta', 'firmada' => $tiene, 'gris' => ! $tiene])>{{ $tiene ? 'Registrada' : 'Sin registrar' }}</span>
            </a>
        @endforeach
    </div>
</div>
