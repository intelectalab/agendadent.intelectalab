@extends('layout')
@section('titulo', 'Mi cuenta')

@section('contenido')
    <div class="encabezado"><div><h1>Mi cuenta</h1><div class="sub">{{ $usuario->nombre }} · {{ $usuario->correo }}</div></div></div>

    @if (session('aviso'))<div class="nota-ancha">{{ session('aviso') }}</div>@endif

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Cambiar contraseña</h2></div>
            <form class="ficha una-columna" method="post" action="{{ route('cuenta.clave') }}">
                @csrf @method('put')
                <div @class(['campo', 'invalido' => $errors->has('clave_actual')])>
                    <label for="clave_actual">Contraseña actual</label>
                    <input id="clave_actual" name="clave_actual" type="password" autocomplete="current-password" required>
                    @error('clave_actual')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div @class(['campo', 'invalido' => $errors->has('clave')])>
                    <label for="clave">Nueva contraseña</label>
                    <input id="clave" name="clave" type="password" autocomplete="new-password" required minlength="10">
                    @error('clave')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="campo">
                    <label for="clave_confirmation">Repite la nueva contraseña</label>
                    <input id="clave_confirmation" name="clave_confirmation" type="password" autocomplete="new-password" required>
                </div>
                <p class="ayuda">Al menos 10 caracteres, con letras y números.</p>
                <div class="acciones"><button class="boton" type="submit">Cambiar contraseña</button></div>
            </form>
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Segundo factor</h2></div>
            <div class="datos">
                @if ($usuario->segundo_factor_activado_en)
                    <p><span class="etiqueta">Activo</span> desde el {{ hora_local($usuario->segundo_factor_activado_en, 'd/m/Y') }}.</p>
                    <p class="sub">Si cambias de teléfono, pide al administrador que lo restablezca.</p>
                @else
                    <p>Agrega un código de tu teléfono al ingresar. {{ $usuario->requiereSegundoFactor() ? 'Es obligatorio para tu rol.' : 'Es opcional para tu rol.' }}</p>
                    <a class="boton" href="{{ route('cuenta.segundo-factor') }}">Activar segundo factor</a>
                @endif
            </div>
        </div>
    </div>
@endsection
