@extends('layout')

@section('titulo', 'Iniciar sesión')

@section('contenido')
    <div class="login">
        <h1 style="margin-bottom:6px">Iniciar sesión</h1>
        <div class="encabezado"><div class="sub">Ingresa con el correo que te asignó tu clínica.</div></div>
        <div class="tarjeta">
            <form method="post" action="{{ url('/login') }}" novalidate>
                @csrf
                <div class="campo @error('correo') invalido @enderror">
                    <label for="correo">Correo</label>
                    <input id="correo" name="correo" type="email" value="{{ old('correo') }}" autocomplete="username" autofocus>
                    @error('correo')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="campo @error('clave') invalido @enderror">
                    <label for="clave">Contraseña</label>
                    <input id="clave" name="clave" type="password" autocomplete="current-password">
                    @error('clave')<div class="error">{{ $message }}</div>@enderror
                </div>
                <button class="boton" type="submit">Ingresar</button>
            </form>
        </div>

        @if ($usuariosDemo)
            <div class="tarjeta cuentas">
                <div class="titulo-tarjeta"><h2>Cuentas de prueba</h2><span class="sub derecha">Contraseña: <code>{{ config('agendadent.clave_demo') }}</code></span></div>
                <table>
                    @foreach ($usuariosDemo as $u)
                        <tr><td class="mono">{{ $u['correo'] }}</td><td>{{ $u['rol'] }}<br><span class="sub">{{ $u['clinica'] }}</span></td></tr>
                    @endforeach
                </table>
            </div>
        @endif
    </div>
@endsection
