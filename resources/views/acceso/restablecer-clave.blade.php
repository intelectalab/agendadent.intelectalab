@extends('layout')

@section('titulo', 'Contraseña nueva')

@section('pantalla')
    <div class="acceso">
        @include('acceso.arte')
        <section class="acceso-panel">
            <div class="acceso-caja">
                <h1>Elige tu contraseña nueva</h1>
                <div class="sub">Usa al menos 10 caracteres, con letras y números.</div>
                <form method="post" action="{{ route('clave.guardar', $token) }}" novalidate>
                    @csrf
                    <div class="campo @error('clave') invalido @enderror">
                        <label for="clave">Contraseña nueva</label>
                        <input id="clave" name="clave" type="password" autocomplete="new-password" autofocus>
                        @error('clave')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="campo">
                        <label for="clave_confirmation">Repítela</label>
                        <input id="clave_confirmation" name="clave_confirmation" type="password" autocomplete="new-password">
                    </div>
                    <button class="boton" type="submit">Guardar contraseña</button>
                </form>
            </div>
        </section>
    </div>
@endsection
