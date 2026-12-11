<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Examen extends Model
{
    protected $table = 'examenes';

    protected $fillable = [
        'materia_id', 'asignatura_id', 'carrera', 'fecha', 'hora_inicio', 'duracion_min', 'ambiente',
        'capacidad', 'estado', 'normas_admision', 'normas_salida',
    ];

    protected $casts = ['fecha' => 'date'];

    public const ESTADOS = ['programado' => 'Programado', 'abierto' => 'Abierto', 'finalizado' => 'Finalizado', 'cancelado' => 'Cancelado'];

    public function materia()
    {
        return $this->belongsTo(Materia::class);
    }

    /** TIS 23/11: personal de control que el docente asignó como auxiliar de este examen. */
    public function auxiliares()
    {
        return $this->belongsToMany(User::class, 'examen_auxiliar', 'examen_id', 'user_id')
            ->withPivot('asignado_por')->withTimestamps();
    }

    public function asignatura()
    {
        return $this->belongsTo(Asignatura::class, 'asignatura_id', 'id_asignatura');
    }

    /** Momento exacto de inicio (fecha + hora, en la zona horaria de los exámenes). */
    public function getInicioAttribute(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($this->fecha->format('Y-m-d').' '.$this->hora_inicio, config('sciem.zona_horaria'));
    }

    public function getFinAttribute(): \Carbon\Carbon
    {
        return $this->inicio->copy()->addMinutes((int) ($this->duracion_min ?: 120));
    }

    /** Desde cuándo pueden entrar los estudiantes al portal para ver su aula y subir su foto. */
    public function portalAbreEn(): \Carbon\Carbon
    {
        return $this->inicio->copy()->subHours(config('sciem.portal_abre_horas'));
    }

    /** Hasta cuándo pueden subir o corregir su foto. */
    public function limiteFoto(): \Carbon\Carbon
    {
        return $this->inicio->copy()->subHours(config('sciem.foto_limite_horas'));
    }

    /** Nombre legible del examen: la asignatura (o materia). */
    public function getNombreAttribute(): string
    {
        return $this->asignatura->nombre ?? $this->materia->nombre ?? 'Examen';
    }

    /** Hora en formato HH:MM (la columna time devuelve HH:MM:SS). */
    /** ¿Ya terminó el examen? (pasó su hora de fin; en la zona horaria del sistema) */
    public function getYaPasoAttribute(): bool
    {
        return now()->greaterThan($this->fin);
    }

    /** ¿El examen ya no admite habilitar, inhabilitar ni registrar ingresos? (finalizado, cancelado o ya terminó) */
    public function getCerradoAttribute(): bool
    {
        return in_array($this->estado, ['finalizado', 'cancelado'], true) || $this->ya_paso;
    }

    /** ¿El examen ya empezó y todavía no terminó? (habilitar a alguien en este momento exige un motivo) */
    public function getEnCursoAttribute(): bool
    {
        return ! $this->cerrado && now()->greaterThanOrEqualTo($this->inicio);
    }

    /** Desde cuándo se puede verificar y registrar ingresos (minutos antes del inicio, configurable). */
    public function getIngresoAbreEnAttribute(): \Carbon\Carbon
    {
        return $this->inicio->copy()->subMinutes((int) config('sciem.ingreso_abre_minutos', 60));
    }

    /**
     * Pasa a "finalizado" los exámenes programados o abiertos cuya hora de fin ya pasó (el estado no cambiaba solo).
     * Se llama al abrir la lista de exámenes y cada 10 minutos desde el programador de tareas.
     *
     * @return int cuántos exámenes se actualizaron
     */
    public static function actualizarVencidos(): int
    {
        $actualizados = 0;

        static::whereIn('estado', ['programado', 'abierto'])
            ->whereDate('fecha', '<=', now()->toDateString())
            ->get()
            ->each(function (Examen $examen) use (&$actualizados) {
                if ($examen->ya_paso) {
                    $examen->update(['estado' => 'finalizado']);
                    $actualizados++;
                }
            });

        return $actualizados;
    }

    public function getHoraAttribute(): string
    {
        return substr((string) $this->hora_inicio, 0, 5);
    }

    /** Estudiantes asignados a la materia del examen (RQ asignaciones). */
    public function getAsignadosAttribute(): int
    {
        if ($this->asignatura_id) {
            return \Illuminate\Support\Facades\DB::table('estudiante_asignatura')
                ->where('id_asignatura', $this->asignatura_id)
                ->count();
        }

        return $this->materia?->asignaciones_count ?? $this->materia?->asignaciones()->count() ?? 0;
    }

    /**
     * Si el usuario es docente, deja solo los exámenes de las materias donde dicta (grupos a su cargo).
     * Para administrador y control no filtra nada.
     */
    public function scopeDeDocente(Builder $q, User $usuario): Builder
    {
        if ($usuario->rol !== 'docente') {
            return $q;
        }

        $docente = Docente::paraUsuario($usuario);
        if (! $docente) {
            return $q->whereRaw('1 = 0');
        }

        $materiaIds = Grupo::where('docente_id', $docente->id)->pluck('materia_id')->unique()->all();
        $siglas = Materia::whereIn('id', $materiaIds)->pluck('sigla')->filter()->all();

        return $q->where(function ($w) use ($materiaIds, $siglas) {
            $w->whereIn('examenes.materia_id', $materiaIds)
              ->orWhereHas('asignatura', fn ($a) => $a->whereIn('codigo', $siglas));
        });
    }

    /** ¿Este usuario puede trabajar con este examen? (el docente solo con los de sus materias) */
    public function permiteA(User $usuario): bool
    {
        return $usuario->rol !== 'docente'
            || static::query()->deDocente($usuario)->whereKey($this->getKey())->exists();
    }

    public function scopeBuscar(Builder $q, ?string $texto): Builder
    {
        return $q->when($texto, fn ($q) => $q->where(function ($w) use ($texto) {
            $w->where('carrera', 'like', "%{$texto}%")
              ->orWhereHas('asignatura', fn ($a) => $a
                  ->where('nombre', 'like', "%{$texto}%")
                  ->orWhere('codigo', 'like', "%{$texto}%"))
              ->orWhereHas('materia', fn ($m) => $m
                  ->where('nombre', 'like', "%{$texto}%")
                  ->orWhere('sigla', 'like', "%{$texto}%"));
        }));
    }
}
