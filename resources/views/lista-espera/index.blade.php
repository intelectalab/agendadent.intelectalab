@extends('layout')
@section('titulo', 'Lista de espera')

@php use App\Domain\Agenda\Modelos\ListaEspera; $hoy = now(config('agendadent.zona_horaria'))->toDateString(); @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Lista de espera</h1>
            <div class="sub">Pacientes que quieren venir antes. Cuando se cancela una cita, la agenda propone a quién llamar.</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <form class="buscador" method="get">
                <div class="segmentado">
                    <button type="submit" name="ver" value="activa" @class(['activo' => $ver === 'activa'])>Esperando</button>
                    <button type="submit" name="ver" value="historial" @class(['activo' => $ver !== 'activa'])>Historial</button>
                </div>
            </form>
            @if ($entradas->isEmpty())
                <div class="vacio">{{ $ver === 'activa' ? 'Nadie en espera.' : 'Sin historial.' }}</div>
            @else
                <table>
                    <thead><tr><th>Paciente</th><th>Para</th><th>Disponible</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($entradas as $e)
                        <tr>
                            <td><a href="{{ route('pacientes.show', $e->paciente) }}"><strong>{{ $e->paciente->nombreCompleto() }}</strong></a>
                                @if ($e->prioridad === 'alta')<span class="etiqueta naranja">Prioridad</span>@endif
                                <span class="sub bloque">{{ $e->paciente->telefono ?? 'Sin teléfono' }} · en lista desde {{ hora_local($e->registrada_el, 'd/m') }}</span></td>
                            <td>{{ $e->servicio?->nombre ?? 'Consulta' }}<span class="sub bloque">{{ $e->profesional?->nombreCompleto() ?? 'Cualquier profesional' }}</span></td>
                            <td class="mono">{{ $e->disponible_desde->format('d/m') }}{{ $e->disponible_hasta ? ' – '.$e->disponible_hasta->format('d/m') : ' en adelante' }}<span class="sub bloque">{{ ListaEspera::TURNOS[$e->turno] }}</span></td>
                            <td><span @class(['etiqueta', 'firmada' => $e->estado === 'agendada', 'gris' => in_array($e->estado, ['vencida', 'cancelada'])])>{{ ListaEspera::ESTADOS[$e->estado] }}</span>
                                @if ($e->cita)<span class="sub bloque">{{ hora_local($e->cita->inicia_en, 'd/m H:i') }}</span>@endif</td>
                            <td class="num" style="white-space:nowrap">
                                @if ($e->estado === 'activa')
                                    <a class="boton chico" href="{{ route('agenda.citas.create', ['paciente' => $e->paciente->uuid, 'fecha' => max($hoy, $e->disponible_desde->toDateString()), 'motivo' => $e->servicio?->nombre]) }}">Agendar</a>
                                    <form method="post" action="{{ route('lista-espera.cancelar', $e) }}" style="display:inline">@csrf<button class="boton sec chico">Quitar</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Agregar a la lista</h2></div>
            <form method="post" action="{{ route('lista-espera.store') }}" class="ficha una-columna">
                @csrf
                <div class="campo"><label for="paciente">Paciente</label><select id="paciente" name="paciente" required><option value="">Selecciona</option>@foreach ($pacientes as $p)<option value="{{ $p->uuid }}" @selected(old('paciente', $pacienteElegido) === $p->uuid)>{{ $p->nombreCompleto() }}</option>@endforeach</select></div>
                @if ($sedes->count() > 1)
                    <div class="campo"><label for="sede">Sede</label><select id="sede" name="sede">@foreach ($sedes as $s)<option value="{{ $s->uuid }}">{{ $s->nombre }}</option>@endforeach</select></div>
                @endif
                <div class="campo"><label for="servicio">Para <span class="opcional">opcional</span></label><select id="servicio" name="servicio"><option value="">Consulta</option>@foreach ($servicios as $s)<option value="{{ $s->uuid }}">{{ $s->nombre }}</option>@endforeach</select></div>
                <div class="campo"><label for="profesional">Con <span class="opcional">opcional</span></label><select id="profesional" name="profesional"><option value="">Cualquier profesional</option>@foreach ($profesionales as $pr)<option value="{{ $pr->uuid }}">{{ $pr->nombreCompleto() }}</option>@endforeach</select></div>
                <div class="campo-doble">
                    <div class="campo"><label for="desde">Desde</label><input id="desde" type="date" name="disponible_desde" min="{{ $hoy }}" value="{{ old('disponible_desde', $hoy) }}" required></div>
                    <div class="campo"><label for="hasta">Hasta <span class="opcional">opcional</span></label><input id="hasta" type="date" name="disponible_hasta" value="{{ old('disponible_hasta') }}"></div>
                </div>
                <div class="campo-doble">
                    <div class="campo"><label for="turno">Turno</label><select id="turno" name="turno">@foreach (ListaEspera::TURNOS as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="campo"><label for="prioridad">Prioridad</label><select id="prioridad" name="prioridad"><option value="normal">Normal</option><option value="alta">Alta (dolor, urgencia)</option></select></div>
                </div>
                <div class="campo"><label for="notas">Notas <span class="opcional">opcional</span></label><input id="notas" name="notas" maxlength="500" placeholder="Prefiere después de las 5 pm…" value="{{ old('notas') }}"></div>
                <div class="acciones"><button class="boton sec">Agregar</button></div>
            </form>
        </div>
    </div>
@endsection
