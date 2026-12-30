@extends('layout')
@section('titulo', 'Caja')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Caja</h1>
            <div class="sub">{{ $sede?->nombre }} · {{ $sesion ? 'Abierta desde '.hora_local($sesion->abierta_en, 'H:i').' por '.$sesion->abiertaPor->nombre : 'Cerrada' }}</div>
        </div>
        @if (auth()->user()->tienePermiso('ver_cierres_caja'))
            <a class="boton sec derecha" href="{{ route('caja.historial') }}">Historial de cierres</a>
        @endif
    </div>

    @if (! $sesion)
        <div class="tarjeta angosta">
            <div class="titulo-tarjeta"><h2>Abrir caja</h2></div>
            <form class="ficha una-columna" method="post" action="{{ route('caja.abrir') }}">
                @csrf
                <div @class(['campo', 'invalido' => $errors->has('monto_apertura')])>
                    <label for="monto_apertura">Efectivo inicial ({{ config('agendadent.moneda') }})</label>
                    <input id="monto_apertura" name="monto_apertura" type="number" step="0.01" min="0" value="{{ old('monto_apertura', '0.00') }}" required autofocus>
                    @error('monto_apertura')<div class="error">{{ $message }}</div>@enderror
                </div>
                <p class="ayuda">Sin caja abierta no se puede recibir efectivo. Una sola caja abierta por sede.</p>
                <div class="acciones"><button class="boton" type="submit">Abrir caja</button></div>
            </form>
        </div>
    @else
        <div class="cifras">
            <div class="cifra"><span>Apertura</span><strong>{{ soles($sesion->monto_apertura) }}</strong></div>
            @foreach ($sistema as $medio => $monto)
                <div class="cifra"><span>{{ $medios[$medio] }}{{ $medio === 'efectivo' ? ' esperado' : '' }}</span><strong>{{ soles($monto) }}</strong></div>
            @endforeach
            <div class="cifra"><span>Pagos</span><strong>{{ $sesion->pagos->count() }}</strong></div>
            @if ($sesion->gastos->where('estado', '!=', 'anulado')->isNotEmpty())
                <div class="cifra deuda"><span>Gastos pagados de caja</span><strong>{{ soles($sesion->egresosEfectivo()) }}</strong></div>
            @endif
        </div>

        <div class="rejilla ancha-derecha">
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Movimientos de la sesión</h2>
                    @if (auth()->user()->tienePermiso('registrar_gastos'))
                        <a class="boton sec chico derecha" href="{{ route('gastos.create') }}">Registrar gasto</a>
                    @endif
                </div>
                @php
                    $movs = $sesion->pagos->map(fn ($p) => ['t' => $p->recibido_en, 'p' => $p])
                        ->concat($sesion->gastos->map(fn ($g) => ['t' => $g->creado_en, 'g' => $g]))->sortBy('t');
                @endphp
                @if ($movs->isEmpty())
                    <div class="vacio">Aún no hay movimientos en esta sesión.</div>
                @else
                    <table>
                        <thead><tr><th>Hora</th><th>Detalle</th><th>Medio</th><th class="num">Monto</th></tr></thead>
                        <tbody>
                        @foreach ($movs as $m)
                            @if (isset($m['p']))
                                @php $p = $m['p']; @endphp
                                <tr class="enlace" onclick="location.href='{{ route('pagos.show', $p) }}'">
                                    <td class="mono">{{ hora_local($p->recibido_en, 'H:i') }}</td>
                                    <td><a class="fila" href="{{ route('pagos.show', $p) }}">{{ $p->paciente->nombreCompleto() }}</a></td>
                                    <td>{{ $medios[$p->medio] }}</td>
                                    <td class="num mono">{{ soles($p->monto) }}</td>
                                </tr>
                            @else
                                @php $g = $m['g']; @endphp
                                <tr @class(['egreso', 'anulado' => $g->estado === 'anulado'])>
                                    <td class="mono">{{ hora_local($g->creado_en, 'H:i') }}</td>
                                    <td><strong>Gasto · {{ $g->proveedor_nombre }}</strong><span class="sub bloque">{{ $g->categoria->nombre }}{{ $g->estado === 'anulado' ? ' · anulado' : '' }}</span></td>
                                    <td>Efectivo</td>
                                    <td class="num mono">− {{ soles($g->total) }}</td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Cerrar caja</h2></div>
                <form class="ficha una-columna" method="post" action="{{ route('caja.cerrar', $sesion) }}">
                    @csrf
                    <p class="ayuda" style="margin:0">Cuenta y escribe lo que tienes. El sistema compara con lo registrado al cerrar.</p>
                    @foreach (array_keys($sistema) as $medio)
                        <div class="campo">
                            <label for="contado-{{ $medio }}">{{ $medios[$medio] }} contado</label>
                            <input id="contado-{{ $medio }}" name="contado[{{ $medio }}]" type="number" step="0.01" min="0" value="{{ old("contado.$medio") }}" required>
                        </div>
                    @endforeach
                    <div @class(['campo', 'invalido' => $errors->has('motivo')])>
                        <label for="motivo">Motivo de la diferencia <span class="opcional">si no cuadra</span></label>
                        <textarea id="motivo" name="motivo" maxlength="1000">{{ old('motivo') }}</textarea>
                        @error('motivo')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="acciones"><button class="boton" type="submit">Cerrar caja</button></div>
                </form>
            </div>
        </div>
    @endif
@endsection
