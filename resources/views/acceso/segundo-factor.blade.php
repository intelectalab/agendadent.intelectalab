@extends('layout')
@section('titulo', 'Verificación')

@section('contenido')
    <div class="login">
        <h1>Verificación en dos pasos</h1>
        <p class="sub">Abre tu aplicación de autenticación y escribe el código de AgendaDent.</p>
        <div class="tarjeta">
            <form method="post" action="{{ route('segundo-factor.verificar') }}">
                @csrf
                <div @class(['campo', 'invalido' => $errors->has('codigo')])>
                    <label for="codigo">Código de 6 dígitos</label>
                    <input id="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="codigo" required autofocus>
                    @error('codigo')<div class="error">{{ $message }}</div>@enderror
                </div>
                <button class="boton" type="submit">Verificar</button>
            </form>
        </div>
        <form method="post" action="{{ route('salir') }}" style="margin-top:14px">@csrf<button class="enlace-boton" type="submit">Ingresar con otra cuenta</button></form>
    </div>
@endsection
