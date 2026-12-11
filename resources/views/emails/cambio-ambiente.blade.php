<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;background:#f3f4f6;padding:24px">
    <div style="max-width:520px;margin:auto;background:#fff;border-radius:12px;padding:28px;border:1px solid #e5e7eb">
        <h2 style="margin:0 0 4px;color:#1e3a8a">SCIEM</h2>
        <p style="margin:0 0 20px;color:#6b7280;font-size:13px">Sistema de Control de Exámenes Masivos</p>

        <p>Hola <b>{{ $estudiante->nombres }} {{ $estudiante->apellidos }}</b>,</p>
        <p>El aula de tu examen <b>{{ $examen->nombre }}</b> cambió:</p>

        <p style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;font-size:15px">
            @if ($anterior)
                <span style="color:#6b7280;text-decoration:line-through">{{ $anterior }}</span> →
            @endif
            <b>{{ $nuevo }}</b><br>
            <span style="font-size:13px;color:#4b5563">{{ $examen->fecha->format('d/m/Y') }} · {{ $examen->hora }} a {{ $examen->fin->format('H:i') }}</span>
        </p>

        @if ($motivo)
            <p style="font-size:14px"><b>Motivo:</b> {{ $motivo }}</p>
        @endif

        <p>Preséntate en la nueva aula con tu carnet y tu código QR.</p>
        <p style="font-size:12px;color:#6b7280">Este aviso también aparece en tu portal de estudiante.</p>
    </div>
</body>
</html>
