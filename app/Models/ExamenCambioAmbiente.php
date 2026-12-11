<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de cambios de aula de un examen (quién, cuándo, de dónde a dónde y por qué). */
class ExamenCambioAmbiente extends Model
{
    protected $table = 'examen_cambio_ambiente';

    public $timestamps = false;

    protected $fillable = ['examen_id', 'ambiente_anterior', 'ambiente_nuevo', 'motivo', 'cambiado_por', 'avisados', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'cambiado_por');
    }

    public function examen()
    {
        return $this->belongsTo(Examen::class);
    }
}
