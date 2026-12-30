<div class="segmentado" style="margin-bottom:18px">
    <a href="{{ route('comisiones.index') }}" @class(['activo' => request()->routeIs('comisiones.index', 'comisiones.profesional', 'comisiones.liquidacion')])>Liquidaciones</a>
    <a href="{{ route('comisiones.reglas') }}" @class(['activo' => request()->routeIs('comisiones.reglas')])>Reglas</a>
    <a href="{{ route('comisiones.margen') }}" @class(['activo' => request()->routeIs('comisiones.margen')])>Margen</a>
</div>
