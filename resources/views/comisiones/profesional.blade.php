@extends('layout')
@section('titulo', 'Comisiones · '.$profesional->nombreCompleto())

@php use App\Domain\Comisiones\Modelos\Liquidacion as L; use App\Domain\Comisiones\Modelos\ReglaComision as R; $soloLectura = $soloLectura ?? false; $z = config('agendadent.zona_horaria'); $conRegla = $lineas->whereNotNull('regla'); @endphp

@section('contenido')
    @unless ($soloLectura)<div class="migas"><a href="{{ route('comisiones.index') }}">Comisiones</a> / {{ $profesional->nombreCompleto() }}</div>@endunless
    <div class="encabezado">
        <div><h1>{{ $soloLectura ? 'Mis comisiones' : $profesional->nombreCompleto() }}</h1><div class="sub">Tratamientos ejecutados con comisión por liquidar hasta el {{ $hasta->format('d/m/Y') }}</div></div>
        @unless ($soloLectura)
            <form method="get" class="derecha fila-form" style="padding:0;border:0"><div class="campo"><label>Calcular hasta</label><input type="date" name="hasta" value="{{ $hasta->toDateString() }}" max="{{ now($z)->toDateString() }}" onchange="this.form.submit()"></div></form>
        @endunless
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @if ($lineas->whereNull('regla')->isNotEmpty())<div class="error-caja">{{ $lineas->whereNull('regla')->count() }} tratamiento(s) no tienen una regla de comisión vigente y no se liquidan hasta que exista una.</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Por liquidar</span><strong>{{ soles($conRegla->sum('pendiente')) }}</strong></div>
        <div class="cifra"><span>Tratamientos</span><strong>{{ $conRegla->count() }}</strong></div>
        <div class="cifra"><span>Ya liquidado de estos</span><strong>{{ soles($conRegla->sum('ya_liquidado')) }}</strong></div>
        <div class="cifra"><span>Liquidaciones pagadas</span><strong>{{ soles($liquidaciones->where('estado', 'pagada')->sum('monto_total')) }}</strong></div>
    </div>

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Detalle del cálculo</h2></div>
        @if ($lineas->isEmpty())
            <div class="vacio">No hay nada por liquidar.</div>
        @else
            <table>
                <thead><tr><th>Ejecutado</th><th>Paciente</th><th>Tratamiento</th><th class="num">Precio</th><th class="num">Laboratorio</th><th class="num">Insumos</th><th>Regla</th><th class="num">Cobrado</th><th class="num">Por liquidar</th></tr></thead>
                <tbody>
                @foreach ($lineas as $l)
                    <tr>
                        <td>{{ $l['item']->ejecutado_en->timezone($z)->format('d/m/Y') }}</td>
                        <td>{{ $l['item']->plan->historiaClinica->paciente->nombreCompleto() }}</td>
                        <td>{{ $l['item']->servicio->nombre }}{{ $l['item']->pieza_fdi ? ' · '.$l['item']->pieza_fdi : '' }}</td>
                        @if ($l['regla'])
                            <td class="num">{{ soles($l['bruto']) }}</td>
                            <td class="num">{{ $l['laboratorio'] ? soles($l['laboratorio']) : '—' }}</td>
                            <td class="num">{{ $l['insumos'] ? soles($l['insumos']) : '—' }}</td>
                            <td><span class="sub">{{ $l['regla']->describir() }}</span></td>
                            <td class="num">{{ $l['regla']->devengue === 'al_cobrar' ? round($l['fraccion'] * 100).' %' : '—' }}</td>
                            <td class="num"><strong>{{ soles($l['pendiente']) }}</strong>@if ($l['ya_liquidado'] > 0)<span class="sub bloque">de {{ soles($l['total']) }}</span>@endif</td>
                        @else
                            <td class="num">{{ soles($l['item']->subtotal()) }}</td><td colspan="5"><span class="etiqueta roja">Sin regla vigente</span></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        @if (! $soloLectura && $conRegla->isNotEmpty())
            <form method="post" action="{{ route('comisiones.liquidar', $profesional) }}" class="fila-form">
                @csrf
                <input type="hidden" name="hasta" value="{{ $hasta->toDateString() }}">
                <div class="campo"><label>Periodo desde</label><input type="date" name="desde" value="{{ $hasta->copy()->startOfMonth()->toDateString() }}"></div>
                <div class="campo" style="flex:1"><label>&nbsp;</label><span class="sub">Se liquida todo lo pendiente hasta el {{ $hasta->format('d/m/Y') }}, incluido lo de meses anteriores.</span></div>
                <button class="boton">Emitir liquidación por {{ soles($conRegla->sum('pendiente')) }}</button>
            </form>
        @endif
    </div>

    <div class="tarjeta separada">
        <div class="titulo-tarjeta"><h2>Liquidaciones</h2></div>
        @forelse ($liquidaciones as $liq)
            <a class="asunto enlace-bloque" href="{{ route('comisiones.liquidacion', $liq) }}"><div><strong>N.º {{ $liq->numero }}</strong> <span class="sub">· {{ $liq->periodo_inicio->format('d/m/Y') }} a {{ $liq->periodo_fin->format('d/m/Y') }}</span></div><div><span class="mono">{{ soles($liq->monto_total) }}</span> <span class="etiqueta {{ ['emitida' => '', 'pagada' => 'firmada', 'anulada' => 'gris'][$liq->estado] }}">{{ L::ESTADOS[$liq->estado] }}</span></div></a>
        @empty
            <div class="vacio">Sin liquidaciones.</div>
        @endforelse
    </div>
@endsection
