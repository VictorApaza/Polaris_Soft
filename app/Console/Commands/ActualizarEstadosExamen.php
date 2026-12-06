<?php

namespace App\Console\Commands;

use App\Models\Examen;
use Illuminate\Console\Command;

/** Marca como "finalizado" los exámenes programados o abiertos cuya hora de fin ya pasó. */
class ActualizarEstadosExamen extends Command
{
    protected $signature = 'sciem:actualizar-estados-examen';

    protected $description = 'Pasa a "finalizado" los exámenes cuya hora de fin ya pasó';

    public function handle(): int
    {
        $n = Examen::actualizarVencidos();
        $this->info("Exámenes marcados como finalizados: {$n}");

        return self::SUCCESS;
    }
}
