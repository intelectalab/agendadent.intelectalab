@extends('portal.layout')
@section('titulo', 'Activar acceso')

@section('contenido')
    <div class="tarjeta portal-caja">
        @if (! $cuenta)
            <h1>Enlace vencido</h1>
            <p class="sub">Este enlace ya se usó o venció. Pídele a la clínica que te envíe uno nuevo.</p>
            <a class="boton sec" href="{{ route('portal.ingresar', $portalEmpresa->uuid) }}">Ir a ingresar</a>
        @else
            <h1>Hola, {{ strtok($cuenta->paciente->nombres, ' ') }}</h1>
            <p class="sub">Elige una contraseña para entrar con {{ $cuenta->correo }}.</p>
            <form method="post" action="{{ route('portal.activar.guardar', [$portalEmpresa->uuid, $token]) }}" class="ficha una-columna" novalidate>
                @csrf
                <div @class(['campo', 'invalido' => $errors->has('clave')])><label for="clave">Contraseña</label><input id="clave" type="password" name="clave" autocomplete="new-password">@error('clave')<div class="error">{{ $message }}</div>@enderror<div class="sub">Al menos 8 caracteres, con letras y números.</div></div>
                <div class="campo"><label for="clave_confirmation">Repítela</label><input id="clave_confirmation" type="password" name="clave_confirmation" autocomplete="new-password"></div>
                <div class="acciones"><button class="boton">Activar mi acceso</button></div>
            </form>
        @endif
    </div>
@endsection
