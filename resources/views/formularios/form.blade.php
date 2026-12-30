@extends('layout')
@section('titulo', $base ? 'Editar formulario' : 'Nuevo formulario')

@php use App\Domain\Formularios\Modelos\FormularioAdmision as F; $filas = old('campos', $campos); $total = max(count($filas) + 4, 10); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('formularios.index') }}">Formularios</a> / {{ $base ? $base->nombre.' · versión '.($base->version + 1) : 'Nuevo' }}</div>
    <div class="encabezado"><div><h1>{{ $base ? 'Nueva versión de '.$base->nombre : 'Nuevo formulario' }}</h1><div class="sub">Deja en blanco las filas que no uses. Las respuestas ya recibidas conservan sus preguntas originales.</div></div></div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <form method="post" action="{{ route('formularios.store') }}">
        @csrf
        @if ($base)<input type="hidden" name="desde" value="{{ $base->uuid }}">@endif
        <div class="tarjeta">
            <div class="ficha">
                <div class="campo ancho"><label for="nombre">Nombre</label><input id="nombre" name="nombre" maxlength="120" required value="{{ old('nombre', $base?->nombre ?? 'Ficha de ingreso') }}"></div>
                <label class="casilla ancho"><input type="checkbox" name="en_portal" value="1" @checked(old('en_portal', $base?->en_portal ?? true))> Pedirlo en el portal del paciente</label>
            </div>
            <table class="editor-preguntas">
                <thead><tr><th>Pregunta</th><th>Tipo</th><th>Opciones <span class="opcional">separadas por comas</span></th><th>Obligatoria</th><th>Avisar si responde «Sí»</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < $total; $i++)
                    @php $f = $filas[$i] ?? []; @endphp
                    <tr>
                        <td><input type="hidden" name="campos[{{ $i }}][clave]" value="{{ $f['clave'] ?? '' }}"><input name="campos[{{ $i }}][etiqueta]" value="{{ $f['etiqueta'] ?? '' }}" maxlength="200"></td>
                        <td><select name="campos[{{ $i }}][tipo]">@foreach (F::TIPOS as $v => $t)<option value="{{ $v }}" @selected(($f['tipo'] ?? 'texto') === $v)>{{ $t }}</option>@endforeach</select></td>
                        <td><input name="campos[{{ $i }}][opciones]" value="{{ is_array($f['opciones'] ?? null) ? implode(', ', $f['opciones']) : ($f['opciones'] ?? '') }}"></td>
                        <td class="centro"><input type="checkbox" name="campos[{{ $i }}][obligatorio]" value="1" @checked(! empty($f['obligatorio']))></td>
                        <td class="centro"><input type="checkbox" name="campos[{{ $i }}][alerta]" value="1" @checked(! empty($f['alerta']))>@if (! empty($f['alerta_valor']))<input type="hidden" name="campos[{{ $i }}][alerta_valor]" value="{{ $f['alerta_valor'] }}">@endif</td>
                    </tr>
                @endfor
                </tbody>
            </table>
            <div class="pie-tarjeta"><button class="boton">Publicar {{ $base ? 'versión '.($base->version + 1) : 'formulario' }}</button> <a class="boton sec" href="{{ route('formularios.index') }}">Cancelar</a></div>
        </div>
    </form>
@endsection
