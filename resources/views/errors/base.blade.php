<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $codigo }} · AgendaDent</title>
<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f7f8;color:#14232b;display:grid;place-items:center;min-height:100vh}.c{max-width:460px;background:#fff;border:1px solid #dfe5e8;border-radius:12px;padding:32px;text-align:center}.n{color:#0e7c74;font-weight:700;font-size:14px;letter-spacing:.5px}h1{font-size:20px;margin:8px 0 10px}p{color:#5b6b73;line-height:1.5;margin:0 0 20px}a{display:inline-block;background:#0e7c74;color:#fff;border-radius:8px;padding:10px 16px;text-decoration:none;font-weight:600}</style></head>
<body><div class="c">
@php
    $titulos = [403 => 'No tienes permiso', 404 => 'No encontrado', 409 => 'No se puede modificar', 422 => 'No se pudo completar'];
    $defecto = [403 => 'Tu rol no permite esta acción.', 404 => 'El registro no existe o no pertenece a tu clínica.', 409 => 'El registro está en un estado que no admite este cambio.', 422 => 'Revisa los datos e inténtalo de nuevo.'];
    $mensaje = isset($exception) && $exception->getMessage() !== '' && $codigo !== 404 ? $exception->getMessage() : $defecto[$codigo];
@endphp
<div class="n">ERROR {{ $codigo }}</div><h1>{{ $titulos[$codigo] }}</h1><p>{{ $mensaje }}</p><a href="javascript:history.back()">Volver</a>
</div></body></html>
