<?php

namespace App\Services;

use App\Mail\CambioAmbienteMail;
use App\Models\Ambiente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\ExamenCambioAmbiente;
use App\Models\Habilitacion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Cambio de aula de un examen (antes o durante el examen) con aviso a los estudiantes:
 *  - queda en el historial (examen_cambio_ambiente), que el portal del estudiante muestra como aviso;
 *  - se envía un correo a cada estudiante afectado (si el correo falla, el cambio se guarda igual).
 */
class CambioAmbienteService
{
    public function __construct(private readonly AulaExamenService $aulas)
    {
    }

    /**
     * @return array{cambio: ExamenCambioAmbiente, avisados: int, fallidos: int}
     */
    public function cambiar(Examen $examen, Ambiente $nuevo, ?string $motivo, ?User $usuario): array
    {
        if ($examen->cerrado) {
            throw ValidationException::withMessages(['ambiente' => 'No se puede cambiar el aula: el examen está finalizado, cancelado o ya terminó.']);
        }
        if ($this->aulas->estaDividido($examen)) {
            throw ValidationException::withMessages(['ambiente' => 'Este examen está dividido en varias aulas. Cambia el aula de cada grupo desde «Dividir en aulas».']);
        }
        if (strcasecmp((string) $examen->ambiente, $nuevo->nombre) === 0) {
            throw ValidationException::withMessages(['ambiente' => 'Elige un aula distinta a la actual.']);
        }

        $choque = $this->aulas->ambienteOcupado($nuevo, $examen->inicio, $examen->fin, $examen->id);
        if ($choque) {
            throw ValidationException::withMessages(['ambiente' => "El aula {$nuevo->nombre} ya está ocupada en ese horario por «{$choque}»."]);
        }

        $anterior = (string) $examen->ambiente;

        $cambio = DB::transaction(function () use ($examen, $nuevo, $motivo, $usuario, $anterior) {
            $examen->update(['ambiente' => $nuevo->nombre, 'capacidad' => $nuevo->capacidad]);

            return ExamenCambioAmbiente::create([
                'examen_id' => $examen->id,
                'ambiente_anterior' => $anterior ?: null,
                'ambiente_nuevo' => $nuevo->nombre,
                'motivo' => $motivo ? mb_substr($motivo, 0, 500) : null,
                'cambiado_por' => $usuario?->id,
                'created_at' => now(),
            ]);
        });

        [$avisados, $fallidos] = $this->avisar($examen->fresh(), $anterior ?: null, $nuevo->nombre, $motivo);
        $cambio->update(['avisados' => $avisados]);

        return ['cambio' => $cambio, 'avisados' => $avisados, 'fallidos' => $fallidos];
    }

    /**
     * El aula ya se cambió (por ejemplo al editar el examen): deja el historial y avisa a los estudiantes.
     *
     * @return array{cambio: ExamenCambioAmbiente, avisados: int, fallidos: int}
     */
    public function registrarCambioAplicado(Examen $examen, ?string $anterior, ?string $motivo, ?User $usuario): array
    {
        $cambio = ExamenCambioAmbiente::create([
            'examen_id' => $examen->id,
            'ambiente_anterior' => $anterior ?: null,
            'ambiente_nuevo' => (string) $examen->ambiente,
            'motivo' => $motivo ? mb_substr($motivo, 0, 500) : null,
            'cambiado_por' => $usuario?->id,
            'created_at' => now(),
        ]);

        [$avisados, $fallidos] = $this->avisar($examen, $anterior ?: null, (string) $examen->ambiente, $motivo);
        $cambio->update(['avisados' => $avisados]);

        return ['cambio' => $cambio, 'avisados' => $avisados, 'fallidos' => $fallidos];
    }

    /** Estudiantes a quienes les importa el aula: los habilitados (y, si aún no hay habilitados, todos los candidatos que no están inhabilitados). */
    public function destinatarios(Examen $examen)
    {
        $habilitados = Habilitacion::where('examen_id', $examen->id)->where('estado', 'habilitado')->pluck('estudiante_id')->all();

        if ($habilitados) {
            return Estudiante::whereIn('id_estudiante', $habilitados)->get();
        }

        $inhabilitados = Habilitacion::where('examen_id', $examen->id)->where('estado', 'inhabilitado')->pluck('estudiante_id')->all();
        $candidatos = array_diff(array_map('intval', Habilitacion::candidatosIds($examen)), array_map('intval', $inhabilitados));

        return Estudiante::whereIn('id_estudiante', $candidatos)->get();
    }

    /** @return array{0:int,1:int} [enviados, fallidos] */
    public function avisar(Examen $examen, ?string $anterior, string $nuevo, ?string $motivo): array
    {
        $enviados = 0;
        $fallidos = 0;

        foreach ($this->destinatarios($examen) as $estudiante) {
            if (! $this->enviarA($estudiante, $examen, $anterior, $nuevo, $motivo)) {
                $fallidos++;

                continue;
            }
            $enviados++;
        }

        return [$enviados, $fallidos];
    }

    /** Un correo; nunca lanza error (el cambio ya está guardado y el estudiante lo ve igual en su portal). */
    public function enviarA(Estudiante $estudiante, Examen $examen, ?string $anterior, string $nuevo, ?string $motivo = null): bool
    {
        $correo = trim((string) $estudiante->correo_institucional);
        if ($correo === '') {
            return false;
        }

        try {
            Mail::to($correo)->send(new CambioAmbienteMail($estudiante, $examen, $anterior, $nuevo, $motivo));

            return true;
        } catch (\Throwable $e) {
            Log::warning('No se pudo avisar el cambio de aula a '.$correo.': '.$e->getMessage());

            return false;
        }
    }

    /** Cambios de aula recientes (últimos 3 días o hasta que termine el examen) de un examen, para el portal del estudiante. */
    public function recientes(Examen $examen)
    {
        return ExamenCambioAmbiente::where('examen_id', $examen->id)
            ->where('created_at', '>=', now()->subDays(3))
            ->orderByDesc('created_at')->get();
    }
}
