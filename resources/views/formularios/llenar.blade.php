@extends('layout')
@section('titulo', $formulario->nombre)

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> / {{ $formulario->nombre }}</div>
    <div class="encabezado"><div><h1>{{ $formulario->nombre }}</h1><div class="sub">Versión {{ $formulario->version }} · llenado en la clínica con el paciente</div></div></div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    <div class="tarjeta">
        <form method="post" action="{{ route('formularios.guardar', [$paciente, $formulario]) }}" class="ficha una-columna" novalidate>
            @csrf
            @include('formularios._campos', ['campos' => $formulario->campos])
            <div class="acciones"><button class="boton">Guardar respuestas</button></div>
        </form>
    </div>
@endsection
