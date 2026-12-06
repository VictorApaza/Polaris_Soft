<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;background:#f3f4f6;padding:24px">
    <div style="max-width:520px;margin:auto;background:#fff;border-radius:12px;padding:28px;border:1px solid #e5e7eb">
        <h2 style="margin:0 0 4px;color:#1e3a8a">SCIEM</h2>
        <p style="margin:0 0 20px;color:#6b7280;font-size:13px">Sistema de Control de Ingreso a Exámenes Masivos</p>

        <p>Hola <b>{{ $docente->name }}</b>,</p>
        <p>Este examen <b>coincide en fecha y hora</b> con otro examen de la misma carrera o con estudiantes en común:</p>

        <p style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;font-size:14px">
            <b>{{ $examen->nombre }}</b> · {{ $examen->carrera }}<br>
            {{ $examen->fecha->format('d/m/Y') }} · {{ $examen->hora }} a {{ $examen->fin->format('H:i') }} · {{ $examen->ambiente }}
        </p>
        @foreach ($otros as $otro)
            <p style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px;font-size:14px">
                <b>{{ $otro->nombre }}</b> · {{ $otro->carrera }}<br>
                {{ $otro->fecha->format('d/m/Y') }} · {{ $otro->hora }} a {{ $otro->fin->format('H:i') }} · {{ $otro->ambiente }}
            </p>
        @endforeach

        <p>Coordina con el otro docente para acordar un horario distinto. Los estudiantes que tengan ambos exámenes
           reciben su propio aviso por correo y en su portal.</p>
    </div>
</body>
</html>
