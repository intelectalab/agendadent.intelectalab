@extends('layout')
@section('titulo', $receta ? 'Editar receta' : 'Nueva receta')

@php $paciente = $atencion->historiaClinica->paciente; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> › <a href="{{ route('atenciones.show', $atencion) }}">Atención</a> › {{ $receta ? 'Editar receta' : 'Nueva receta' }}</div>
    <div class="encabezado"><div><h1>{{ $receta ? 'Editar receta' : 'Nueva receta' }}</h1><div class="sub">{{ $paciente->nombreCompleto() }} · {{ $paciente->edad() }} años</div></div></div>

    @if ($errors->any())<div class="error-caja">Completa los campos marcados. {{ $errors->first('items') }}</div>@endif

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $receta ? route('recetas.update', $receta) : route('recetas.store', $atencion) }}">
            @csrf
            @if ($receta) @method('put') @endif
            <div class="campo ancho">
                <table class="items" id="items">
                    <thead><tr><th>Medicamento y presentación</th><th style="width:130px">Dosis</th><th style="width:150px">Frecuencia</th><th style="width:130px">Duración</th><th style="width:40px"></th></tr></thead>
                    <tbody>
                    @foreach ($items as $i => $item)
                        <tr class="item">
                            <td>
                                <input name="items[{{ $i }}][denominacion]" value="{{ $item['denominacion'] }}" maxlength="200" required placeholder="Ej. Ibuprofeno 400 mg tabletas" @class(['invalido' => $errors->has("items.$i.denominacion")])>
                                <input name="items[{{ $i }}][indicaciones]" value="{{ $item['indicaciones'] }}" maxlength="500" placeholder="Indicaciones (opcional): después de las comidas" style="margin-top:6px">
                            </td>
                            <td><input name="items[{{ $i }}][dosis]" value="{{ $item['dosis'] }}" maxlength="100" required placeholder="1 tableta"></td>
                            <td><input name="items[{{ $i }}][frecuencia]" value="{{ $item['frecuencia'] }}" maxlength="100" required placeholder="Cada 8 horas"></td>
                            <td><input name="items[{{ $i }}][duracion]" value="{{ $item['duracion'] }}" maxlength="100" required placeholder="3 días"></td>
                            <td><button type="button" class="quitar" aria-label="Quitar">×</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="5"><button type="button" class="boton sec chico" id="agregar">Agregar medicamento</button></td></tr></tfoot>
                </table>
            </div>
            <div class="campo ancho">
                <label for="indicaciones_generales">Indicaciones generales <span class="opcional">opcional</span></label>
                <textarea id="indicaciones_generales" name="indicaciones_generales" maxlength="2000">{{ old('indicaciones_generales', $receta?->indicaciones_generales) }}</textarea>
            </div>
            <div class="acciones">
                <a class="boton sec" href="{{ $receta ? route('recetas.show', $receta) : route('atenciones.show', $atencion) }}">Cancelar</a>
                <button class="boton" type="submit">Guardar borrador</button>
            </div>
        </form>
    </div>
    <script>
    (function () {
        const tabla = document.querySelector('#items tbody');
        const renumerar = () => tabla.querySelectorAll('tr.item').forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']')));
        document.getElementById('agregar').addEventListener('click', () => {
            const nueva = tabla.querySelector('tr.item').cloneNode(true);
            nueva.querySelectorAll('input').forEach(el => { el.value = ''; el.classList.remove('invalido'); });
            tabla.appendChild(nueva); renumerar();
        });
        tabla.addEventListener('click', e => {
            if (e.target.classList.contains('quitar') && tabla.querySelectorAll('tr.item').length > 1) { e.target.closest('tr').remove(); renumerar(); }
        });
    })();
    </script>
@endsection
