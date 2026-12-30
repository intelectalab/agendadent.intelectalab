@extends('layout')
@section('titulo', $plan ? 'Editar plan' : 'Nuevo plan de tratamiento')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> › <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> › {{ $plan ? 'Editar plan' : 'Nuevo plan' }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ $plan ? 'Editar plan de tratamiento' : 'Nuevo plan de tratamiento' }}</h1>
            <div class="sub">{{ $paciente->nombreCompleto() }}</div>
        </div>
    </div>

    @if ($paciente->convenio)
        <div class="aviso-convenio">Paciente del convenio <strong>{{ $paciente->convenio->nombre }}</strong>. @if ($precios->contains(fn ($p) => $p['origen'] === $paciente->convenio->nombre))Los precios sugeridos salen de su lista «{{ $paciente->convenio->lista->nombre }}».@else El convenio no está vigente o su lista no cubre estos procedimientos: se usan los precios particulares.@endif</div>
    @endif
    @if ($errors->any())<div class="error-caja">Revisa los campos marcados. {{ $errors->first('items') }}</div>@endif

    @if ($servicios->isEmpty())
        <div class="tarjeta"><div class="vacio">No hay servicios activos en el catálogo. @if (auth()->user()->tienePermiso('gestionar_servicios'))<a href="{{ route('servicios.create') }}">Crea el primero</a>.@else Pide al administrador que los registre.@endif</div></div>
    @else
    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $plan ? route('planes.update', $plan) : route('planes.store', $paciente) }}" id="form-plan">
            @csrf
            @if ($plan) @method('put') @endif

            <div @class(['campo', 'invalido' => $errors->has('titulo')])>
                <label for="titulo">Título</label>
                <input id="titulo" name="titulo" maxlength="120" required value="{{ old('titulo', $plan?->titulo) }}" placeholder="Ej. Rehabilitación sector posterior">
                @error('titulo')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo-doble">
                <div class="campo">
                    <label for="profesional">Profesional responsable</label>
                    <select id="profesional" name="profesional">
                        <option value="">Sin asignar</option>
                        @foreach ($profesionales as $pr)
                            <option value="{{ $pr->uuid }}" @selected(old('profesional', $profesionalPorDefecto) === $pr->uuid)>{{ $pr->nombreCompleto() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="campo">
                    <label for="vigente_hasta">Vigente hasta</label>
                    <input id="vigente_hasta" type="date" name="vigente_hasta" value="{{ old('vigente_hasta', $plan?->vigente_hasta?->format('Y-m-d') ?? now(config('agendadent.zona_horaria'))->addDays(30)->format('Y-m-d')) }}">
                </div>
            </div>

            <div class="seccion">Procedimientos</div>
            <div class="campo ancho">
                <table class="items" id="items">
                    <thead><tr><th>Procedimiento</th><th style="width:110px">Pieza</th><th style="width:90px">Cant.</th><th style="width:140px">Precio unit.</th><th class="num" style="width:120px">Subtotal</th><th style="width:40px"></th></tr></thead>
                    <tbody>
                    @foreach ($items as $i => $item)
                        <tr class="item">
                            <td>
                                <select name="items[{{ $i }}][servicio]" required @class(['servicio', 'invalido' => $errors->has("items.$i.servicio")])>
                                    <option value="">Selecciona</option>
                                    @foreach ($servicios as $s)
                                        <option value="{{ $s->uuid }}" data-precio="{{ $precios[$s->id]['precio'] }}" data-pieza="{{ $s->requiere_pieza ? 1 : 0 }}" @selected($item['servicio'] === $s->uuid)>{{ $s->nombre }}</option>
                                    @endforeach
                                </select>
                                @error("items.$i.servicio")<div class="error">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <input name="items[{{ $i }}][pieza_fdi]" class="pieza" list="piezas-fdi" inputmode="numeric" value="{{ $item['pieza_fdi'] }}" placeholder="—">
                                @error("items.$i.pieza_fdi")<div class="error">{{ $message }}</div>@enderror
                            </td>
                            <td><input name="items[{{ $i }}][cantidad]" class="cantidad" type="number" min="1" max="99" value="{{ $item['cantidad'] }}" required></td>
                            <td><input name="items[{{ $i }}][precio_unitario]" class="precio" type="number" min="0" step="0.01" value="{{ $item['precio_unitario'] }}" required></td>
                            <td class="num mono subtotal">—</td>
                            <td><button type="button" class="quitar" aria-label="Quitar">×</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="4"><button type="button" class="boton sec chico" id="agregar">Agregar procedimiento</button></td><td class="num mono total" id="total">—</td><td></td></tr></tfoot>
                </table>
                <datalist id="piezas-fdi">@foreach ($piezas as $p)<option value="{{ $p }}">@endforeach</datalist>
            </div>

            <div class="campo ancho">
                <label for="observaciones">Observaciones <span class="opcional">opcional</span></label>
                <textarea id="observaciones" name="observaciones" maxlength="2000">{{ old('observaciones', $plan?->observaciones) }}</textarea>
            </div>
            <p class="ayuda">El precio se puede ajustar mientras el plan es borrador. Cuando el paciente lo acepta, queda congelado.</p>

            <div class="acciones">
                <a class="boton sec" href="{{ $plan ? route('planes.show', $plan) : route('pacientes.show', $paciente) }}">Cancelar</a>
                <button class="boton" type="submit">Guardar plan</button>
            </div>
        </form>
    </div>

    <script>
    (function () {
        const tabla = document.querySelector('#items tbody');
        const fmt = n => 'S/ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function recalcular() {
            let total = 0;
            tabla.querySelectorAll('tr.item').forEach(tr => {
                const sub = (parseFloat(tr.querySelector('.precio').value) || 0) * (parseInt(tr.querySelector('.cantidad').value) || 0);
                tr.querySelector('.subtotal').textContent = fmt(sub);
                const op = tr.querySelector('.servicio').selectedOptions[0];
                tr.querySelector('.pieza').required = op && op.dataset.pieza === '1';
                total += sub;
            });
            document.getElementById('total').textContent = fmt(total);
        }
        function renumerar() {
            tabla.querySelectorAll('tr.item').forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']')));
        }
        tabla.addEventListener('change', e => {
            if (e.target.classList.contains('servicio')) {
                const op = e.target.selectedOptions[0];
                if (op && op.dataset.precio) e.target.closest('tr').querySelector('.precio').value = op.dataset.precio;
            }
            recalcular();
        });
        tabla.addEventListener('input', recalcular);
        tabla.addEventListener('click', e => {
            if (e.target.classList.contains('quitar') && tabla.querySelectorAll('tr.item').length > 1) {
                e.target.closest('tr').remove(); renumerar(); recalcular();
            }
        });
        document.getElementById('agregar').addEventListener('click', () => {
            const nueva = tabla.querySelector('tr.item').cloneNode(true);
            nueva.querySelectorAll('input, select').forEach(el => { el.value = el.classList.contains('cantidad') ? 1 : ''; });
            nueva.querySelectorAll('.error').forEach(el => el.remove());
            tabla.appendChild(nueva); renumerar(); recalcular();
        });
        recalcular();
    })();
    </script>
    @endif
@endsection
