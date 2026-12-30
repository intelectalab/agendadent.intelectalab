@extends('layout')
@section('titulo', 'Campos propios')

@php use App\Domain\Campos\Modelos\CampoPersonalizado as C; @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Campos propios de la clínica</h1>
            <div class="sub">Datos adicionales que la clínica quiere registrar. Se suman a la historia clínica normada, nunca la reemplazan.</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha separada">
        <div>
            @forelse (C::AMBITOS as $ambito => $nombre)
                @continue(! isset($campos[$ambito]))
                <div class="tarjeta" style="margin-bottom:16px">
                    <div class="titulo-tarjeta"><h2>{{ $nombre }}</h2></div>
                    <table>
                        <thead><tr><th>Campo</th><th>Tipo</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($campos[$ambito] as $c)
                            <tr @class(['inactivo' => ! $c->activo])>
                                <td><strong>{{ $c->etiqueta }}</strong>
                                    <span class="sub bloque">{{ $c->obligatorio ? 'Obligatorio' : 'Opcional' }}{{ $c->especialidad ? ' · '.$c->especialidad : '' }}{{ $c->tipo === 'seleccion' ? ' · '.implode(', ', $c->opciones ?? []) : '' }}{{ $c->activo ? '' : ' · desactivado' }}</span></td>
                                <td>{{ C::TIPOS[$c->tipo] }}</td>
                                <td class="num">
                                    <details class="anular"><summary class="boton sec chico">Editar</summary>
                                        <form method="post" action="{{ route('campos.update', $c) }}" class="ficha una-columna">
                                            @csrf @method('put')
                                            <div class="campo"><label>Nombre</label><input name="etiqueta" maxlength="120" required value="{{ $c->etiqueta }}"></div>
                                            @if ($c->tipo === 'seleccion')<div class="campo"><label>Opciones (una por línea)</label><textarea name="opciones" rows="3">{{ implode("\n", $c->opciones ?? []) }}</textarea></div>@endif
                                            <label class="casilla"><input type="checkbox" name="obligatorio" value="1" @checked($c->obligatorio)> Obligatorio</label>
                                            <label class="casilla"><input type="checkbox" name="activo" value="1" @checked($c->activo)> Activo</label>
                                            <button class="boton chico">Guardar</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @empty
            @endforelse
            @if ($campos->isEmpty())
                <div class="tarjeta"><div class="vacio">Aún no hay campos propios. Agrega el primero, por ejemplo «¿Cómo nos conoció?» en la ficha del paciente.</div></div>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Agregar campo</h2></div>
            <form method="post" action="{{ route('campos.store') }}" class="ficha una-columna">
                @csrf
                <div class="campo"><label for="ambito">Dónde aparece</label><select id="ambito" name="ambito">@foreach (C::AMBITOS as $v => $t)<option value="{{ $v }}" @selected(old('ambito') === $v)>{{ $t }}</option>@endforeach</select></div>
                <div class="campo"><label for="etiqueta">Nombre del campo</label><input id="etiqueta" name="etiqueta" maxlength="120" required value="{{ old('etiqueta') }}" placeholder="¿Cómo nos conoció?"></div>
                <div class="campo"><label for="tipo">Tipo de respuesta</label><select id="tipo" name="tipo" data-muestra-opciones>@foreach (C::TIPOS as $v => $t)<option value="{{ $v }}" @selected(old('tipo') === $v)>{{ $t }}</option>@endforeach</select></div>
                <div class="campo"><label for="opciones">Opciones <span class="opcional">solo para lista, una por línea</span></label><textarea id="opciones" name="opciones" rows="3" placeholder="Facebook&#10;Recomendación&#10;Pasaba por aquí">{{ old('opciones') }}</textarea></div>
                <label class="casilla"><input type="checkbox" name="obligatorio" value="1"> Obligatorio</label>
                <div class="acciones"><button class="boton sec">Agregar campo</button></div>
            </form>
            <p class="datos sub">Los campos de la historia clínica normada (motivo de consulta, anamnesis, examen, diagnóstico y plan) no se pueden ocultar ni renombrar, y los campos propios no entran en la exportación normativa.</p>
        </div>
    </div>
@endsection
