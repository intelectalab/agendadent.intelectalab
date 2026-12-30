@extends('layout')
@section('titulo', 'Endodoncia')

@php
    use App\Domain\Endodoncia\Modelos\PruebaVitalidad as PV;
    use App\Domain\Endodoncia\Modelos\TratamientoEndodoncia as TE;
@endphp

@section('contenido')
    <div class="migas">
        <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>Ficha de endodoncia</h1>
            <div class="sub">Pruebas de vitalidad con pieza de control, diagnóstico pulpar y periapical, y conductometría con su referencia.</div>
        </div>
        <div class="derecha">
            <span class="etiqueta {{ $atencion->estaFirmada() ? 'firmada' : 'borrador' }}">{{ $atencion->estaFirmada() ? 'Firmada con la atención' : 'Borrador' }}</span>
        </div>
    </div>

    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Pruebas de vitalidad</h2><span class="sub derecha">Una respuesta solo significa algo comparada con un diente sano</span></div>
        @if ($pruebas->isEmpty())
            <div class="vacio chico">Sin pruebas registradas.</div>
        @else
            <table>
                <thead><tr><th>Pieza</th><th>Prueba</th><th>Resultado</th><th>Pieza de control</th><th></th></tr></thead>
                <tbody>
                @foreach ($pruebas as $p)
                    <tr>
                        <td class="mono"><strong>{{ $p->pieza_fdi }}</strong></td><td>{{ PV::TIPOS[$p->tipo] }}</td><td>{{ PV::RESULTADOS[$p->resultado] }}</td>
                        <td class="mono">{{ $p->pieza_control_fdi ?? '—' }}</td>
                        <td class="derecha">@if ($editable)<form method="post" action="{{ route('endodoncia.prueba.quitar', [$atencion, $p->id]) }}">@csrf @method('DELETE')<button class="boton sec chico">Quitar</button></form>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        @if ($editable)
            <form method="post" action="{{ route('endodoncia.prueba', $atencion) }}" class="fila-form">
                @csrf
                <div class="campo"><label>Pieza</label><select name="pieza_fdi" required>@foreach ($piezas as $c)<option @selected(old('pieza_fdi') == $c)>{{ $c }}</option>@endforeach</select></div>
                <div class="campo"><label>Prueba</label><select name="tipo">@foreach (PV::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Resultado</label><select name="resultado">@foreach (PV::RESULTADOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Pieza de control</label><select name="pieza_control_fdi"><option value="">—</option>@foreach ($piezas as $c)<option>{{ $c }}</option>@endforeach</select></div>
                <button class="boton sec" type="submit">Agregar prueba</button>
            </form>
        @endif
    </div>

    @foreach ($tratamientos as $t)
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta">
                <h2>Pieza {{ $t->pieza_fdi }}</h2>
                <span class="sub">{{ $t->sesiones }} {{ $t->sesiones === 1 ? 'sesión' : 'sesiones' }}</span>
                @if ($editable)<form class="derecha" method="post" action="{{ route('endodoncia.tratamiento.quitar', [$atencion, $t]) }}" onsubmit="return confirm('¿Quitar la ficha de esta pieza?')">@csrf @method('DELETE')<button class="boton sec chico">Quitar</button></form>@endif
            </div>
            <dl class="datos datos-2">
                <div><dt>Diagnóstico pulpar</dt><dd>{{ TE::PULPAR[$t->diagnostico_pulpar] }}</dd></div>
                <div><dt>Diagnóstico periapical</dt><dd>{{ TE::PERIAPICAL[$t->diagnostico_periapical] }}</dd></div>
                <div><dt>Instrumentación</dt><dd>{{ $t->tecnica_instrumentacion ?: '—' }}</dd></div>
                <div><dt>Obturación y cemento</dt><dd>{{ $t->tecnica_obturacion ?: '—' }}{{ $t->cemento ? ' · '.$t->cemento : '' }}</dd></div>
                @if ($t->complicaciones)<div><dt>Complicaciones</dt><dd>{{ $t->complicaciones }}</dd></div>@endif
            </dl>
            <table>
                <thead><tr><th>Conducto</th><th class="num">Longitud de trabajo</th><th>Referencia cuspídea</th><th>Lima maestra</th><th>Obturado</th></tr></thead>
                <tbody>
                @forelse ($t->conductos as $c)
                    <tr><td><strong>{{ TE::CONDUCTOS[$c->nombre] }}</strong></td><td class="num mono">{{ $c->longitud_trabajo_mm }} mm</td><td>{{ $c->referencia_cuspidea }}</td><td>{{ $c->lima_maestra ?: '—' }}</td><td>{{ $c->obturado ? 'Sí' : 'No' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="sub">Sin conductometría registrada.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endforeach

    @if ($editable)
        <form method="post" action="{{ route('endodoncia.tratamiento', $atencion) }}" class="tarjeta ficha" style="margin-top:20px">
            @csrf
            <div class="titulo-tarjeta ancho"><h2>Nueva ficha por pieza</h2></div>
            <div class="campo"><label>Pieza</label><select name="pieza_fdi">@foreach ($piezas as $c)<option @selected(old('pieza_fdi') == $c)>{{ $c }}</option>@endforeach</select></div>
            <div class="campo"><label>Sesiones</label><input type="number" min="1" max="10" name="sesiones" value="{{ old('sesiones', 1) }}"></div>
            <div class="campo"><label>Diagnóstico pulpar</label><select name="diagnostico_pulpar">@foreach (TE::PULPAR as $k => $v)<option value="{{ $k }}" @selected(old('diagnostico_pulpar') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label>Diagnóstico periapical</label><select name="diagnostico_periapical">@foreach (TE::PERIAPICAL as $k => $v)<option value="{{ $k }}" @selected(old('diagnostico_periapical') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label>Técnica de instrumentación</label><input name="tecnica_instrumentacion" value="{{ old('tecnica_instrumentacion') }}" placeholder="Ej. rotatoria, corona-ápice"></div>
            <div class="campo"><label>Técnica de obturación</label><input name="tecnica_obturacion" value="{{ old('tecnica_obturacion') }}" placeholder="Ej. condensación lateral"></div>
            <div class="campo"><label>Cemento</label><input name="cemento" value="{{ old('cemento') }}"></div>
            <div class="campo"><label>Complicaciones</label><input name="complicaciones" value="{{ old('complicaciones') }}"></div>
            <div class="ancho">
                <label>Conductometría</label>
                <table class="tabla-conductos">
                    <thead><tr><th>Conducto</th><th>Longitud (mm)</th><th>Referencia cuspídea</th><th>Lima maestra</th><th>Obturado</th></tr></thead>
                    <tbody>
                    @for ($i = 0; $i < 4; $i++)
                        <tr>
                            <td><select name="conductos[{{ $i }}][nombre]"><option value="">—</option>@foreach (TE::CONDUCTOS as $k => $v)<option value="{{ $k }}" @selected(old("conductos.$i.nombre") === $k)>{{ $v }}</option>@endforeach</select></td>
                            <td><input name="conductos[{{ $i }}][longitud]" inputmode="decimal" value="{{ old("conductos.$i.longitud") }}" placeholder="21.5"></td>
                            <td><input name="conductos[{{ $i }}][referencia]" value="{{ old("conductos.$i.referencia") }}" placeholder="Cúspide MV"></td>
                            <td><input name="conductos[{{ $i }}][lima]" value="{{ old("conductos.$i.lima") }}" placeholder="K 30"></td>
                            <td><input type="checkbox" name="conductos[{{ $i }}][obturado]" value="1"></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
            <div class="acciones"><button class="boton" type="submit">Guardar ficha</button></div>
        </form>
    @elseif ($tratamientos->isEmpty())
        <div class="tarjeta vacio" style="margin-top:20px">Esta atención no tiene fichas de endodoncia.</div>
    @endif
@endsection
