<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;background:#f3f4f6;padding:24px">
    <div style="max-width:520px;margin:auto;background:#fff;border-radius:12px;padding:28px;border:1px solid #e5e7eb">
        <h2 style="margin:0 0 4px;color:#1e3a8a">SCIEM</h2>
        <p style="margin:0 0 20px;color:#6b7280;font-size:13px">Sistema de Control de Exámenes Masivos</p>

        <p>Hola <b>{{ $estudiante->nombres }} {{ $estudiante->apellidos }}</b>,</p>
        <p>Tienes <b>dos exámenes que se cruzan en el horario</b>:</p>

        <p style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;font-size:14px">
            <b>{{ $examen->nombre }}</b><br>
            {{ $examen->fecha->format('d/m/Y') }} · {{ $examen->hora }} a {{ $examen->fin->format('H:i') }} · {{ $examen->ambiente }}
        </p>
        @foreach ($otros as $otro)
            <p style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;font-size:14px">
                <b>{{ $otro->nombre }}</b><br>
                {{ $otro->fecha->format('d/m/Y') }} · {{ $otro->hora }} a {{ $otro->fin->format('H:i') }} · {{ $otro->ambiente }}
            </p>
        @endforeach

        <p>Habla cuanto antes con tus docentes para acordar una fecha u hora distinta para uno de los exámenes.</p>
        <p style="font-size:12px;color:#6b7280">Este aviso también aparece en tu portal de estudiante.</p>
    </div>
</body>
</html>
