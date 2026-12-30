@extends('layout')
@section('titulo', 'Suscripción')

@php
    use App\Domain\Acceso\Modelos\Suscripcion as S;
    $tope = fn ($v) => $v === null ? 'Sin tope' : $v;
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Suscripción</h1>
            <div class="sub">{{ $suscripcion ? 'Plan '.ucfirst($suscripcion->plan).' · vigente desde '.$suscripcion->vigente_desde->format('d/m/Y').($suscripcion->vigente_hasta ? ' hasta '.$suscripcion->vigente_hasta->format('d/m/Y') : '') : 'Sin suscripción registrada' }}</div>
        </div>
    </div>

    @unless ($suscripcion)
        <div class="tarjeta"><div class="vacio">Aún no hay una suscripción cargada para esta clínica, así que no se aplica ningún tope. La carga el proveedor del servicio según el contrato.</div></div>
    @else
        <div class="cifras">
            <div class="cifra"><span>Licencias completas</span><strong>{{ $licencias['completa'] ?? 0 }} / {{ $tope($suscripcion->licencias_completas) }}</strong></div>
            <div class="cifra"><span>Temporales</span><strong>{{ $licencias['temporal'] ?? 0 }} / {{ $tope($suscripcion->licencias_temporales) }}</strong></div>
            <div class="cifra"><span>Administrativas</span><strong>{{ $licencias['administrativa'] ?? 0 }} / {{ $tope($suscripcion->licencias_administrativas) }}</strong></div>
            <div class="cifra"><span>Sedes</span><strong>{{ $sedes }} / {{ $tope($suscripcion->sedes_incluidas) }}</strong></div>
        </div>
    @endunless

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Uso de las licencias temporales · {{ $periodo }}</h2></div>
            @if ($temporales->isEmpty())
                <div class="vacio">Nadie tiene licencia temporal. Úsala para el asociado que viene algunos días: tiene los mismos permisos clínicos, con una cuota mensual.</div>
            @else
                <table>
                    <thead><tr><th>Profesional</th>@foreach (S::CUOTAS as $c)<th class="num">{{ ucfirst($c[2]) }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($temporales as $t)
                        @php $r = app(\App\Domain\Acceso\Acciones\ControlarCuota::class)->resumen($t); @endphp
                        <tr>
                            <td><strong>{{ $t->nombre }}</strong></td>
                            @foreach ($r as $tipo => $x)
                                <td @class(['num mono', 'negativo' => $x['tope'] !== null && $x['usado'] >= $x['tope']])>{{ $x['usado'] }} / {{ $tope($x['tope']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="datos sub">Al agotar la cuota no se interrumpe nada en curso: solo no se puede iniciar una cita o atención nueva hasta el mes siguiente o hasta pasarlo a licencia completa. Leer historias ya atendidas nunca se bloquea.</p>
            @endif
            @if ($pendientes->isNotEmpty())
                <p class="datos sub">Cambios programados: @foreach ($pendientes as $p){{ $p->nombre }} pasa a {{ $p->licencia_pendiente }} desde {{ $p->licencia_pendiente_desde }}{{ $loop->last ? '.' : ', ' }}@endforeach</p>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Historial de uso</h2></div>
            @forelse ($usos as $per => $filas)
                <div class="lista-corta">
                    <span class="sub" style="padding:8px 16px;display:block"><strong>{{ $per }}</strong></span>
                    @foreach ($filas as $f)
                        <a><span>{{ $f->usuario->nombre }}</span><span class="mono">{{ $f->citas_usadas }} citas · {{ $f->atenciones_usadas }} atenciones · {{ $f->registros_caja_usados }} caja</span></a>
                    @endforeach
                </div>
            @empty
                <div class="vacio chico">Sin uso registrado.</div>
            @endforelse
        </div>
    </div>
@endsection
