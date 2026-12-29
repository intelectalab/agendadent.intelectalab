@extends('layout')

@section('titulo', 'Atención')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> / <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a></div>
    <div class="encabezado">
        <div>
            <h1>Atención del {{ $atencion->creado_en->timezone('America/Lima')->format('d/m/Y H:i') }}</h1>
            <div class="sub">{{ \App\Domain\HistoriaClinica\Modelos\Atencion::TIPOS[$atencion->tipo] }} · {{ $atencion->profesional->nombreCompleto() }} · Colegiatura {{ $atencion->profesional->numero_colegiatura }}</div>
        </div>
        <div class="derecha">
            @if ($atencion->estaFirmada())
                <span class="etiqueta firmada">Firmada · no admite cambios</span>
            @else
                <span class="etiqueta borrador">Borrador</span>
            @endif
        </div>
    </div>

    <div class="tarjeta">
        @if ($atencion->corrigeA)
            <div class="nota" style="margin-top:20px">Esta atención corrige la del <a href="{{ route('atenciones.show', $atencion->corrigeA) }}">{{ $atencion->corrigeA->firmada_en->timezone('America/Lima')->format('d/m/Y H:i') }}</a>, que se conserva sin cambios.</div>
        @endif
        @if ($atencion->corregidaPor)
            <div class="nota" style="margin-top:20px">Esta atención fue corregida por una <a href="{{ route('atenciones.show', $atencion->corregidaPor) }}">atención posterior</a>. Se conserva tal como se firmó.</div>
        @endif

        <div class="acto">
            <h3>Motivo de consulta</h3>
            <p>{{ $atencion->motivo_consulta }}</p>
            <h3>Anamnesis</h3>
            <p>{{ $atencion->anamnesis ?: '—' }}</p>
            <h3>Examen estomatológico</h3>
            <p>{{ $atencion->examenTexto() ?: '—' }}</p>
            <h3>Diagnóstico (CIE-10)</h3>
            <p class="sub">Pendiente de catálogo oficial.</p>
            <h3>Plan terapéutico</h3>
            <p>{{ $atencion->plan_terapeutico ?: '—' }}</p>
        </div>

        @if ($atencion->estaFirmada())
            <div class="sello">
                <strong>Firmada el {{ $atencion->firmada_en->timezone('America/Lima')->format('d/m/Y \a \l\a\s H:i') }}</strong> por {{ $atencion->profesional->nombreCompleto() }}.
                La base de datos rechaza cualquier cambio o borrado de este registro.<br>
                Huella del contenido (SHA-256): <code>{{ $atencion->hash_contenido }}</code>
            </div>
        @endif

        <div class="acciones" style="padding:0 24px 24px; border-top:0">
            @if (! $atencion->estaFirmada() && $esAutor)
                <a href="{{ route('atenciones.edit', $atencion) }}" class="boton sec">Editar borrador</a>
                <form method="post" action="{{ route('atenciones.firmar', $atencion) }}" onsubmit="return confirm('Al firmar, la atención ya no podrá modificarse. ¿Firmar ahora?')">
                    @csrf
                    <button class="boton" type="submit">Firmar atención</button>
                </form>
            @elseif ($atencion->estaFirmada() && ! $atencion->corregidaPor && auth()->user()->tienePermiso('registrar_atencion') && auth()->user()->profesional())
                <form method="post" action="{{ route('atenciones.corregir', $atencion) }}">
                    @csrf
                    <button class="boton sec" type="submit">Corregir esta atención</button>
                </form>
            @endif
        </div>
    </div>
@endsection
