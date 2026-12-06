<?php

namespace App\Services;

use App\Models\Examen;
use App\Models\Estudiante;
use App\Models\Habilitacion;
use Illuminate\Support\Collection;

/**
 * TIS 23/11 · ¿Qué pasa si un estudiante tiene DOS exámenes de materias distintas a la misma hora?
 *
 * El sistema NO bloquea la programación (cada docente programa lo suyo y no puede saber lo del otro),
 * pero AVISA: al docente (al guardar el examen y en su lista de exámenes) y al estudiante (en su portal y por correo).
 * Dos exámenes "se cruzan" si son de la misma fecha y sus intervalos [inicio, fin) se solapan.
 */
class ConflictoHorarioService
{
    /** Máximo de correos que se envían en una sola programación (el resto ve el aviso en su portal). */
    public const MAX_CORREOS = 100;

    public static function seSolapan(Examen $a, Examen $b): bool
    {
        if ($a->is($b)) {
            return false;
        }

        return $a->inicio->lt($b->fin) && $b->inicio->lt($a->fin);
    }

    /** Otros exámenes que se cruzan en horario con este. */
    public function examenesQueSeCruzan(Examen $examen): Collection
    {
        return Examen::with(['asignatura', 'materia'])
            ->whereDate('fecha', $examen->fecha->format('Y-m-d'))
            ->where('id', '<>', $examen->id)
            ->where('estado', '<>', 'cancelado')   // un examen cancelado ya no cuenta
            ->get()
            ->filter(fn (Examen $otro) => self::seSolapan($examen, $otro))
            ->values();
    }

    /**
     * Estudiantes que tienen este examen y otro a la vez.
     *
     * @return array<int, array<int, Examen>>  id_estudiante => exámenes con los que se cruza
     */
    public function estudiantesEnConflicto(Examen $examen): array
    {
        $otros = $this->examenesQueSeCruzan($examen);
        if ($otros->isEmpty()) {
            return [];
        }

        $propios = array_map('intval', Habilitacion::candidatosIds($examen));
        $resultado = [];

        foreach ($otros as $otro) {
            $comunes = array_intersect($propios, array_map('intval', Habilitacion::candidatosIds($otro)));
            foreach ($comunes as $id) {
                $resultado[$id][] = $otro;
            }
        }

        return $resultado;
    }

    /** Cantidad de estudiantes en conflicto de cada examen: [examen_id => n] (solo los que tienen conflicto). */
    public function cantidadesPorExamen(Collection $examenes): array
    {
        $cantidades = [];
        foreach ($examenes as $examen) {
            $n = count($this->estudiantesEnConflicto($examen));
            if ($n > 0) {
                $cantidades[$examen->id] = $n;
            }
        }

        return $cantidades;
    }

    /** Texto de aviso para el docente al guardar un examen (null si no hay conflicto). */
    public function avisoParaDocente(Examen $examen): ?string
    {
        $conflictos = $this->estudiantesEnConflicto($examen);
        if (! $conflictos) {
            return null;
        }

        $nombres = collect($conflictos)->flatten(1)->unique('id')->map(fn (Examen $x) => $x->nombre)->values()->implode(', ');

        return 'Atención: '.count($conflictos).' estudiante(s) tienen otro examen a la misma hora ('.$nombres.'). '
            .'Se les avisará por el portal y por correo; conviene coordinar el horario con el otro docente.';
    }

    /** Exámenes de la MISMA carrera que caen en la misma fecha y horario (aunque aún no compartan estudiantes). */
    public function examenesMismoHorarioDeCarrera(Examen $examen): Collection
    {
        return $this->examenesQueSeCruzan($examen)
            ->filter(fn (Examen $otro) => (string) $otro->carrera === (string) $examen->carrera)
            ->values();
    }

    /**
     * Aviso suave para el docente: hay otro examen de la misma carrera a la misma hora, aunque ningún estudiante
     * esté todavía inscrito en los dos. (Los que sí comparten estudiantes ya salen en avisoParaDocente.)
     */
    public function avisoMismoHorario(Examen $examen): ?string
    {
        $yaAvisados = collect($this->estudiantesEnConflicto($examen))->flatten(1)->pluck('id')->unique();

        $otros = $this->examenesMismoHorarioDeCarrera($examen)
            ->reject(fn (Examen $otro) => $yaAvisados->contains($otro->id));

        if ($otros->isEmpty()) {
            return null;
        }

        $lista = $otros->map(fn (Examen $o) => $o->nombre.' ('.$o->hora.')')->implode(', ');

        return 'Aviso: ya hay otro examen de la misma carrera en la misma fecha y hora: '.$lista
            .'. Coordina el horario con el otro docente para no cruzar a los estudiantes.';
    }

    /**
     * Docentes (con cuenta de usuario activa y correo) que dictan la materia de un examen.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\User>
     */
    public function docentesDe(Examen $examen): Collection
    {
        $materiaIds = collect();
        if ($examen->materia_id) {
            $materiaIds->push((int) $examen->materia_id);
        }
        $codigo = $examen->asignatura?->codigo;
        if ($codigo) {
            $materiaIds = $materiaIds->merge(\App\Models\Materia::where('sigla', $codigo)->pluck('id'));
        }

        $docenteIds = \App\Models\Grupo::whereIn('materia_id', $materiaIds->unique()->all())
            ->whereNotNull('docente_id')->pluck('docente_id')->unique();

        $userIds = \App\Models\Docente::whereIn('id', $docenteIds)->whereNotNull('user_id')->pluck('user_id');

        return \App\Models\User::whereIn('id', $userIds)
            ->where('estado', 'activo')->whereNotNull('email')->where('email', '<>', '')->get();
    }

    /**
     * Avisa por correo a los docentes de los exámenes que se cruzan (el del examen guardado y los de los otros).
     * Nunca lanza errores: un fallo de correo no debe impedir que se guarde el examen.
     *
     * @return int cuántos correos se enviaron
     */
    public function avisarDocentes(Examen $examen): int
    {
        $enviados = 0;

        try {
            $idsEnConflicto = collect($this->estudiantesEnConflicto($examen))->flatten(1)->pluck('id')
                ->merge($this->examenesMismoHorarioDeCarrera($examen)->pluck('id'))->unique();

            $otros = $this->examenesQueSeCruzan($examen)->whereIn('id', $idsEnConflicto->all())->values();
            if ($otros->isEmpty()) {
                return 0;
            }

            // Cada docente recibe un solo correo, aunque dicte varios de los exámenes implicados.
            $destinatarios = [];
            foreach ($this->docentesDe($examen) as $usuario) {
                $destinatarios[$usuario->id] = [$usuario, $examen, $otros->all()];
            }
            foreach ($otros as $otro) {
                foreach ($this->docentesDe($otro) as $usuario) {
                    $destinatarios[$usuario->id] ??= [$usuario, $otro, [$examen]];
                }
            }

            foreach ($destinatarios as [$usuario, $suExamen, $cruzados]) {
                try {
                    \Illuminate\Support\Facades\Mail::to($usuario->email)
                        ->send(new \App\Mail\ConflictoDocenteMail($usuario, $suExamen, $cruzados));
                    $enviados++;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('No se pudo avisar al docente del cruce de horario: '.$e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Aviso a docentes por cruce de horario: '.$e->getMessage());
        }

        return $enviados;
    }

    /**
     * Exámenes de un estudiante que se cruzan entre sí (para el aviso de su portal).
     *
     * @param  Collection<int, Examen>  $examenes  exámenes próximos del estudiante
     * @return array<int, array{0: Examen, 1: Examen}>
     */
    public function paresQueSeCruzan(Collection $examenes): array
    {
        $pares = [];
        $lista = $examenes->values();

        for ($i = 0; $i < $lista->count(); $i++) {
            for ($j = $i + 1; $j < $lista->count(); $j++) {
                if (self::seSolapan($lista[$i], $lista[$j])) {
                    $pares[] = [$lista[$i], $lista[$j]];
                }
            }
        }

        return $pares;
    }

    /**
     * Envía el correo de aviso a los estudiantes en conflicto que tengan correo. Nunca lanza errores:
     * un fallo de correo no debe impedir que se guarde el examen.
     *
     * @return int cuántos correos se enviaron
     */
    public function avisarEstudiantes(Examen $examen): int
    {
        $enviados = 0;

        try {
            $conflictos = $this->estudiantesEnConflicto($examen);
            if (! $conflictos) {
                return 0;
            }

            $estudiantes = Estudiante::whereIn('id_estudiante', array_keys($conflictos))
                ->whereNotNull('correo_institucional')->where('correo_institucional', '<>', '')
                ->limit(self::MAX_CORREOS)->get();

            foreach ($estudiantes as $estudiante) {
                try {
                    \Illuminate\Support\Facades\Mail::to($estudiante->correo_institucional)
                        ->send(new \App\Mail\ConflictoExamenesMail($estudiante, $examen, $conflictos[$estudiante->id_estudiante]));
                    $enviados++;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('No se pudo enviar el aviso de exámenes cruzados: '.$e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Aviso de exámenes cruzados: '.$e->getMessage());
        }

        return $enviados;
    }
}
