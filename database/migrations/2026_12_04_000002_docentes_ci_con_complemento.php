<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dos docentes pueden tener el mismo número de CI con complementos distintos (TC-051 / TC-058).
 * Antes la columna `ci` era única por sí sola. Ahora la validación de duplicados (número + complemento)
 * la hace la aplicación y la base solo conserva un índice de búsqueda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->dropUnique(['ci']);
            $table->index(['ci', 'ci_complemento'], 'docentes_ci_complemento_index');
        });
    }

    public function down(): void
    {
        Schema::table('docentes', function (Blueprint $table) {
            $table->dropIndex('docentes_ci_complemento_index');
            $table->unique('ci');
        });
    }
};
