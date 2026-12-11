<?php

namespace App\Http\Controllers;

use App\Models\Ambiente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\ExamenAulaEstudiante;
use App\Services\AulaExamenService;
use App\Services\CambioAmbienteService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dividir los estudiantes de un examen en grupos que rinden en distintas aulas (solo el docente del examen). */
class ExamenAulaController extends Controller
{
    public function __construct(
        private readonly AulaExamenService $aulas,
        private readonly CambioAmbienteService $cambios,
    ) {
    }

    public function index(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        $ambientes = Ambiente::orderBy('nombre')->get();
        $ocupadas = [];
        foreach ($ambientes as $a) {
            $ocupadas[$a->id] = $this->aulas->ambienteOcupado($a, $examen->inicio, $examen->fin, $examen->id);
        }

        $asignaciones = ExamenAulaEstudiante::where('examen_id', $examen->id)->pluck('ambiente_id', 'estudiante_id');
        $estudiantes = $this->aulas->estudiantesARepartir($examen);
        // Quien ya tiene aula asignada pero dejó de estar habilitado sigue apareciendo hasta que se vuelva a repartir.
        $faltantes = $asignaciones->keys()->diff($estudiantes->pluck('id_estudiante'));
        if ($faltantes->isNotEmpty()) {
            $estudiantes = $estudiantes->concat(Estudiante::whereIn('id_estudiante', $faltantes)->get())
                ->sortBy(fn ($e) => mb_strtolower($e->apellidos.' '.$e->nombres))->values();
        }

        return view('examenes.aulas', [
            'examen' => $examen,
            'ambientes' => $ambientes,
            'ocupadas' => $ocupadas,
            'dividido' => $asignaciones->isNotEmpty(),
            'resumen' => $this->aulas->resumen($examen),
            'estudiantes' => $estudiantes,
            'asignaciones' => $asignaciones,
            'modos' => AulaExamenService::MODOS,
        ]);
    }

    public function dividir(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        $data = $request->validate([
            'ambientes' => ['required', 'array', 'min:1'],
            'ambientes.*' => ['integer', Rule::exists('ambientes', 'id')],
            'modo' => ['required', Rule::in(array_keys(AulaExamenService::MODOS))],
            'notificar' => ['nullable', 'boolean'],
        ], [
            'ambientes.required' => 'Marca al menos un aula para repartir a los estudiantes.',
        ]);

        $this->exigirAbierto($examen);

        $plan = $this->aulas->plan($examen, $data['ambientes'], $data['modo']);
        $this->aulas->aplicar($examen, $plan);

        $avisados = 0;
        if ($request->boolean('notificar', true)) {
            $nombres = Ambiente::whereIn('id', array_keys($plan))->pluck('nombre', 'id');
            foreach ($plan as $ambienteId => $ids) {
                foreach (Estudiante::whereIn('id_estudiante', $ids)->get() as $est) {
                    if ($this->cambios->enviarA($est, $examen, (string) $examen->ambiente, $nombres[$ambienteId], 'El docente dividió el examen en varias aulas.')) {
                        $avisados++;
                    }
                }
            }
        }

        $total = array_sum(array_map('count', $plan));

        return redirect()->route('examenes.aulas', $examen)
            ->with('status', "Listo: {$total} estudiante(s) repartidos en ".count($plan).' aula(s).'.($avisados ? " Se avisó por correo a {$avisados}." : ''));
    }

    public function mover(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        $data = $request->validate([
            'estudiante_id' => ['required', 'integer', Rule::exists('estudiante', 'id_estudiante')],
            'ambiente_id' => ['required', 'integer', Rule::exists('ambientes', 'id')],
        ]);
        $this->exigirAbierto($examen);

        if (! $this->aulas->estaDividido($examen)) {
            throw ValidationException::withMessages(['ambiente_id' => 'Primero divide el examen en aulas.']);
        }

        $estudiante = Estudiante::findOrFail($data['estudiante_id']);
        $destino = Ambiente::findOrFail($data['ambiente_id']);
        $anterior = $this->aulas->nombreDeAula($examen, $estudiante);

        $this->aulas->mover($examen, $estudiante, $destino);
        $this->cambios->enviarA($estudiante, $examen, $anterior, $destino->nombre, 'El docente te pasó a otra aula.');

        return back()->with('status', "{$estudiante->nombre_completo} ahora rinde en {$destino->nombre}. Se le avisó.");
    }

    public function deshacer(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);
        $this->exigirAbierto($examen);
        $this->aulas->deshacer($examen);

        return redirect()->route('examenes.aulas', $examen)
            ->with('status', 'Se deshizo la división: todos los estudiantes vuelven al aula del examen ('.$examen->ambiente.').');
    }

    private function exigirAbierto(Examen $examen): void
    {
        if ($examen->cerrado) {
            throw ValidationException::withMessages(['ambientes' => 'No se puede cambiar el reparto: el examen está finalizado, cancelado o ya terminó.']);
        }
    }

    private function autorizar(Request $request, Examen $examen): void
    {
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');
        $examen->loadMissing(['asignatura', 'materia']);
    }
}
