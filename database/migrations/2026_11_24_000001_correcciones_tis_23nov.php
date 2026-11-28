<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correcciones pedidas por TIS el 23/11:
 *  - examen_auxiliar: el docente asigna personal de control como auxiliar de su examen.
 *  - expulsion / situacion_excepcional . hora_dispositivo: hora del celular cuando la operación se hizo SIN CONEXIÓN
 *    (dato informativo; la hora oficial sigue siendo la del servidor).
 *  - estudiante . datos_confirmados_at: el estudiante confirma sus datos (carnet y complemento) desde su portal.
 *
 * Es seguro correrla más de una vez: cada cambio se hace solo si todavía no existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('examen_auxiliar')) {
            Schema::create('examen_auxiliar', function (Blueprint $table) {
                $table->id();
                $table->foreignId('examen_id')->constrained('examenes')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('asignado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['examen_id', 'user_id'], 'examen_auxiliar_unico');
            });
        }

        foreach (['expulsion', 'situacion_excepcional'] as $tabla) {
            if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'hora_dispositivo')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->dateTime('hora_dispositivo')->nullable();
                });
            }
        }

        if (Schema::hasTable('estudiante') && ! Schema::hasColumn('estudiante', 'datos_confirmados_at')) {
            Schema::table('estudiante', function (Blueprint $table) {
                $table->timestamp('datos_confirmados_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_auxiliar');

        foreach (['expulsion', 'situacion_excepcional'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'hora_dispositivo')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->dropColumn('hora_dispositivo');
                });
            }
        }

        if (Schema::hasTable('estudiante') && Schema::hasColumn('estudiante', 'datos_confirmados_at')) {
            Schema::table('estudiante', function (Blueprint $table) {
                $table->dropColumn('datos_confirmados_at');
            });
        }
    }
};
