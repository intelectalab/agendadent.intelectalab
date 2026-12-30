<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Etiquetas · ciclo {{ $ciclo->numero_ciclo }}</title>
<style>
    body { font-family: system-ui, sans-serif; margin: 12mm; color: #111; }
    .hoja { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4mm; }
    .etiqueta { border: 1px dashed #888; padding: 3mm 4mm; font-size: 10pt; line-height: 1.35; break-inside: avoid; }
    .codigo { font: 700 13pt ui-monospace, monospace; letter-spacing: .5px; }
    .sub { color: #555; font-size: 8.5pt; }
    @media print { .no-imprimir { display: none; } body { margin: 6mm; } }
</style>
</head>
<body>
<p class="no-imprimir"><button onclick="print()">Imprimir</button></p>
<div class="hoja">
@foreach ($ciclo->paquetes->where('estado', 'disponible') as $p)
    <div class="etiqueta">
        <div class="codigo">{{ $p->codigo }}</div>
        <div>{{ $p->contenido }}</div>
        <div class="sub">{{ $ciclo->equipo->nombre }} · ciclo {{ $ciclo->numero_ciclo }} · {{ $p->esterilizado_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }}</div>
        <div><strong>Caduca: {{ $p->caduca_el->format('d/m/Y') }}</strong></div>
        <div class="sub">Resp.: {{ $ciclo->responsable->nombre }}</div>
    </div>
@endforeach
</div>
</body>
</html>
