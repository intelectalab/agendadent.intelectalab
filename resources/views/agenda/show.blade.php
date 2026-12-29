@extends('layout')
@section('titulo', 'Cita')

@php
    use App\Domain\Agenda\Modelos\Cita;
    $ini = $cita->inicia_en->copy()->timezone($zona);
    $usuario = auth()->user();
    $botones = [
        'confirmada' => ['Confirmar asistencia', 'gestionar_citas', 'sec'],
        'en_sala_espera' => ['Marcar llegada', 'marcar_llegada', ''],
        'en_atencion' => ['Pasar a sillón', 'marcar_llegada', ''],
        'atendida' => ['Marcar como atendida', 'marcar_llegada', ''],
        'no_asistio' => ['No asistió', 'gestionar_citas', 'sec'],
    ];
@endphp

@section('contenido')
    <div class="migas"><a href="{{ route('agenda.index', ['fecha' => $ini->format('Y-m-d')]) }}">Agenda</a> › Cita</div>
    <div class="encabezado">
        <div>
            <h1>{{ $cita->paciente->nombreCompleto() }}</h1>
            <div class="sub">{{ ucfirst($ini->locale('es')->isoFormat('dddd D [de] MMMM')) }} · {{ $ini->format('H:i') }} a {{ $cita->termina_en->timezone($zona)->format('H:i') }}</div>
        </div>
        <span class="etiqueta grande estado-{{ $cita->estado }} derecha">{{ Cita::ESTADOS[$cita->estado] }}</span>
    </div>

    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla">
        <div class="tarjeta">
            <dl class="datos">
                <dt>Profesional</dt><dd>{{ $cita->profesional->nombreCompleto() }}</dd>
                <dt>Sillón</dt><dd>{{ $cita->sillon->nombre }} · {{ $cita->sillon->sede->nombre }}</dd>
                <dt>Motivo</dt><dd>{{ $cita->motivo ?: 'Sin indicar' }}</dd>
                @if ($cita->llego_el)<dt>Llegada</dt><dd>{{ $cita->llego_el->timezone($zona)->format('H:i') }}</dd>@endif
                @if ($cita->paso_a_sillon_el)<dt>Pasó a sillón</dt><dd>{{ $cita->paso_a_sillon_el->timezone($zona)->format('H:i') }} · esperó {{ $cita->minutosDeEspera() }} min</dd>@endif
                @if ($cita->motivo_cancelacion)<dt>Motivo de cancelación</dt><dd>{{ $cita->motivo_cancelacion }}</dd>@endif
                <dt>Paciente</dt><dd><a href="{{ route('pacientes.show', $cita->paciente) }}">Ver ficha del paciente</a></dd>
            </dl>
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Acciones</h2></div>
            <div class="acciones-cita">
                @foreach ($botones as $estado => [$texto, $permiso, $clase])
                    @if ($cita->puedePasarA($estado) && $usuario->tienePermiso($permiso))
                        <form method="post" action="{{ route('agenda.citas.estado', $cita) }}">
                            @csrf
                            <input type="hidden" name="estado" value="{{ $estado }}">
                            <button class="boton {{ $clase }}" type="submit">{{ $texto }}</button>
                        </form>
                    @endif
                @endforeach

                @if ($cita->estado === 'en_atencion' && $usuario->tienePermiso('registrar_atencion') && ! $cita->atencion)
                    <a class="boton" href="{{ route('atenciones.create', ['paciente' => $cita->paciente, 'cita' => $cita->uuid]) }}">Registrar atención</a>
                @endif
                @if ($cita->atencion && $usuario->tienePermiso('ver_historia_clinica'))
                    <a class="boton sec" href="{{ route('atenciones.show', $cita->atencion) }}">Ver atención registrada</a>
                @endif

                @if ($cita->esEditable() && $usuario->tienePermiso('gestionar_citas'))
                    <a class="boton sec" href="{{ route('agenda.citas.edit', $cita) }}">Reprogramar</a>
                @endif

                @if ($cita->puedePasarA('cancelada') && $usuario->tienePermiso('gestionar_citas'))
                    <form method="post" action="{{ route('agenda.citas.estado', $cita) }}" class="cancelar">
                        @csrf
                        <input type="hidden" name="estado" value="cancelada">
                        <input name="motivo" required maxlength="500" placeholder="Motivo de la cancelación" aria-label="Motivo de la cancelación">
                        <button class="boton peligro" type="submit">Cancelar cita</button>
                    </form>
                @endif

                @if (in_array($cita->estado, ['atendida', 'no_asistio', 'cancelada']))
                    <p class="sub">Esta cita está cerrada y ya no cambia de estado.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
