@php
    $paquetesUsados = \App\Domain\Esterilizacion\Modelos\Paquete::with('ciclo.equipo')->where('usado_en_atencion_id', $atencion->id)->orderBy('usado_en')->get();
    $puedeRegistrarPaquete = ! $atencion->estaFirmada() && (auth()->user()->tienePermiso('registrar_atencion') || auth()->user()->tienePermiso('gestionar_esterilizacion'));
@endphp
@if ($paquetesUsados->isNotEmpty() || $puedeRegistrarPaquete)
<div class="tarjeta" style="margin-top:20px">
    <div class="titulo-tarjeta"><h2>Instrumental esterilizado</h2><span class="sub derecha">Cada paquete queda ligado a su ciclo, equipo y responsable</span></div>
    @foreach ($paquetesUsados as $p)
        <div class="asunto"><div><code>{{ $p->codigo }}</code> <strong>{{ $p->contenido }}</strong> <span class="sub">· ciclo {{ $p->ciclo->numero_ciclo }} de {{ $p->ciclo->equipo->nombre }} · caduca {{ $p->caduca_el->format('d/m/Y') }}</span></div></div>
    @endforeach
    @if ($puedeRegistrarPaquete)
        <form method="post" action="{{ route('atenciones.paquetes', $atencion) }}" class="fila-form">
            @csrf
            <div @class(['campo', 'invalido' => $errors->has('codigo')]) style="flex:1"><label for="codigo-paquete">Código de la etiqueta</label><input id="codigo-paquete" name="codigo" maxlength="40" placeholder="Escanea o escribe E1-00042-01" autocomplete="off">@error('codigo')<div class="error">{{ $message }}</div>@enderror</div>
            <button class="boton sec">Registrar paquete</button>
        </form>
    @endif
</div>
@endif
