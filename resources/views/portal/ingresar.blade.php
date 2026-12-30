@extends('portal.layout')
@section('titulo', 'Ingresar')

@section('contenido')
    <div class="tarjeta portal-caja">
        <h1>Portal del paciente</h1>
        <p class="sub">Revisa tus citas, tu cuenta y completa tu ficha antes de venir.</p>
        <form method="post" action="{{ route('portal.autenticar', $portalEmpresa->uuid) }}" class="ficha una-columna" novalidate>
            @csrf
            <div @class(['campo', 'invalido' => $errors->has('correo')])><label for="correo">Correo</label><input id="correo" type="email" name="correo" value="{{ old('correo') }}" autocomplete="username" autofocus>@error('correo')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="campo"><label for="clave">Contraseña</label><input id="clave" type="password" name="clave" autocomplete="current-password"></div>
            <div class="acciones"><button class="boton">Ingresar</button></div>
        </form>
        <p class="sub">¿No tienes acceso u olvidaste tu contraseña? Pídele a la clínica que te envíe un enlace nuevo.</p>
    </div>
@endsection
