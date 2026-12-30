@extends('layout')
@section('titulo', 'Periodontograma')

@php
    use App\Domain\Periodoncia\Modelos\Periodontograma as P;
    $med = $perio ? $perio->mediciones->keyBy(fn ($m) => $m->pieza_fdi.'-'.$m->sitio) : collect();
    $pz = $perio ? $perio->piezas->keyBy('pieza_fdi') : collect();
    $ind = $perio?->indices();
    $indPrevio = $previo?->indices();
    $nivel = fn ($ps) => $ps === null ? '' : ($ps >= 6 ? 'ps-grave' : ($ps >= 4 ? 'ps-moderada' : 'ps-sana'));
    $delta = function ($clave, $menosEsMejor = true) use ($ind, $indPrevio) {
        if (! $ind || ! $indPrevio || $ind[$clave] === null || $indPrevio[$clave] === null) return null;
        $d = round($ind[$clave] - $indPrevio[$clave], 1);
        return ['valor' => $d, 'clase' => $d == 0 ? 'igual' : (($d < 0) === $menosEsMejor ? 'sube' : 'baja')];
    };
@endphp

@section('contenido')
    <div class="migas">
        <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>Periodontograma</h1>
            <div class="sub">Seis sitios por pieza · profundidad de sondaje (PS) y recesión (REC) en mm · el nivel de inserción se calcula (PS + REC)</div>
        </div>
        <div class="derecha">
            @if (! $perio)<span class="etiqueta gris">Sin registro en esta atención</span>
            @elseif ($atencion->estaFirmada())<span class="etiqueta firmada">Firmado con la atención</span>
            @else<span class="etiqueta borrador">Borrador</span>@endif
        </div>
    </div>

    @if (! $perio)
        <div class="tarjeta bloqueado">
            <strong>Esta atención no tiene periodontograma.</strong>
            @if ($editable)
                {{ $previo ? 'Se copian las medidas del último registro para que solo cambies lo que varió.' : 'Es el primero del paciente.' }}
                <form method="post" action="{{ route('periodontogramas.iniciar', $atencion) }}" style="margin-top:14px">@csrf<button class="boton">Registrar periodontograma</button></form>
            @elseif ($previo)
                <p><a href="{{ route('periodontogramas.show', $previo->atencion) }}">Ver el último registrado</a></p>
            @endif
        </div>
    @else
        <div class="cifras">
            @foreach ([['Sangrado al sondaje', 'sangrado', '%'], ['Placa', 'placa', '%'], ['PS media', 'ps_media', ' mm'], ['NIC medio', 'nic_media', ' mm']] as [$t, $k, $u])
                @php $d = $delta($k); @endphp
                <div class="cifra"><span>{{ $t }}</span><strong>{{ $ind[$k] ?? '—' }}{{ $ind[$k] !== null ? $u : '' }}</strong>
                    @if ($d)<small class="variacion {{ $d['clase'] }}">{{ $d['valor'] > 0 ? '+' : '' }}{{ $d['valor'] }}{{ $u }} <em>vs. registro anterior</em></small>@endif
                </div>
            @endforeach
            <div @class(['cifra', 'deuda' => $ind['bolsas_6'] > 0])><span>Bolsas ≥ 4 mm / ≥ 6 mm</span><strong>{{ $ind['bolsas_4'] }} / {{ $ind['bolsas_6'] }}</strong></div>
        </div>

        <form method="post" action="{{ route('periodontogramas.guardar', $atencion) }}" class="tarjeta perio-tarjeta">
            @csrf @method('PUT')
            @foreach (['Arcada superior' => [P::SUPERIOR, 'Vestibular', 'Palatino'], 'Arcada inferior' => [P::INFERIOR, 'Lingual', 'Vestibular']] as $arcada => [$piezas, $caraA, $caraB])
                @php $caras = $arcada === 'Arcada superior' ? [[$caraA, P::VESTIBULAR], [$caraB, P::LINGUAL]] : [[$caraA, P::LINGUAL], [$caraB, P::VESTIBULAR]]; @endphp
                <div class="titulo-tarjeta"><h2>{{ $arcada }}</h2></div>
                <div class="perio-scroll">
                    <table class="perio">
                        <thead><tr><th></th>@foreach ($piezas as $p)<th @class(['ausente' => $pz->get($p)?->ausente])>{{ $p }}</th>@endforeach</tr></thead>
                        <tbody>
                            <tr class="fila-pieza"><th>Ausente</th>@foreach ($piezas as $p)<td><input type="checkbox" name="ausente[{{ $p }}]" value="1" @checked($pz->get($p)?->ausente) @disabled(! $editable) aria-label="Pieza {{ $p }} ausente"></td>@endforeach</tr>
                            <tr class="fila-pieza"><th>Movilidad</th>@foreach ($piezas as $p)<td><input class="n1" inputmode="numeric" name="mov[{{ $p }}]" value="{{ $pz->get($p)?->movilidad }}" @readonly(! $editable) aria-label="Movilidad {{ $p }}"></td>@endforeach</tr>
                            <tr class="fila-pieza"><th>Furca</th>@foreach ($piezas as $p)<td><input class="n1" inputmode="numeric" name="furca[{{ $p }}]" value="{{ $pz->get($p)?->furca }}" @readonly(! $editable) aria-label="Furca {{ $p }}"></td>@endforeach</tr>
                            @foreach ($caras as [$cara, $sitios])
                                <tr class="separador"><th colspan="{{ count($piezas) + 1 }}">{{ $cara }}</th></tr>
                                @foreach (['ps' => 'PS', 'rec' => 'REC', 'bop' => 'Sangrado', 'placa' => 'Placa'] as $campo => $etq)
                                    <tr>
                                        <th>{{ $etq }}</th>
                                        @foreach ($piezas as $p)
                                            <td @class(['tres', 'ausente' => $pz->get($p)?->ausente])>
                                                @foreach (P::sitiosEnPantalla($p, $sitios) as $s)
                                                    @php $m = $med[$p.'-'.$s] ?? null; @endphp
                                                    @if (in_array($campo, ['ps', 'rec']))
                                                        @php $v = $campo === 'ps' ? $m?->profundidad_sondaje : $m?->recesion; @endphp
                                                        <input class="n1 {{ $campo === 'ps' ? $nivel($v) : '' }}" inputmode="numeric" name="{{ $campo }}[{{ $p }}][{{ $s }}]" value="{{ $v }}" @readonly(! $editable) aria-label="{{ $etq }} {{ $p }} {{ $s }}">
                                                    @else
                                                        @php $on = $campo === 'bop' ? $m?->sangrado : $m?->placa; @endphp
                                                        <label class="punto-perio {{ $campo }}"><input type="checkbox" name="{{ $campo }}[{{ $p }}][{{ $s }}]" value="1" @checked($on) @disabled(! $editable) aria-label="{{ $etq }} {{ $p }} {{ $s }}"><span></span></label>
                                                    @endif
                                                @endforeach
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
            <div class="acciones" style="padding:16px 20px">
                <span class="leyenda-perio"><i class="ps-sana"></i>PS ≤ 3 <i class="ps-moderada"></i>4 a 5 <i class="ps-grave"></i>≥ 6 mm · <i class="bop"></i>sangrado <i class="placa"></i>placa</span>
                @if ($editable)<button class="boton derecha" type="submit">Guardar medidas</button>@endif
            </div>
        </form>
    @endif

    @if ($versiones->count() > 1)
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Historial</h2></div>
            <table>
                <thead><tr><th>Atención</th><th class="num">Sangrado</th><th class="num">PS media</th><th class="num">Bolsas ≥ 4</th></tr></thead>
                <tbody>
                @foreach ($versiones->reverse() as $v)
                    @php $v->load('piezas', 'mediciones'); $i = $v->indices(); @endphp
                    <tr><td><a href="{{ route('periodontogramas.show', $v->atencion) }}">{{ hora_local($v->atencion->creado_en) }}</a></td><td class="num">{{ $i['sangrado'] ?? '—' }} %</td><td class="num">{{ $i['ps_media'] ?? '—' }} mm</td><td class="num">{{ $i['bolsas_4'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
