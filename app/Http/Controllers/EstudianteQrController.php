<?php

namespace App\Http\Controllers;

use App\Mail\QrEstudianteMail;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Habilitacion;
use App\Services\QrEstudianteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * RQ7: código QR de cada estudiante.
 *  - ver():            el administrador ve / imprime el QR de un estudiante.
 *  - publico():        página que abre el estudiante desde el enlace firmado del correo (sin login).
 *  - enviarHabilitados(): envía por correo el enlace a su QR a todos los habilitados de un examen.
 */
class EstudianteQrController extends Controller
{
    public function ver(Estudiante $estudiante, QrEstudianteService $qr)
    {
        return view('estudiantes.qr', [
            'estudiante' => $estudiante,
            'token' => $qr->generarToken($estudiante),
            'publico' => false,
        ]);
    }

    /** Ruta con firma (middleware "signed"): solo funciona con el enlace que llegó por correo. */
    public function publico(Estudiante $estudiante, QrEstudianteService $qr)
    {
        return view('estudiantes.qr', [
            'estudiante' => $estudiante,
            'token' => $qr->generarToken($estudiante),
            'publico' => true,
        ]);
    }

    public function enviarHabilitados(Request $request, Examen $examen)
    {
        // El docente solo puede enviar los QR de los exámenes de sus propias materias (TC-254).
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');

        if ($examen->estado === 'cancelado') {
            return back()->with('error', 'El examen está cancelado: no se envían códigos QR.');
        }

        $estudiantes = Estudiante::whereIn(
            'id_estudiante',
            Habilitacion::where('examen_id', $examen->id)->where('estado', 'habilitado')->pluck('estudiante_id')
        )->get();

        if ($estudiantes->isEmpty()) {
            return back()->with('error', 'Todavía no hay estudiantes habilitados para enviarles su QR.');
        }

        $enviados = 0;
        $fallidos = 0;
        $sinQr = [];   // nombres de quienes NO recibieron su QR, para decírselo al usuario

        foreach ($estudiantes as $estudiante) {
            if (! $estudiante->correo_institucional || ! filter_var($estudiante->correo_institucional, FILTER_VALIDATE_EMAIL)) {
                $fallidos++;
                $sinQr[] = $estudiante->nombre_completo.' (sin correo válido)';
                continue;
            }

            // El enlace vale 30 días: alcanza para el examen sin dejar el QR abierto para siempre.
            $enlace = URL::temporarySignedRoute('qr.publico', now()->addDays(30), ['estudiante' => $estudiante->getKey()]);

            try {
                Mail::to($estudiante->correo_institucional)->send(new QrEstudianteMail($estudiante, $examen, $enlace));
                $enviados++;
            } catch (\Throwable $e) {
                Log::warning('No se pudo enviar el QR a '.$estudiante->correo_institucional.': '.$e->getMessage());
                $fallidos++;
                $sinQr[] = $estudiante->nombre_completo.' (error al enviar)';
            }
        }

        $mensaje = "Se envió el QR a {$enviados} estudiante(s) habilitado(s).";

        if (! $fallidos) {
            return back()->with('status', $mensaje);
        }

        // Se muestran los primeros nombres para que se sepa a quién reenviarle el QR.
        $lista = implode('; ', array_slice($sinQr, 0, 8)).(count($sinQr) > 8 ? '; y '.(count($sinQr) - 8).' más' : '');

        return back()->with('error', $mensaje." No se pudo enviar a {$fallidos}: {$lista}. Si fallan todos, revisa la configuración MAIL_* del servidor.");
    }
}
