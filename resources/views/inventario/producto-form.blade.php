@extends('layout')
@section('titulo', $producto->exists ? 'Editar producto' : 'Nuevo producto')

@section('contenido')
    <div class="migas"><a href="{{ route('inventario.index') }}">Inventario</a> / {{ $producto->exists ? $producto->nombre : 'Nuevo producto' }}</div>
    <div class="encabezado"><div><h1>{{ $producto->exists ? 'Editar producto' : 'Nuevo producto' }}</h1></div></div>

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $producto->exists ? route('inventario.update', $producto) : route('inventario.store') }}" novalidate>
            @csrf
            @if ($producto->exists) @method('put') @endif
            <div @class(['campo ancho', 'invalido' => $errors->has('nombre')])>
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" value="{{ old('nombre', $producto->nombre) }}" maxlength="150" required autofocus placeholder="Ej. Lidocaína 2% con epinefrina">
                @error('nombre')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="codigo">Código interno <span class="opcional">opcional</span></label>
                <input id="codigo" name="codigo" value="{{ old('codigo', $producto->codigo) }}" maxlength="30">
            </div>
            <div class="campo">
                <label for="unidad_medida">Unidad</label>
                <select id="unidad_medida" name="unidad_medida">
                    @foreach (\App\Domain\Inventario\Modelos\Producto::UNIDADES as $v => $t)<option value="{{ $v }}" @selected(old('unidad_medida', $producto->unidad_medida) === $v)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div @class(['campo', 'invalido' => $errors->has('stock_minimo')])>
                <label for="stock_minimo">Stock mínimo en la sede</label>
                <input id="stock_minimo" name="stock_minimo" type="number" step="0.01" min="0" value="{{ old('stock_minimo', $producto->stock_minimo + 0) }}">
                <p class="ayuda">Si el stock baja de aquí, aparece el aviso.</p>
            </div>
            <div class="campo">
                <label for="digemid_codigo">Código DIGEMID <span class="opcional">opcional</span></label>
                <input id="digemid_codigo" name="digemid_codigo" value="{{ old('digemid_codigo', $producto->digemid_codigo) }}" maxlength="30">
            </div>
            <div class="campo ancho">
                <label class="casilla"><input type="hidden" name="controlado" value="0"><input type="checkbox" name="controlado" value="1" @checked(old('controlado', $producto->controlado))> Controlado: exige número de lote y vencimiento en cada ingreso</label>
                <label class="casilla"><input type="hidden" name="requiere_receta" value="0"><input type="checkbox" name="requiere_receta" value="1" @checked(old('requiere_receta', $producto->requiere_receta))> Requiere receta</label>
                @if ($producto->exists)
                    <label class="casilla"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked(old('activo', $producto->activo))> Activo</label>
                @endif
            </div>
            <div class="acciones">
                <a class="boton sec" href="{{ $producto->exists ? route('inventario.show', $producto) : route('inventario.index') }}">Cancelar</a>
                <button class="boton" type="submit">Guardar</button>
            </div>
        </form>
    </div>
@endsection
