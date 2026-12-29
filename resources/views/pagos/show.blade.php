@extends('layout')
@section('titulo', 'Constancia '.$pago->numeroFormateado())

@section('contenido')
    <div class="migas no-imprimir"><a href="{{ route('pacientes.show', $pago->paciente) }}">{{ $pago->paciente->nombreCompleto() }}</a> › Constancia de pago</div>
    <div class="encabezado no-imprimir">
        <h1>Constancia de pago</h1>
        <button class="boton sec derecha" onclick="window.print()">Imprimir</button>
    </div>

    <div class="tarjeta constancia">
        <div class="constancia-cab">
            <div>
                <strong>{{ $empresa->nombre_comercial ?? $empresa->razon_social }}</strong>
                <div class="sub">{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }}</div>
                <div class="sub">{{ $sede?->nombre }}{{ $sede?->direccion ? ' · '.$sede->direccion : '' }}</div>
            </div>
            <div class="derecha num">
                <div class="sub">Constancia interna</div>
                <strong class="mono">{{ $pago->numeroFormateado() }}</strong>
                <div class="sub">{{ hora_local($pago->recibido_en) }}</div>
            </div>
        </div>
        <dl class="datos dos-columnas">
            <div><dt>Paciente</dt><dd>{{ $pago->paciente->nombreCompleto() }}</dd></div>
            <div><dt>Documento</dt><dd class="mono">{{ $pago->paciente->tipo_documento }} {{ $pago->paciente->numero_documento }}</dd></div>
            <div><dt>Medio</dt><dd>{{ \App\Domain\Cobranza\Modelos\Pago::MEDIOS[$pago->medio] }}{{ $pago->referencia ? ' · op. '.$pago->referencia : '' }}</dd></div>
            <div><dt>Recibido por</dt><dd>{{ $pago->usuario->nombre }}</dd></div>
        </dl>
        <table>
            <thead><tr><th>Aplicado a</th><th>Cuota</th><th class="num">Monto</th></tr></thead>
            <tbody>
            @foreach ($pago->aplicaciones as $a)
                <tr><td>{{ $a->cuota->plan->titulo }}</td><td class="mono">{{ $a->cuota->numero }} de {{ $a->cuota->plan->cuotas()->count() }}</td><td class="num mono">{{ soles($a->monto) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="2"><strong>Total recibido</strong></td><td class="num mono"><strong>{{ soles($pago->monto) }}</strong></td></tr></tfoot>
        </table>
        <div class="pie-tarjeta">Este documento acredita el pago recibido. No es un comprobante de pago electrónico.</div>
    </div>
@endsection
