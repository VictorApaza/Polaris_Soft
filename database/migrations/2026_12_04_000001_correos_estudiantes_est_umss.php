<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los estudiantes pasan a usar su correo real de la universidad: <código universitario>@est.umss.edu
 * (antes se inventaba "<código>@universidad.edu", que no existe y hacía que los QR nunca llegaran).
 *
 * Es segura de repetir: siempre deja el correo igual a <código>@est.umss.edu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('estudiante')->orderBy('id_estudiante')->chunkById(500, function ($estudiantes) {
            foreach ($estudiantes as $estudiante) {
                $correo = trim((string) $estudiante->codigo_universitario).'@est.umss.edu';

                if ($estudiante->correo_institucional !== $correo) {
                    DB::table('estudiante')
                        ->where('id_estudiante', $estudiante->id_estudiante)
                        ->update(['correo_institucional' => $correo]);
                }
            }
        }, 'id_estudiante');
    }

    public function down(): void
    {
        // No se puede saber qué correo tenía cada estudiante antes: no se revierte.
    }
};
