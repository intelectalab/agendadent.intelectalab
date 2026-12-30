@extends('layout')
@section('titulo', 'Registrar ciclo')

@php use App\Domain\Esterilizacion\Modelos\ControlEsterilizacion as K; $ahora = now(config('agendadent.zona_horaria')); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('esterilizacion.index') }}">Esterilización</a> / Registrar ciclo</div>
    <div class="encabezado"><div><h1>Registrar ciclo</h1><div class="sub">Una vez guardado no se edita: si algo salió mal, se anula con motivo y se repite.</div></div></div>
    @if ($equipo->alertas())<div class="error-caja">{{ implode(' ', $equipo->alertas()) }}</div>@endif

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('esterilizacion.ciclos.store') }}" novalidate>
            @csrf
            <div class="campo"><label for="equipo">Equipo</label>
                <select id="equipo" name="equipo" onchange="location.href='?equipo='+this.value">@foreach ($equipos as $e)<option value="{{ $e->uuid }}" @selected($e->id === $equipo->id)>{{ $e->nombre }}</option>@endforeach</select>
            </div>
            <div @class(['campo', 'invalido' => $errors->has('programa')])><label for="programa">Programa</label><input id="programa" name="programa" maxlength="60" required value="{{ old('programa') }}" placeholder="134 °C envuelto">@error('programa')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="campo"><label for="inicio_en">Inicio</label><input id="inicio_en" type="datetime-local" name="inicio_en" required value="{{ old('inicio_en', $ahora->copy()->subMinutes(45)->format('Y-m-d\TH:i')) }}"></div>
            <div class="campo"><label for="fin_en">Fin</label><input id="fin_en" type="datetime-local" name="fin_en" value="{{ old('fin_en', $ahora->format('Y-m-d\TH:i')) }}"></div>
            <div class="campo"><label for="temperatura">Temperatura (°C)</label><input id="temperatura" type="number" step="0.1" name="temperatura" value="{{ old('temperatura') }}"></div>
            <div class="campo"><label for="presion">Presión (bar)</label><input id="presion" type="number" step="0.01" name="presion" value="{{ old('presion') }}"></div>
            <div class="campo"><label for="duracion_min">Duración (min)</label><input id="duracion_min" type="number" name="duracion_min" value="{{ old('duracion_min') }}"></div>
            <div class="campo"><label for="tipo_instrumental">Instrumental</label><input id="tipo_instrumental" name="tipo_instrumental" maxlength="120" value="{{ old('tipo_instrumental') }}" placeholder="Exploración, quirúrgico, profilaxis"></div>
            <div class="campo"><label for="control_tipo">Control del ciclo <span class="opcional">opcional</span></label><select id="control_tipo" name="control_tipo"><option value="">Ninguno</option>@foreach (K::TIPOS as $v => $t)<option value="{{ $v }}" @selected(old('control_tipo') === $v)>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="control_resultado">Resultado del control</label><select id="control_resultado" name="control_resultado"><option value="">—</option><option value="conforme">Conforme</option><option value="no_conforme">No conforme</option></select></div>
            <div @class(['campo', 'ancho', 'invalido' => $errors->has('resultado')])><label>Resultado del ciclo</label>
                <div class="segmentado"><label><input type="radio" name="resultado" value="conforme" @checked(old('resultado', 'conforme') === 'conforme')> Conforme</label><label><input type="radio" name="resultado" value="no_conforme" @checked(old('resultado') === 'no_conforme')> No conforme</label></div>
                @error('resultado')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo ancho"><label>Paquetes que salieron del ciclo <span class="opcional">uno por línea; cada uno recibe su código de etiqueta</span></label>
                @for ($i = 0; $i < 6; $i++)<input name="paquetes[]" maxlength="160" value="{{ old('paquetes.'.$i) }}" placeholder="{{ ['Kit de examen 1', 'Kit de examen 2', 'Kit de profilaxis', 'Kit de cirugía', '', ''][$i] }}" style="margin-bottom:6px">@endfor
            </div>
            <div @class(['campo', 'invalido' => $errors->has('caduca_el')])><label for="caduca_el">Caducan el</label><input id="caduca_el" type="date" name="caduca_el" value="{{ old('caduca_el') }}">@error('caduca_el')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="acciones"><button class="boton">Guardar ciclo</button><a class="boton sec" href="{{ route('esterilizacion.index') }}">Cancelar</a></div>
        </form>
    </div>
@endsection
