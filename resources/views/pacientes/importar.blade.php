@extends('layout')
@section('titulo', 'Importar pacientes')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> › Importar</div>
    <div class="encabezado">
        <div>
            <h1>Importar pacientes desde Excel</h1>
            <div class="sub">Trae la lista que la clínica ya tenía. Primero revisamos todo; nada se registra hasta que confirmes.</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    @if (! $revision)
        <div class="rejilla ancha-derecha separada">
            <div class="tarjeta">
                <form method="post" action="{{ route('pacientes.importar.revisar') }}" enctype="multipart/form-data" class="ficha una-columna">
                    @csrf
                    <div class="campo"><label for="archivo">Archivo Excel (.xlsx) o CSV</label><input id="archivo" type="file" name="archivo" accept=".xlsx,.csv" required></div>
                    <div class="acciones"><button class="boton">Revisar archivo</button></div>
                </form>
            </div>
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Cómo debe venir</h2></div>
                <div class="datos">
                    <p>La primera fila lleva los títulos de las columnas. Reconocemos nombres comunes como «DNI», «Nombres», «Apellido paterno», «Fecha de nacimiento», «Sexo», «Celular» y «Correo».</p>
                    <p>Se exige lo mismo que al registrar a mano: documento (salvo que sea «SIN_DOCUMENTO»), nombres, apellido paterno, fecha de nacimiento y sexo.</p>
                    <p>Los importados no reciben campañas hasta que acepten expresamente (Ley 29733). El DNI queda pendiente de validar con RENIEC.</p>
                    <p><a class="boton sec chico" href="{{ route('pacientes.importar.plantilla') }}">Descargar plantilla</a></p>
                </div>
            </div>
        </div>
    @else
        <div class="cifras">
            <div class="cifra"><span>Listos para importar</span><strong>{{ count($revision['validas']) }}</strong></div>
            <div @class(['cifra', 'deuda' => count($revision['errores'])])><span>Con observaciones</span><strong>{{ count($revision['errores']) }}</strong></div>
            <div class="cifra"><span>Archivo</span><strong style="font-size:1rem">{{ \Illuminate\Support\Str::limit($nombreArchivo, 28) }}</strong></div>
        </div>
        @if ($revision['sin_reconocer'])
            <div class="aviso-convenio">Columnas que no se importan: {{ implode(', ', $revision['sin_reconocer']) }}.</div>
        @endif
        @if (($revision['excedidas'] ?? 0) > 0)
            <div class="aviso-adelanto">El archivo tiene {{ $revision['excedidas'] }} filas más del máximo de {{ \App\Domain\Pacientes\Acciones\ImportarPacientes::MAXIMO_FILAS }} por importación. Divídelo en partes.</div>
        @endif

        @if ($revision['errores'])
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Filas que no entran</h2><span class="sub derecha">Corrígelas en el Excel y vuelve a subirlas después</span></div>
                <table>
                    <thead><tr><th class="num">Fila</th><th>Paciente</th><th>Qué falta</th></tr></thead>
                    <tbody>
                    @foreach (array_slice($revision['errores'], 0, 200) as $e)
                        <tr><td class="num mono">{{ $e['fila'] }}</td><td>{{ $e['nombre'] ?: '—' }}</td><td class="sub">{{ implode(' · ', $e['errores']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="tarjeta" style="margin-top:16px">
            <div class="titulo-tarjeta"><h2>Se van a registrar</h2>@if (count($revision['validas']) > 50)<span class="sub derecha">Primeros 50 de {{ count($revision['validas']) }}</span>@endif</div>
            @if (! $revision['validas'])
                <div class="vacio">Ninguna fila está lista. Revisa las observaciones.</div>
            @else
                <table>
                    <thead><tr><th class="num">Fila</th><th>Paciente</th><th>Documento</th><th>Nacimiento</th><th>Sexo</th><th>Teléfono</th></tr></thead>
                    <tbody>
                    @foreach (array_slice($revision['validas'], 0, 50) as $v)
                        <tr><td class="num mono">{{ $v['fila'] }}</td><td>{{ $v['apellido_paterno'] }} {{ $v['apellido_materno'] }}, {{ $v['nombres'] }}</td><td class="mono">{{ $v['tipo_documento'] }} {{ $v['numero_documento'] }}</td><td class="mono">{{ \Carbon\Carbon::parse($v['fecha_nacimiento'])->format('d/m/Y') }}</td><td>{{ $v['sexo'] }}</td><td>{{ $v['telefono'] ?? '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <form method="post" action="{{ route('pacientes.importar.confirmar') }}" class="acciones datos">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button class="boton">Importar {{ count($revision['validas']) }} pacientes</button>
                    <a class="boton sec" href="{{ route('pacientes.importar') }}">Cancelar</a>
                </form>
            @endif
        </div>
    @endif
@endsection
