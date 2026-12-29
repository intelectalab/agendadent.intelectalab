@extends('layout')
@section('titulo', 'Textos de consentimiento')

@section('contenido')
    <div class="migas"><a href="{{ route('servicios.index') }}">Servicios</a> › Textos de consentimiento</div>
    <div class="encabezado">
        <div><h1>Textos de consentimiento</h1><div class="sub">Cada cambio publica una versión nueva. Los consentimientos firmados conservan la versión que el paciente leyó.</div></div>
        <a class="boton derecha" href="{{ route('plantillas.create') }}">Nuevo texto</a>
    </div>
    <div class="tarjeta">
        @if ($plantillas->isEmpty())
            <div class="vacio">Aún no hay textos publicados.</div>
        @else
            <table>
                <thead><tr><th>Título</th><th>Tipo</th><th>Versión vigente</th><th class="ocultar-movil">Versiones</th><th></th></tr></thead>
                <tbody>
                @foreach ($plantillas as $versiones)
                    @php $vigente = $versiones->firstWhere('activa', true) ?? $versiones->first(); @endphp
                    <tr>
                        <td>{{ $vigente->titulo }}</td>
                        <td>{{ \App\Domain\Consentimientos\Modelos\PlantillaConsentimiento::TIPOS[$vigente->tipo] }}</td>
                        <td class="mono">{{ $vigente->version }} · {{ hora_local($vigente->creado_en, 'd/m/Y') }}</td>
                        <td class="ocultar-movil mono">{{ $versiones->count() }}</td>
                        <td class="num"><a href="{{ route('plantillas.create', ['base' => $vigente->uuid]) }}">Nueva versión</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
