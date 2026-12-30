@extends('layout')
@section('titulo', 'Respuestas · '.$respuesta->paciente->nombreCompleto())

@php $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.show', $respuesta->paciente) }}">{{ $respuesta->paciente->nombreCompleto() }}</a> / {{ $respuesta->formulario->nombre }}</div>
    <div class="encabezado">
        <div><h1>{{ $respuesta->formulario->nombre }}</h1><div class="sub">Versión {{ $respuesta->version_formulario }} · {{ $respuesta->origen === 'portal' ? 'respondido por el paciente en el portal' : 'llenado en la clínica' }} el {{ $respuesta->completado_en->timezone($z)->format('d/m/Y H:i') }}</div></div>
        <div class="derecha botones">
            @if ($respuesta->revisado_por_id)
                <span class="etiqueta firmada">Revisado por {{ $respuesta->revisadoPor->nombre }}</span>
            @elseif (auth()->user()->tienePermiso('ver_historia_clinica'))
                <form method="post" action="{{ route('formularios.revisar', $respuesta) }}">@csrf<button class="boton">Marcar como revisado</button></form>
            @endif
        </div>
    </div>
    @if ($respuesta->tiene_alertas)<div class="error-caja">Hay respuestas que piden atención antes de tratar al paciente.</div>@endif
    <div class="tarjeta">
        <table>
            <tbody>
            @foreach ($respuesta->campos as $c)
                <tr @class(['alerta-fila' => $respuesta->esAlerta($c)])><td style="width:55%">{{ $c['etiqueta'] }}</td><td><strong>{{ $respuesta->texto($c) }}</strong></td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
