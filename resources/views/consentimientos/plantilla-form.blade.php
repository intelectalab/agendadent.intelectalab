@extends('layout')
@section('titulo', 'Texto de consentimiento')

@section('contenido')
    <div class="migas"><a href="{{ route('plantillas.index') }}">Textos de consentimiento</a> › {{ $base ? 'Nueva versión' : 'Nuevo texto' }}</div>
    <div class="encabezado"><h1>{{ $base ? 'Nueva versión de «'.$base->titulo.'»' : 'Nuevo texto de consentimiento' }}</h1></div>
    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('plantillas.store') }}">
            @csrf
            <div @class(['campo', 'invalido' => $errors->has('titulo')])>
                <label for="titulo">Título</label>
                <input id="titulo" name="titulo" maxlength="160" required value="{{ old('titulo', $base?->titulo) }}" @readonly($base)>
                @error('titulo')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="tipo">Tipo</label>
                <select id="tipo" name="tipo" @if ($base) style="pointer-events:none;background:#f4f7f8" tabindex="-1" @endif>
                    @foreach (\App\Domain\Consentimientos\Modelos\PlantillaConsentimiento::TIPOS as $k => $v)<option value="{{ $k }}" @selected(old('tipo', $base?->tipo) === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div @class(['campo', 'ancho', 'invalido' => $errors->has('texto')])>
                <label for="texto">Texto</label>
                <textarea id="texto" name="texto" required style="min-height:340px">{{ old('texto', $base?->texto) }}</textarea>
                @error('texto')<div class="error">{{ $message }}</div>@enderror
            </div>
            <p class="ayuda">Campos que se completan solos al imprimir: <code>{paciente}</code> <code>{documento}</code> <code>{profesional}</code> <code>{colegiatura}</code> <code>{clinica}</code> <code>{fecha}</code> <code>{procedimiento}</code>. El texto legal debe revisarlo el asesor legal de la clínica.</p>
            <div class="acciones">
                <a class="boton sec" href="{{ route('plantillas.index') }}">Cancelar</a>
                <button class="boton" type="submit">Publicar</button>
            </div>
        </form>
    </div>
@endsection
