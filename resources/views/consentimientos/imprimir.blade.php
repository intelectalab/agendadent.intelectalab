<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $plantilla->titulo }} · {{ $paciente->nombreCompleto() }}</title>
    <style>
        body { font-family: Georgia, "Times New Roman", serif; color:#111; max-width:720px; margin:40px auto; padding:0 24px; line-height:1.6; font-size:15px; }
        .cab { display:flex; justify-content:space-between; border-bottom:2px solid #111; padding-bottom:10px; margin-bottom:24px; font-family:system-ui, sans-serif; font-size:13px; }
        h1 { font-size:20px; text-align:center; margin:0 0 20px; }
        .texto { white-space:pre-line; text-align:justify; }
        .firmas { display:grid; grid-template-columns:1fr 1fr; gap:48px; margin-top:80px; }
        .firmas div { border-top:1px solid #111; padding-top:6px; font-size:13px; font-family:system-ui, sans-serif; }
        .huella { width:90px; height:110px; border:1px solid #111; margin-top:24px; font-size:11px; font-family:system-ui, sans-serif; display:flex; align-items:flex-end; justify-content:center; padding-bottom:4px; }
        .pie { margin-top:40px; font-size:11px; color:#555; font-family:system-ui, sans-serif; }
        .no-imprimir { font-family:system-ui, sans-serif; text-align:right; margin-bottom:20px; }
        .no-imprimir button { background:#0e7c74; color:#fff; border:0; border-radius:8px; padding:10px 16px; font-weight:600; cursor:pointer; }
        @media print { .no-imprimir { display:none; } body { margin:0 auto; } }
    </style>
</head>
<body>
    <div class="no-imprimir"><button onclick="window.print()">Imprimir</button></div>
    <div class="cab">
        <div><strong>{{ $empresa->nombre_comercial ?? $empresa->razon_social }}</strong><br>{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }}<br>{{ $sede?->direccion }}</div>
        <div style="text-align:right">Historia clínica {{ $atencion->historiaClinica->numero }}<br>Texto {{ $plantilla->version }}</div>
    </div>
    <h1>{{ $plantilla->titulo }}</h1>
    <div class="texto">{{ $texto }}</div>
    <div class="firmas">
        <div>Firma del paciente o representante<br>{{ $paciente->nombreCompleto() }}<br>{{ $paciente->tipo_documento }} {{ $paciente->numero_documento }}<div class="huella">Huella</div></div>
        <div>Firma y sello del profesional<br>{{ $atencion->profesional->nombreCompleto() }}<br>Colegiatura {{ $atencion->profesional->numero_colegiatura }}</div>
    </div>
    <div class="pie">Lugar y fecha: ______________________, {{ now(config('agendadent.zona_horaria'))->format('d/m/Y') }}</div>
</body>
</html>
