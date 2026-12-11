<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mejoras del 10/12 para el rol docente. Solo AGREGA (no cambia ni borra nada de lo que ya existe):
 *  - habilitacion: motivo con el que el docente habilita a un estudiante cuando el examen ya empezó.
 *  - intento_ingreso: foto de prueba que se puede agregar después al intento.
 *  - examen_aula_estudiante: a qué aula va cada estudiante cuando el docente divide el examen en varias aulas.
 *  - examen_cambio_ambiente: historial de los cambios de aula de un examen (para avisar al estudiante y para el reporte).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('habilitacion', function (Blueprint $table) {
            if (! Schema::hasColumn('habilitacion', 'motivo_habilitacion')) {
                $table->string('motivo_habilitacion', 500)->nullable();
            }
            if (! Schema::hasColumn('habilitacion', 'habilitado_por')) {
                $table->unsignedBigInteger('habilitado_por')->nullable();
            }
            if (! Schema::hasColumn('habilitacion', 'habilitado_at')) {
                $table->timestamp('habilitado_at')->nullable();
            }
            if (! Schema::hasColumn('habilitacion', 'durante_examen')) {
                $table->boolean('durante_examen')->default(false);
            }
        });

        Schema::table('intento_ingreso', function (Blueprint $table) {
            if (! Schema::hasColumn('intento_ingreso', 'evidencia_path')) {
                $table->string('evidencia_path', 255)->nullable();
            }
        });

        if (! Schema::hasTable('examen_aula_estudiante')) {
            Schema::create('examen_aula_estudiante', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('examen_id');
                $table->unsignedBigInteger('estudiante_id');
                $table->unsignedBigInteger('ambiente_id');
                $table->timestamps();

                $table->unique(['examen_id', 'estudiante_id'], 'uq_examen_aula_estudiante');
                $table->index(['examen_id', 'ambiente_id'], 'ix_examen_aula_ambiente');
            });
        }

        if (! Schema::hasTable('examen_cambio_ambiente')) {
            Schema::create('examen_cambio_ambiente', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('examen_id')->index();
                $table->string('ambiente_anterior', 100)->nullable();
                $table->string('ambiente_nuevo', 100);
                $table->string('motivo', 500)->nullable();
                $table->unsignedBigInteger('cambiado_por')->nullable();
                $table->unsignedInteger('avisados')->default(0);
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_cambio_ambiente');
        Schema::dropIfExists('examen_aula_estudiante');

        Schema::table('intento_ingreso', function (Blueprint $table) {
            if (Schema::hasColumn('intento_ingreso', 'evidencia_path')) {
                $table->dropColumn('evidencia_path');
            }
        });

        Schema::table('habilitacion', function (Blueprint $table) {
            foreach (['motivo_habilitacion', 'habilitado_por', 'habilitado_at', 'durante_examen'] as $col) {
                if (Schema::hasColumn('habilitacion', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
