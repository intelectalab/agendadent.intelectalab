@extends('layout')
@section('titulo', 'Controles')

@php
    use App\Domain\Controles\Modelos\ControlProgramado;
    use App\Http\Controllers\ControlController;
    $relativo = function ($fecha) use ($hoy) {
        $d = (int) $hoy->diffInDays($fecha, false);
        return match (true) { $d === 0 => 'hoy', $d === 1 => 'mañana', $d === -1 => 'ayer', $d < 0 => 'hace '.abs($d).' días', default => 'en '.$d.' días' };
    };
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Recordatorios de control</h1>
            <div class="sub">Se programan solos al firmar cada atención. WhatsApp avisa solo cuando faltan {{ $general->dias_antelacion }} días; aquí se avisa a mano, se agenda o se descarta con motivo.</div>
        </div>
        <a class="boton sec derecha" href="{{ route('mensajes.index') }}">Mensajes enviados</a>
    </div>

    <div class="cifras">
        <div @class(['cifra', 'deuda' => $grupos['vencidos'][1]->count()])><span>Vencidos sin agendar</span><strong>{{ $grupos['vencidos'][1]->count() }}</strong></div>
        <div class="cifra"><span>Vencen en {{ $general->dias_antelacion }} días</span><strong>{{ $grupos['proximos'][1]->count() }}</strong></div>
        <div class="cifra"><span>Agendados (90 días)</span><strong>{{ $conteo['agendados'] }}</strong></div>
        <div class="cifra"><span>Regla general</span><strong>{{ $general->meses_hasta_control }} meses</strong></div>
    </div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <div class="segmentado">
                <button type="submit" name="ver" value="pendientes" @class(['activo' => $ver === 'pendientes'])>Pendientes · {{ $conteo['pendientes'] }}</button>
                <button type="submit" name="ver" value="agendados" @class(['activo' => $ver === 'agendados'])>Agendados · {{ $conteo['agendados'] }}</button>
                <button type="submit" name="ver" value="descartados" @class(['activo' => $ver === 'descartados'])>Descartados · {{ $conteo['descartados'] }}</button>
            </div>
        </form>

        @if ($ver === 'pendientes')
            @if ($conteo['pendientes'] === 0)
                <div class="vacio">No hay controles pendientes. Aparecerán aquí cuando se firmen atenciones.</div>
            @endif
            @foreach ($grupos as $clave => [$titulo, $controles])
                @continue($controles->isEmpty())
                <div class="grupo-control {{ $clave }}"><strong>{{ $titulo }}</strong><span class="sub">{{ $controles->count() }}</span></div>
                <table class="tabla-controles">
                    <tbody>
                    @foreach ($controles as $c)
                        @php $wa = ControlController::whatsapp($c->paciente->telefono); @endphp
                        <tr>
                            <td>
                                <a href="{{ route('pacientes.show', $c->paciente) }}"><strong>{{ $c->paciente->nombreCompleto() }}</strong></a>
                                <span class="sub bloque">{{ $c->paciente->telefono ?: 'Sin teléfono' }} · {{ $c->servicio?->nombre ?? 'Control general' }} · {{ $c->profesional->nombres }} {{ \Illuminate\Support\Str::before($c->profesional->apellidos, ' ') }}</span>
                            </td>
                            <td class="mono">{{ $c->vence_el->format('d/m/Y') }}<span class="sub bloque">{{ $relativo($c->vence_el) }}</span></td>
                            <td>
                                @if ($c->estado === 'avisado')
                                    <span class="etiqueta firmada">Avisado {{ $c->avisos > 1 ? $c->avisos.' veces' : '' }}</span>
                                    <span class="sub bloque">{{ $c->avisado_en->timezone(config('agendadent.zona_horaria'))->format('d/m H:i') }}</span>
                                @else
                                    <span class="etiqueta borrador">Por avisar</span>
                                @endif
                            </td>
                            <td><div class="acciones-control">
                                @if ($wa)
                                    <form method="post" action="{{ route('controles.avisar', $c) }}" target="_blank" data-recargar>
                                        @csrf <input type="hidden" name="canal" value="whatsapp">
                                        <button class="boton chico" type="submit">WhatsApp</button>
                                    </form>
                                @endif
                                <form method="post" action="{{ route('controles.avisar', $c) }}">
                                    @csrf <button class="boton sec chico" type="submit" title="Registra que se avisó por llamada u otro medio">Avisado</button>
                                </form>
                                <a class="boton sec chico" href="{{ route('agenda.citas.create', ['paciente' => $c->paciente->uuid, 'motivo' => 'Control']) }}">Agendar</a>
                                <details class="descartar">
                                    <summary class="boton sec chico">Descartar</summary>
                                    <form method="post" action="{{ route('controles.descartar', $c) }}" class="caja-descartar">
                                        @csrf
                                        <label for="motivo-{{ $c->uuid }}">Motivo</label>
                                        <select id="motivo-{{ $c->uuid }}" name="motivo" required>
                                            <option value="No contesta después de varios intentos">No contesta después de varios intentos</option>
                                            <option value="Se atiende en otra clínica">Se atiende en otra clínica</option>
                                            <option value="Se mudó de ciudad">Se mudó de ciudad</option>
                                            <option value="El paciente no desea el control">El paciente no desea el control</option>
                                            <option value="Paciente fallecido">Paciente fallecido</option>
                                        </select>
                                        <label class="check"><input type="checkbox" name="no_desea" value="1"> No quiere recibir más recordatorios</label>
                                        <button class="boton peligro chico" type="submit">Descartar control</button>
                                    </form>
                                </details>
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endforeach
        @else
            @if ($lista->isEmpty())
                <div class="vacio">Nada en los últimos 90 días.</div>
            @else
                <table>
                    <thead><tr><th>Paciente</th><th>Vencía</th><th>{{ $ver === 'agendados' ? 'Cita' : 'Motivo' }}</th></tr></thead>
                    <tbody>
                    @foreach ($lista as $c)
                        <tr>
                            <td><a href="{{ route('pacientes.show', $c->paciente) }}"><strong>{{ $c->paciente->nombreCompleto() }}</strong></a><span class="sub bloque">{{ $c->servicio?->nombre ?? 'Control general' }}</span></td>
                            <td class="mono">{{ $c->vence_el->format('d/m/Y') }}</td>
                            <td>
                                @if ($ver === 'agendados')
                                    <a class="mono" href="{{ route('agenda.index', ['fecha' => $c->cita->inicia_en->timezone(config('agendadent.zona_horaria'))->format('Y-m-d')]) }}">{{ $c->cita->inicia_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y H:i') }}</a>
                                @else
                                    {{ $c->motivo_descarte }}<span class="sub bloque">{{ $c->descartadoPor?->nombre ?? 'Automático' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @endif
    </div>

    @if ($puedeReglas)
        <details class="tarjeta reglas-control" @if ($errors->any()) open @endif>
            <summary class="titulo-tarjeta"><h2>Reglas de control</h2><span class="sub derecha">A cuántos meses toca el próximo control</span></summary>
            <form method="post" action="{{ route('controles.reglas', ['ver' => $ver]) }}" class="datos">
                @csrf
                <div class="fila-reglas">
                    <div class="campo"><label for="general_meses">Regla general (meses)</label><input id="general_meses" type="number" min="1" max="60" name="general_meses" value="{{ old('general_meses', $general->meses_hasta_control) }}"></div>
                    <div class="campo"><label for="dias_antelacion">Avisar con anticipación (días)</label><input id="dias_antelacion" type="number" min="0" max="90" name="dias_antelacion" value="{{ old('dias_antelacion', $general->dias_antelacion) }}"></div>
                </div>
                <p class="sub">Si un servicio tiene su propio plazo, se usa ese cuando es el procedimiento principal de la atención. Vacío = usa la regla general.</p>
                <table>
                    <thead><tr><th>Servicio</th><th class="num">Meses hasta el control</th></tr></thead>
                    <tbody>
                    @foreach ($servicios as $s)
                        <tr><td>{{ $s->nombre }}</td><td class="num"><input class="mes-regla" type="number" min="1" max="60" name="meses[{{ $s->uuid }}]" value="{{ old('meses.'.$s->uuid, $reglas[$s->id] ?? '') }}" placeholder="{{ $general->meses_hasta_control }}" aria-label="Meses para {{ $s->nombre }}"></td></tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="acciones"><button class="boton" type="submit">Guardar reglas</button></div>
            </form>
        </details>
    @endif
@endsection
