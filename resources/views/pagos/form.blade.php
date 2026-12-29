@extends('layout')
@section('titulo', 'Registrar pago')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> › <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> › Registrar pago</div>
    <div class="encabezado">
        <div>
            <h1>Registrar pago</h1>
            <div class="sub">{{ $paciente->nombreCompleto() }} · deuda pendiente {{ soles($deuda) }}</div>
        </div>
    </div>

    @if ($cuotas->isEmpty())
        <div class="tarjeta"><div class="vacio">Este paciente no tiene cuotas pendientes. Para cobrar, primero acepta un plan de tratamiento.</div></div>
    @else
        @unless ($caja)
            <div class="nota-ancha">La caja está cerrada: puedes registrar tarjeta, transferencia o billetera, pero no efectivo.
                @if (auth()->user()->tienePermiso('abrir_cerrar_caja')) <a href="{{ route('caja.index') }}">Abrir caja</a>@endif</div>
        @endunless

        <div class="rejilla">
            <div class="tarjeta">
                <form class="ficha una-columna" method="post" action="{{ route('pagos.store', $paciente) }}">
                    @csrf
                    <div @class(['campo', 'invalido' => $errors->has('monto')])>
                        <label for="monto">Monto ({{ config('agendadent.moneda') }})</label>
                        <input id="monto" name="monto" type="number" step="0.01" min="0.01" max="{{ $deuda }}" value="{{ old('monto', $cuotas->first()->saldo()) }}" required autofocus>
                        @error('monto')<div class="error">{{ $message }}</div>@enderror
                        <div class="ayuda-campo"><a href="#" onclick="document.getElementById('monto').value='{{ $deuda }}';return false">Pagar toda la deuda ({{ soles($deuda) }})</a></div>
                    </div>
                    <div @class(['campo', 'invalido' => $errors->has('medio')])>
                        <label for="medio">Medio de pago</label>
                        <select id="medio" name="medio" required>
                            @foreach (\App\Domain\Cobranza\Modelos\Pago::MEDIOS as $clave => $nombre)
                                @continue($clave === 'nota_credito')
                                <option value="{{ $clave }}" @selected(old('medio', $caja ? 'efectivo' : 'tarjeta') === $clave) @disabled($clave === 'efectivo' && ! $caja)>{{ $nombre }}{{ $clave === 'efectivo' && ! $caja ? ' (caja cerrada)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('medio')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div @class(['campo', 'invalido' => $errors->has('referencia')])>
                        <label for="referencia">N.º de operación <span class="opcional">no aplica a efectivo</span></label>
                        <input id="referencia" name="referencia" maxlength="100" value="{{ old('referencia') }}">
                        @error('referencia')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <p class="ayuda">El pago se aplica a las cuotas en orden de vencimiento. Se emite una constancia interna; el comprobante electrónico se emitirá cuando se conecte el facturador.</p>
                    <div class="acciones">
                        <a class="boton sec" href="{{ route('pacientes.show', $paciente) }}">Cancelar</a>
                        <button class="boton" type="submit">Registrar pago</button>
                    </div>
                </form>
            </div>
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Cuotas pendientes</h2></div>
                <table>
                    <thead><tr><th>Plan</th><th>Cuota</th><th>Vence</th><th class="num">Saldo</th></tr></thead>
                    <tbody>
                    @foreach ($cuotas as $c)
                        <tr>
                            <td>{{ \Illuminate\Support\Str::limit($c->plan->titulo, 28) }}</td>
                            <td class="mono">{{ $c->numero }}</td>
                            <td class="mono">{{ $c->vence_el->format('d/m/Y') }} @if ($c->estadoVisible() === 'vencida')<span class="etiqueta cuota-vencida">Vencida</span>@endif</td>
                            <td class="num mono">{{ soles($c->saldo()) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
