@extends('layout')
@section('titulo', 'Margen')

@section('contenido')
    <div class="encabezado">
        <div><h1>Comisiones</h1><div class="sub">Lo que deja cada tratamiento ejecutado en {{ $mes->translatedFormat('F Y') }}: precio menos laboratorio, insumos y comisión</div></div>
        <form method="get" class="derecha"><input type="month" name="mes" value="{{ $mes->format('Y-m') }}" onchange="this.form.submit()" class="selector-mes"></form>
    </div>
    @include('comisiones._pestanas')

    <div class="cifras">
        <div class="cifra"><span>Producción ejecutada</span><strong>{{ soles($porProfesional->sum('produccion')) }}</strong></div>
        <div class="cifra"><span>Laboratorio</span><strong>{{ soles($porProfesional->sum('laboratorio')) }}</strong></div>
        <div class="cifra"><span>Comisiones</span><strong>{{ soles($porProfesional->sum('comision')) }}</strong></div>
        <div class="cifra"><span>Margen para la clínica</span><strong>{{ soles($porProfesional->sum('margen')) }}</strong></div>
    </div>

    @foreach (['Por profesional' => $porProfesional, 'Por procedimiento' => $porServicio] as $titulo => $filas)
        <div class="tarjeta separada">
            <div class="titulo-tarjeta"><h2>{{ $titulo }}</h2></div>
            @if ($filas->isEmpty())
                <div class="vacio">No hay tratamientos marcados como ejecutados en este mes.</div>
            @else
                <table>
                    <thead><tr><th></th><th class="num">Tratamientos</th><th class="num">Producción</th><th class="num">Laboratorio</th><th class="num">Insumos</th><th class="num">Comisión</th><th class="num">Margen</th><th class="num">%</th></tr></thead>
                    <tbody>
                    @foreach ($filas as $f)
                        <tr><td><strong>{{ $f['nombre'] }}</strong></td><td class="num">{{ $f['cantidad'] }}</td><td class="num">{{ soles($f['produccion']) }}</td><td class="num">{{ soles($f['laboratorio']) }}</td><td class="num">{{ soles($f['insumos']) }}</td><td class="num">{{ soles($f['comision']) }}</td><td class="num"><strong>{{ soles($f['margen']) }}</strong></td><td class="num">{{ $f['porcentaje'] }} %</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
    <p class="sub" style="margin-top:12px">Los insumos solo cuentan si el lote tiene costo de compra registrado en Inventario.</p>
@endsection
