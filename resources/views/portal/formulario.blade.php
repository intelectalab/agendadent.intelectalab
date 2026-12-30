@extends('portal.layout')
@section('titulo', $formulario->nombre)

@section('contenido')
    <div class="migas"><a href="{{ route('portal.inicio', $portalEmpresa->uuid) }}">Inicio</a> / {{ $formulario->nombre }}</div>
    <div class="tarjeta portal-caja ancha">
        <h1>{{ $formulario->nombre }}</h1>
        <p class="sub">Tus respuestas las ve solo el equipo de la clínica y ayudan a atenderte con seguridad.</p>
        @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('portal.formulario.responder', [$portalEmpresa->uuid, $formulario]) }}" class="ficha una-columna" novalidate>
            @csrf
            @include('formularios._campos', ['campos' => $formulario->campos])
            <div class="acciones"><button class="boton">Enviar respuestas</button></div>
        </form>
    </div>
@endsection
