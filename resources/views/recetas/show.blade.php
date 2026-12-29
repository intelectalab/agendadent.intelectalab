@extends('layout')
@section('titulo', 'Receta')

@section('contenido')
    <div class="migas no-imprimir"><a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> › <a href="{{ route('atenciones.show', $receta->atencion) }}">Atención</a> › Receta</div>
    <div class="encabezado no-imprimir">
        <h1>Receta</h1>
        <div class="derecha botones">
            @if (! $receta->estaFirmada() && $esAutor)
                <a class="boton sec" href="{{ route('recetas.edit', $receta) }}">Editar</a>
                <form method="post" action="{{ route('recetas.firmar', $receta) }}" onsubmit="return confirm('Al firmar, la receta ya no podrá modificarse. ¿Firmar ahora?')">@csrf<button class="boton" type="submit">Firmar receta</button></form>
            @elseif ($receta->estaFirmada())
                <button class="boton" onclick="window.print()">Imprimir</button>
            @endif
        </div>
    </div>

    @unless ($receta->estaFirmada())
        <div class="nota-ancha no-imprimir">Borrador. La receta se imprime una vez firmada.</div>
    @endunless

    <div class="tarjeta constancia receta">
        <div class="constancia-cab">
            <div>
                <strong>{{ $empresa->nombre_comercial ?? $empresa->razon_social }}</strong>
                <div class="sub">{{ $sede?->nombre }}{{ $sede?->direccion ? ' · '.$sede->direccion : '' }}</div>
            </div>
            <div class="derecha num">
                <strong>{{ $receta->profesional->nombreCompleto() }}</strong>
                <div class="sub">Cirujano dentista · Colegiatura {{ $receta->profesional->numero_colegiatura }}</div>
                @if ($receta->profesional->especialidad)<div class="sub">{{ $receta->profesional->especialidad }}</div>@endif
            </div>
        </div>
        <dl class="datos dos-columnas">
            <div><dt>Paciente</dt><dd>{{ $paciente->nombreCompleto() }}</dd></div>
            <div><dt>Edad · Documento</dt><dd>{{ $paciente->edad() }} años · <span class="mono">{{ $paciente->tipo_documento }} {{ $paciente->numero_documento }}</span></dd></div>
            <div><dt>Fecha</dt><dd>{{ hora_local($receta->firmada_en ?? $receta->creado_en, 'd/m/Y') }}</dd></div>
            <div><dt>Historia clínica</dt><dd class="mono">{{ $receta->atencion->historiaClinica->numero }}</dd></div>
        </dl>
        <div class="rp">
            <div class="rp-marca">Rp.</div>
            <ol>
                @foreach ($receta->items as $item)
                    <li><strong>{{ $item->denominacion_libre }}</strong><br>{{ $item->dosis }} · {{ $item->frecuencia }} · durante {{ $item->duracion }}@if ($item->indicaciones)<br><span class="sub">{{ $item->indicaciones }}</span>@endif</li>
                @endforeach
            </ol>
            @if ($receta->indicaciones_generales)<p class="indicaciones"><strong>Indicaciones:</strong> {{ $receta->indicaciones_generales }}</p>@endif
        </div>
        @if ($receta->estaFirmada())
            <div class="pie-tarjeta">Firmada digitalmente el {{ hora_local($receta->firmada_en) }}. Huella SHA-256: <code class="mono">{{ $receta->hash_contenido }}</code>
                @if (app()->environment('local')) · Firma simulada en este entorno.@endif</div>
        @endif
    </div>
@endsection
