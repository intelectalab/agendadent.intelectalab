@extends('layout')

@section('titulo', 'Recuperar contraseña')

@section('pantalla')
    <div class="acceso">
        @include('acceso.arte')
        <section class="acceso-panel">
            <div class="acceso-caja">
                <a class="volver" href="{{ route('login') }}">← Volver a ingresar</a>
                <h1>¿Olvidaste tu contraseña?</h1>
                <div class="sub">Escribe el correo de tu cuenta y te enviaremos un enlace para elegir una nueva.</div>
                <form method="post" action="{{ route('clave.enviar') }}" novalidate>
                    @csrf
                    <div class="campo @error('correo') invalido @enderror">
                        <label for="correo">Correo</label>
                        <input id="correo" name="correo" type="email" value="{{ old('correo') }}" autocomplete="username" autofocus placeholder="nombre@clinica.com">
                        @error('correo')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <button class="boton" type="submit">Enviar enlace</button>
                </form>
            </div>
        </section>
    </div>
@endsection
