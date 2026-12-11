<?php

namespace App\Services;

use App\Models\Ambiente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\ExamenAulaEstudiante;
use App\Models\Habilitacion;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * División de un examen en varias aulas: el docente elige las aulas y el sistema reparte a los estudiantes
 * (en orden alfabético por apellido) y guarda a qué aula va cada uno. Lo que ya existía no cambia:
 * si un examen NO está dividido, todos siguen yendo al aula del examen (examenes.ambiente).
 */
class AulaExamenService
{
    public const MODOS = [
        'capacidad' => 'Llenar cada aula hasta su capacidad (en el orden de la lista)',
        'equitativo' => 'Repartir en partes iguales entre las aulas',
    ];

    /** Estudiantes a repartir: los habilitados del examen (si aún no hay ninguno, todos los candidatos), por apellido. */
    public function estudiantesARepartir(Examen $examen): Collection
    {
        $ids = Habilitacion::where('examen_id', $examen->id)->where('estado', 'habilitado')
            ->pluck('estudiante_id')->map(fn ($v) => (int) $v)->all();

        if (! $ids) {
            $ids = array_map('intval', Habilitacion::candidatosIds($examen));
        }

        return Estudiante::whereIn('id_estudiante', $ids)->where('estado', 'ACTIVO')
            ->orderBy('apellidos')->orderBy('nombres')->get();
    }

    public function estaDividido(Examen $examen): bool
    {
        return ExamenAulaEstudiante::where('examen_id', $examen->id)->exists();
    }

    /**
     * Calcula el reparto sin guardar nada.
     *
     * @param  array<int,int>  $ambienteIds  aulas elegidas, en el orden en que se llenan
     * @return array<int, array<int,int>>    ambiente_id => [id_estudiante, …]
     */
    public function plan(Examen $examen, array $ambienteIds, string $modo = 'capacidad'): array
    {
        $ambienteIds = array_values(array_unique(array_map('intval', $ambienteIds)));
        $ambientes = Ambiente::whereIn('id', $ambienteIds)->get()->keyBy('id');
        $estudiantes = $this->estudiantesARepartir($examen)->pluck('id_estudiante')->map(fn ($v) => (int) $v)->values()->all();

        if (count($ambienteIds) < 1 || $ambientes->count() !== count($ambienteIds)) {
            throw ValidationException::withMessages(['ambientes' => 'Elige al menos un aula registrada.']);
        }
        if (! $estudiantes) {
            throw ValidationException::withMessages(['ambientes' => 'No hay estudiantes para repartir: primero habilita a los estudiantes del examen.']);
        }

        $capacidadTotal = $ambientes->sum('capacidad');
        if ($capacidadTotal < count($estudiantes)) {
            throw ValidationException::withMessages(['ambientes' => 'Las aulas elegidas suman '.$capacidadTotal.' lugares y hay '.count($estudiantes).' estudiantes. Elige más aulas.']);
        }

        foreach ($ambienteIds as $id) {
            $choque = $this->ambienteOcupado($ambientes[$id], $examen->inicio, $examen->fin, $examen->id);
            if ($choque) {
                throw ValidationException::withMessages(['ambientes' => "El aula {$ambientes[$id]->nombre} ya está ocupada en ese horario por «{$choque}»."]);
            }
        }

        // Tamaño de cada aula.
        $tamanos = [];
        if ($modo === 'equitativo') {
            $k = count($ambienteIds);
            $base = intdiv(count($estudiantes), $k);
            $resto = count($estudiantes) % $k;
            foreach ($ambienteIds as $i => $id) {
                $tamanos[$id] = $base + ($i < $resto ? 1 : 0);
                if ($tamanos[$id] > $ambientes[$id]->capacidad) {
                    throw ValidationException::withMessages(['ambientes' => "El aula {$ambientes[$id]->nombre} (capacidad {$ambientes[$id]->capacidad}) no alcanza para una parte igual ({$tamanos[$id]}). Usa «llenar hasta la capacidad» o cambia las aulas."]);
                }
            }
        } else {
            $faltan = count($estudiantes);
            foreach ($ambienteIds as $id) {
                $tamanos[$id] = min($faltan, (int) $ambientes[$id]->capacidad);
                $faltan -= $tamanos[$id];
            }
        }

        $plan = [];
        $desde = 0;
        foreach ($ambienteIds as $id) {
            $plan[$id] = array_slice($estudiantes, $desde, $tamanos[$id]);
            $desde += $tamanos[$id];
        }

        return array_filter($plan, fn ($lista) => $lista !== []);
    }

    /** Guarda el reparto (reemplaza el anterior de este examen) y deja el aula del examen como la primera del reparto. */
    public function aplicar(Examen $examen, array $plan): void
    {
        DB::transaction(function () use ($examen, $plan) {
            ExamenAulaEstudiante::where('examen_id', $examen->id)->delete();

            foreach ($plan as $ambienteId => $estudiantes) {
                foreach ($estudiantes as $estudianteId) {
                    ExamenAulaEstudiante::create([
                        'examen_id' => $examen->id,
                        'estudiante_id' => $estudianteId,
                        'ambiente_id' => $ambienteId,
                    ]);
                }
            }
        });
    }

    /** Vuelve a un solo aula para todos. */
    public function deshacer(Examen $examen): void
    {
        ExamenAulaEstudiante::where('examen_id', $examen->id)->delete();
    }

    /** Pasa a un estudiante a otra de las aulas (cuida la capacidad y que el aula esté libre). */
    public function mover(Examen $examen, Estudiante $estudiante, Ambiente $destino): void
    {
        $choque = $this->ambienteOcupado($destino, $examen->inicio, $examen->fin, $examen->id);
        if ($choque) {
            throw ValidationException::withMessages(['ambiente_id' => "El aula {$destino->nombre} ya está ocupada en ese horario por «{$choque}»."]);
        }

        $ocupados = ExamenAulaEstudiante::where('examen_id', $examen->id)
            ->where('ambiente_id', $destino->id)
            ->where('estudiante_id', '<>', $estudiante->getKey())->count();
        if ($ocupados >= (int) $destino->capacidad) {
            throw ValidationException::withMessages(['ambiente_id' => "El aula {$destino->nombre} ya está llena (capacidad {$destino->capacidad})."]);
        }

        ExamenAulaEstudiante::updateOrCreate(
            ['examen_id' => $examen->id, 'estudiante_id' => $estudiante->getKey()],
            ['ambiente_id' => $destino->id]
        );
    }

    /** Resumen por aula: cantidad de estudiantes y primer / último apellido (para mostrar «A–F»). */
    public function resumen(Examen $examen): array
    {
        $filas = ExamenAulaEstudiante::where('examen_id', $examen->id)
            ->join('estudiante as e', 'e.id_estudiante', '=', 'examen_aula_estudiante.estudiante_id')
            ->orderBy('e.apellidos')->orderBy('e.nombres')
            ->get(['examen_aula_estudiante.ambiente_id', 'e.apellidos', 'e.nombres', 'e.id_estudiante']);

        $ambientes = Ambiente::whereIn('id', $filas->pluck('ambiente_id')->unique())->get()->keyBy('id');

        return $filas->groupBy('ambiente_id')->map(function ($grupo, $ambienteId) use ($ambientes) {
            $a = $ambientes->get($ambienteId);

            return [
                'ambiente_id' => (int) $ambienteId,
                'nombre' => $a?->nombre ?? '—',
                'ubicacion' => $a?->ubicacion,
                'capacidad' => (int) ($a?->capacidad ?? 0),
                'cantidad' => $grupo->count(),
                'desde' => $grupo->first()->apellidos,
                'hasta' => $grupo->last()->apellidos,
            ];
        })->values()->sortBy('nombre')->values()->all();
    }

    /** Aula que le toca a un estudiante en este examen (la del reparto o, si no hay reparto, la del examen). */
    public function nombreDeAula(Examen $examen, Estudiante|int $estudiante): string
    {
        $id = $estudiante instanceof Estudiante ? (int) $estudiante->getKey() : (int) $estudiante;

        return ExamenAulaEstudiante::ambienteDe($examen->id, $id)?->nombre ?? (string) $examen->ambiente;
    }

    /** Aula (modelo) de un estudiante: la del reparto o, si no hay, la del examen. */
    public function ambienteDe(Examen $examen, Estudiante|int $estudiante): ?Ambiente
    {
        $id = $estudiante instanceof Estudiante ? (int) $estudiante->getKey() : (int) $estudiante;

        return ExamenAulaEstudiante::ambienteDe($examen->id, $id)
            ?? Ambiente::where('nombre', (string) $examen->ambiente)->first();
    }

    /**
     * ¿Otro examen usa esa aula en ese horario? Devuelve el nombre del examen que choca (o null si está libre).
     * Cuenta tanto el aula principal de otros exámenes como las aulas de sus repartos.
     */
    public function ambienteOcupado(Ambiente $ambiente, Carbon $inicio, Carbon $fin, ?int $ignorarExamenId = null): ?string
    {
        $dia = $inicio->toDateString();

        $porRepartoIds = DB::table('examen_aula_estudiante')->where('ambiente_id', $ambiente->id)
            ->when($ignorarExamenId, fn ($q) => $q->where('examen_id', '<>', $ignorarExamenId))
            ->distinct()->pluck('examen_id')->all();

        $candidatos = Examen::with(['asignatura', 'materia'])
            ->whereDate('fecha', $dia)
            ->when($ignorarExamenId, fn ($q) => $q->where('id', '<>', $ignorarExamenId))
            ->where(function ($q) use ($ambiente, $porRepartoIds) {
                $q->where('ambiente', $ambiente->nombre);
                if ($porRepartoIds) {
                    $q->orWhereIn('id', $porRepartoIds);
                }
            })
            ->where('estado', '<>', 'cancelado')
            ->get();

        $choque = $candidatos->first(fn (Examen $otro) => $otro->inicio < $fin && $otro->fin > $inicio);

        return $choque ? $choque->nombre.' ('.$choque->hora.')' : null;
    }
}
