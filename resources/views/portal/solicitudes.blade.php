@extends('layout')
@section('titulo', 'Solicitudes de cita')

@php use App\Domain\Portal\Modelos\SolicitudCita as S; @endphp

@section('contenido')
    <div class="encabezado"><div><h1>Solicitudes de cita</h1><div class="sub">Pedidos hechos desde el portal. No ocupan sillón hasta que los confirmas en la agenda.</div></div></div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    <div class="tarjeta">
        @if ($pendientes->isEmpty())
            <div class="vacio">No hay solicitudes pendientes.</div>
        @else
            <table>
                <thead><tr><th>Paciente</th><th>Prefiere</th><th>Motivo</th><th>Odontólogo</th><th></th></tr></thead>
                <tbody>
                @foreach ($pendientes as $s)
                    <tr>
                        <td><a href="{{ route('pacientes.show', $s->paciente) }}">{{ $s->paciente->nombreCompleto() }}</a><span class="sub bloque mono">{{ $s->paciente->telefono }}</span></td>
                        <td>{{ $s->fecha_preferida->format('d/m/Y') }}<span class="sub bloque">{{ S::FRANJAS[$s->franja_preferida] }} · {{ $s->sede->nombre }}</span></td>
                        <td>{{ $s->motivo }}</td>
                        <td>{{ $s->profesional?->nombreCompleto() ?? 'Cualquiera' }}</td>
                        <td style="white-space:nowrap">
                            <a class="boton chico" href="{{ route('agenda.citas.create', ['paciente' => $s->paciente->uuid, 'fecha' => $s->fecha_preferida->toDateString(), 'hora' => ['manana' => '09:00', 'tarde' => '15:00', 'noche' => '18:00'][$s->franja_preferida], 'motivo' => $s->motivo, 'solicitud' => $s->uuid]) }}">Agendar</a>
                            <details class="anular"><summary class="boton sec chico">No se puede</summary>
                                <form method="post" action="{{ route('solicitudes.rechazar', $s) }}">@csrf<input name="respuesta" placeholder="Mensaje para el paciente" required><button class="boton chico">Enviar</button></form>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @if ($recientes->isNotEmpty())
        <div class="tarjeta separada">
            <div class="titulo-tarjeta"><h2>Atendidas recientemente</h2></div>
            @foreach ($recientes as $s)
                <div class="asunto"><div>{{ $s->paciente->nombreCompleto() }} <span class="sub">· pidió el {{ $s->fecha_preferida->format('d/m/Y') }}{{ $s->respuesta ? ' · '.$s->respuesta : '' }}</span></div><span class="etiqueta {{ ['confirmada' => 'firmada', 'rechazada' => 'roja'][$s->estado] ?? 'gris' }}">{{ S::ESTADOS[$s->estado] }}</span></div>
            @endforeach
        </div>
    @endif
@endsection
