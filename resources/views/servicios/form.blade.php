@extends('layout')
@section('titulo', $servicio->exists ? 'Editar servicio' : 'Nuevo servicio')

@section('contenido')
    <div class="migas"><a href="{{ route('servicios.index') }}">Servicios y precios</a> › {{ $servicio->exists ? $servicio->nombre : 'Nuevo servicio' }}</div>
    <div class="encabezado"><h1>{{ $servicio->exists ? 'Editar servicio' : 'Nuevo servicio' }}</h1></div>

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $servicio->exists ? route('servicios.update', $servicio) : route('servicios.store') }}">
            @csrf
            @if ($servicio->exists) @method('put') @endif

            <div @class(['campo', 'invalido' => $errors->has('codigo')])>
                <label for="codigo">Código interno</label>
                <input id="codigo" name="codigo" maxlength="30" value="{{ old('codigo', $servicio->codigo) }}" required placeholder="Ej. RES-01">
                @error('codigo')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('nombre')])>
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" maxlength="255" value="{{ old('nombre', $servicio->nombre) }}" required placeholder="Ej. Restauración con resina">
                @error('nombre')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('precio_lista')])>
                <label for="precio_lista">Precio de lista ({{ config('agendadent.moneda') }})</label>
                <input id="precio_lista" name="precio_lista" type="number" step="0.01" min="0" value="{{ old('precio_lista', $servicio->precio_lista) }}" required>
                @error('precio_lista')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('tipo_afectacion_igv')])>
                <label for="tipo_afectacion_igv">Afectación al IGV</label>
                <select id="tipo_afectacion_igv" name="tipo_afectacion_igv" required>
                    <option value="">Selecciona</option>
                    @foreach (config('agendadent.afectaciones_igv') as $codigo => $nombre)
                        <option value="{{ $codigo }}" @selected(old('tipo_afectacion_igv', $servicio->tipo_afectacion_igv) == $codigo)>{{ $nombre }}</option>
                    @endforeach
                </select>
                @error('tipo_afectacion_igv')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="cpms_codigo">Código CPMS <span class="opcional">opcional</span></label>
                <input id="cpms_codigo" name="cpms_codigo" maxlength="20" value="{{ old('cpms_codigo', $servicio->cpms_codigo) }}">
            </div>
            <div class="campo casillas">
                <label><input type="checkbox" name="requiere_pieza" value="1" @checked(old('requiere_pieza', $servicio->requiere_pieza))> Exige indicar la pieza dental</label>
                <label><input type="checkbox" name="activo" value="1" @checked(old('activo', $servicio->activo ?? true))> Activo</label>
            </div>
            <p class="ayuda">Cambiar el precio de lista no altera los planes ya aceptados: en ellos el precio quedó congelado.</p>

            <div class="acciones">
                <a class="boton sec" href="{{ route('servicios.index') }}">Cancelar</a>
                <button class="boton" type="submit">Guardar</button>
            </div>
        </form>
    </div>
@endsection
