@extends('layout')
@section('titulo', 'Activar segundo factor')

@section('contenido')
    <div class="login" style="max-width:520px">
        <h1>Activa el segundo factor</h1>
        @if ($obligatorio)<p class="sub">Tu rol accede a información clínica o administra la clínica: el segundo factor es obligatorio.</p>@endif
        <div class="tarjeta">
            <form method="post" action="{{ route('cuenta.segundo-factor.activar') }}">
                @csrf
                <ol class="pasos">
                    <li>Instala <strong>Google Authenticator</strong> o <strong>Microsoft Authenticator</strong> en tu teléfono.</li>
                    <li>Escanea este código:
                        <div class="qr">{!! $qr !!}</div>
                        <span class="sub">¿No puedes escanear? Ingresa esta clave: <code class="mono">{{ $secreto }}</code></span>
                    </li>
                    <li>Escribe el código de 6 dígitos que muestra la aplicación.</li>
                </ol>
                <div @class(['campo', 'invalido' => $errors->has('codigo')])>
                    <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" class="codigo" required autofocus aria-label="Código de 6 dígitos">
                    @error('codigo')<div class="error">{{ $message }}</div>@enderror
                </div>
                <button class="boton" type="submit">Activar</button>
            </form>
        </div>
    </div>
@endsection
