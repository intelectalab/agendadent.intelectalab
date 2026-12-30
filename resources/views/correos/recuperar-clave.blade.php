<!DOCTYPE html>
<html lang="es">
<body style="margin:0;background:#f1f5f8;font-family:Arial,Helvetica,sans-serif;color:#0f1f2e">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 12px">
    <tr><td align="center">
        <table role="presentation" width="520" cellpadding="0" cellspacing="0" style="max-width:520px;background:#fff;border-radius:14px;overflow:hidden">
            <tr><td style="background:#0b1b2b;padding:22px 28px;color:#fff;font-size:20px;font-weight:bold">Agenda<span style="color:#5eead4">Dent</span></td></tr>
            <tr><td style="padding:28px">
                <p style="margin:0 0 14px;font-size:16px">Hola, {{ $usuario->nombre }}.</p>
                <p style="margin:0 0 20px;line-height:1.5">Recibimos un pedido para restablecer la contraseña de tu cuenta en {{ $usuario->empresa->nombre_comercial ?? $usuario->empresa->razon_social }}. Si fuiste tú, usa este botón:</p>
                <p style="margin:0 0 22px"><a href="{{ $enlace }}" style="display:inline-block;background:#0d9488;color:#fff;text-decoration:none;padding:12px 22px;border-radius:9px;font-weight:bold">Elegir una contraseña nueva</a></p>
                <p style="margin:0 0 8px;font-size:13px;color:#5b6b7d">El enlace vence en {{ $minutos }} minutos y sirve una sola vez.</p>
                <p style="margin:0;font-size:13px;color:#5b6b7d">Si no lo pediste, ignora este correo. Tu contraseña no cambia.</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
