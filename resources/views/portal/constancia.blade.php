@extends('portal.layout')
@section('titulo', 'Constancia '.$pago->numero_constancia)

@php $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas no-imprimir"><a href="{{ route('portal.inicio', $portalEmpresa->uuid) }}">Inicio</a> / Constancia</div>
    <div class="tarjeta portal-caja ancha">
        <h1>Constancia de pago N.º {{ $pago->numero_constancia }}</h1>
        <p class="sub">{{ $clinicaPortal }} · {{ $pago->recibido_en->timezone($z)->format('d/m/Y H:i') }}</p>
        <dl class="datos dos-columnas">
            <dt>Paciente</dt><dd>{{ $pago->paciente->nombreCompleto() }}</dd>
            <dt>Monto</dt><dd><strong>{{ soles($pago->monto) }}</strong></dd>
            <dt>Medio</dt><dd>{{ \App\Domain\Cobranza\Modelos\Pago::MEDIOS[$pago->medio] ?? $pago->medio }}</dd>
            <dt>Aplicado a</dt><dd>@foreach ($pago->aplicaciones as $a){{ $a->cuota->plan->titulo }} · cuota {{ $a->cuota->numero }}: {{ soles($a->monto) }}<br>@endforeach</dd>
        </dl>
        <p class="sub">Esta constancia no es un comprobante de pago electrónico.</p>
        <button class="boton sec no-imprimir" onclick="print()">Imprimir</button>
    </div>
@endsection
