<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"></head>
<body style="margin:0;background:#f4f6f5;font-family:Arial,Helvetica,sans-serif;color:#1a1a2e;">
    <div style="max-width:560px;margin:24px auto;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e6ebe8;">
        <div style="background:#0e3b2e;color:#fff;padding:18px 22px;">
            <div style="font-size:12px;letter-spacing:.04em;text-transform:uppercase;opacity:.85;">{{ $jornada->league->name ?? 'Liga' }}</div>
            <div style="font-size:18px;font-weight:bold;">Cierre de {{ $jornada->name }}</div>
        </div>
        <div style="padding:22px;">
            <p>Hola{{ $team->leader_name ? ' ' . $team->leader_name : '' }},</p>
            <p>Se acerca el cierre para registrar las preferencias de fecha y armar las parejas
               de <strong>{{ $team->name }}</strong> en <strong>{{ $jornada->name }}</strong>.</p>
            @if($deadline)
            <p style="font-size:15px;"><strong>Fecha límite:</strong> {{ $deadline->isoFormat('dddd D [de] MMMM, HH:mm') }}</p>
            @endif
            @if($url)
            <p style="margin:24px 0;">
                <a href="{{ $url }}" style="background:#0e3b2e;color:#fff;text-decoration:none;padding:11px 20px;border-radius:8px;display:inline-block;font-weight:bold;">
                    Abrir el portal del equipo
                </a>
            </p>
            <p style="font-size:12px;color:#6b756f;">Si el botón no funciona, copia este enlace:<br>{{ $url }}</p>
            @else
            <p>Ingresa al portal de tu equipo con el enlace que te compartió la organización de la liga.</p>
            @endif
        </div>
        <div style="padding:14px 22px;border-top:1px solid #e6ebe8;font-size:11px;color:#9aa29d;">
            Mensaje automático de Voleo. No respondas a este correo.
        </div>
    </div>
</body>
</html>
