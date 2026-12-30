<!DOCTYPE html>
<html lang="es">
<body style="margin:0;background:#f1f5f8;font-family:Arial,Helvetica,sans-serif;color:#0f1f2e">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 12px">
    <tr><td align="center">
        <table role="presentation" width="520" cellpadding="0" cellspacing="0" style="max-width:520px;background:#fff;border-radius:14px;overflow:hidden">
            <tr><td style="background:#0b1b2b;padding:22px 28px;color:#fff;font-size:20px;font-weight:bold">{{ $clinica }}</td></tr>
            <tr><td style="padding:28px">
                <p style="margin:0 0 14px;font-size:16px">Hola, {{ $nombre }}.</p>
                <p style="margin:0 0 20px;line-height:1.5">Ya puedes ver tus citas, tu estado de cuenta y completar tu ficha de ingreso desde el portal del paciente. Elige tu contraseña con este botón:</p>
                <p style="margin:0 0 22px"><a href="{{ $enlace }}" style="display:inline-block;background:#0d9488;color:#fff;text-decoration:none;padding:12px 22px;border-radius:9px;font-weight:bold">Activar mi acceso</a></p>
                <p style="margin:0;font-size:13px;color:#5b6b7d">El enlace vence en 72 horas. Si no esperabas este correo, ignóralo.</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
