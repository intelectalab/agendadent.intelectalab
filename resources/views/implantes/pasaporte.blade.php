<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><title>Pasaporte del implante · {{ $paciente->nombreCompleto() }}</title>
<link rel="stylesheet" href="{{ asset('css/agendadent.css') }}">
<style>body{background:#fff;padding:32px;max-width:860px;margin:auto}h1{font-size:22px;margin:0}table{width:100%}@media print{.no-imprimir{display:none}body{padding:0}}</style>
</head>
<body>
    <div class="no-imprimir" style="text-align:right;margin-bottom:16px"><button class="boton" onclick="window.print()">Imprimir</button></div>
    <h1>Pasaporte del implante</h1>
    <p class="sub">{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }} · emitido el {{ now(config('agendadent.zona_horaria'))->format('d/m/Y') }}</p>
    <p><strong>{{ $paciente->nombreCompleto() }}</strong> · {{ $paciente->tipo_documento }} {{ $paciente->numero_documento }}</p>
    <table>
        <thead><tr><th>Pieza</th><th>Marca y sistema</th><th>Medidas</th><th>Lote</th><th>Colocado</th><th>Profesional</th><th>Estado</th></tr></thead>
        <tbody>
        @foreach ($implantes as $im)
            <tr>
                <td class="mono">{{ $im->pieza_fdi }}</td><td>{{ $im->marca }} {{ $im->sistema }}</td>
                <td class="mono">Ø {{ $im->diametro_mm }} × {{ $im->longitud_mm }} mm</td><td class="mono"><strong>{{ $im->lote }}</strong></td>
                <td>{{ $im->colocado_el->format('d/m/Y') }}</td><td>{{ $im->profesional->nombres }} {{ $im->profesional->apellidos }}<br><span class="sub">{{ $im->profesional->numero_colegiatura }}</span></td>
                <td>{{ \App\Domain\Implantes\Modelos\ImplanteColocado::ESTADOS[$im->estado] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="sub" style="margin-top:24px">Este documento acompaña al paciente. Cualquier odontólogo que intervenga sobre estos implantes necesita la marca, el sistema, las medidas y el lote.</p>
</body>
</html>
