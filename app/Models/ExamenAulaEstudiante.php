<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aula a la que va un estudiante concreto cuando el docente divide el examen en varias aulas. */
class ExamenAulaEstudiante extends Model
{
    protected $table = 'examen_aula_estudiante';

    protected $fillable = ['examen_id', 'estudiante_id', 'ambiente_id'];

    public function ambiente()
    {
        return $this->belongsTo(Ambiente::class);
    }

    public function estudiante()
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id', 'id_estudiante');
    }

    /** Aula (Ambiente) que le tocó a este estudiante en este examen; null si el examen no está dividido o no lo incluye. */
    public static function ambienteDe(int $examenId, int $estudianteId): ?Ambiente
    {
        $fila = static::where('examen_id', $examenId)->where('estudiante_id', $estudianteId)->first();

        return $fila ? Ambiente::find($fila->ambiente_id) : null;
    }
}
