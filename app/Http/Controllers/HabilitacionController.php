<?php

namespace App\Http\Controllers;

use App\Models\Asignacion;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\ExamenAulaEstudiante;
use App\Models\Grupo;
use App\Models\Habilitacion;
use App\Models\Ingreso;
use App\Models\MotivoInhabilitacion;
use App\Models\NormaParticular;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HabilitacionController extends Controller
{
    /** Pantalla: estudiantes candidatos del examen (filtrables por grupo si el examen es por materia). */
    public function index(Request $request, Examen $examen)
    {
        $this->autorizarExamen($request, $examen);

        // Los exámenes creados con el formulario nuevo se ligan a una asignatura (sin grupos);
        // los anteriores se ligan a una materia con grupos.
        $usaGrupos = ! $examen->asignatura_id;
        $grupos = $usaGrupos ? Grupo::where('materia_id', $examen->materia_id)->orderBy('nombre')->get() : collect();
        $grupoId = $usaGrupos ? ((int) $request->query('grupo_id') ?: null) : null;

        $request->validate([
            'orden' => ['nullable', 'in:asc,desc'],
            'letra' => ['nullable', 'string', 'size:1'],
        ]);
        $orden = $request->input('orden', 'asc');
        $letra = $request->filled('letra') ? mb_strtoupper((string) $request->input('letra')) : null;

        $ids = Habilitacion::candidatosIds($examen, $grupoId);
        $todos = Estudiante::whereIn('id_estudiante', $ids)->orderBy('apellidos', $orden)->orderBy('nombres', $orden)->get();

        // Letras con las que empiezan los apellidos (para el filtro por letra) y lista final.
        $letras = $todos->map(fn ($e) => mb_strtoupper(mb_substr((string) $e->apellidos, 0, 1)))->filter()->unique()->sort()->values();
        $estudiantes = $letra ? $todos->filter(fn ($e) => mb_strtoupper(mb_substr((string) $e->apellidos, 0, 1)) === $letra)->values() : $todos;

        $gruposPorEstudiante = [];
        if ($usaGrupos && $ids) {
            $gruposPorEstudiante = Asignacion::with('grupo')
                ->where('materia_id', $examen->materia_id)
                ->whereIn('estudiante_id', $ids)
                ->get()
                ->mapWithKeys(fn ($a) => [$a->estudiante_id => $a->grupo?->nombre])
                ->all();
        }

        $habilitaciones = Habilitacion::where('examen_id', $examen->id)->get()->keyBy('estudiante_id');

        $resumen = ['habilitado' => 0, 'inhabilitado' => 0, 'sin_evaluar' => 0];
        foreach ($todos as $est) {
            $h = $habilitaciones->get($est->id_estudiante);
            $resumen[$h ? $h->estado : 'sin_evaluar']++;
        }

        $motivos = MotivoInhabilitacion::orderBy('descripcion')->get();
        $normas = NormaParticular::where('examen_id', $examen->id)->pluck('norma', 'estudiante_id');

        // Si el examen está dividido en aulas, a cada estudiante se le muestra la suya.
        $aulaPorEstudiante = ExamenAulaEstudiante::where('examen_id', $examen->id)->with('ambiente')->get()
            ->mapWithKeys(fn ($f) => [$f->estudiante_id => $f->ambiente?->nombre])->all();

        return view('examenes.habilitados', compact(
            'examen', 'usaGrupos', 'grupos', 'grupoId', 'estudiantes', 'gruposPorEstudiante',
            'habilitaciones', 'resumen', 'motivos', 'normas', 'orden', 'letra', 'letras', 'aulaPorEstudiante'
        ));
    }

    /**
     * Habilita a varios estudiantes de un solo golpe:
     *  - los marcados con checkbox (estudiante_ids[]), o
     *  - "habilitar a todos" (todos=1) los de la materia, o solo los del grupo filtrado (grupo_id).
     */
    public function habilitarMasiva(Request $request, Examen $examen)
    {
        $this->autorizarExamen($request, $examen);

        $request->validate([
            'estudiante_ids' => ['required_without:todos', 'array'],
            'estudiante_ids.*' => ['integer', Rule::exists('estudiante', 'id_estudiante')],
            'grupo_id' => ['nullable', 'integer'],
        ], [
            'estudiante_ids.required_without' => 'Selecciona al menos un estudiante.',
        ]);

        // Un examen finalizado, cancelado o que ya terminó no admite nuevas habilitaciones.
        if ($examen->cerrado) {
            return back()->withErrors(['estudiante_ids' => 'No se puede habilitar estudiantes: el examen está finalizado, cancelado o ya terminó.']);
        }

        // Con el examen ya empezado, habilitar a alguien exige explicar por qué (queda en los reportes).
        $durante = null;
        if ($examen->en_curso) {
            $datosMotivo = $request->validate([
                'motivo_habilitacion' => ['required', 'string', 'min:5', 'max:500'],
            ], [
                'motivo_habilitacion.required' => 'El examen ya empezó: escribe el motivo por el que habilitas al estudiante.',
                'motivo_habilitacion.min' => 'Explica el motivo con al menos 5 letras.',
            ]);
            $durante = ['motivo' => trim($datosMotivo['motivo_habilitacion']), 'usuario_id' => $request->user()->id];
        }

        if ($request->boolean('todos')) {
            $grupoId = $request->filled('grupo_id') ? (int) $request->grupo_id : null;
            $ids = Habilitacion::idsDelGrupo($examen, $grupoId);
            $respetar = true;
        } else {
            $ids = array_map('intval', $request->input('estudiante_ids', []));
            $respetar = false;
        }

        // Solo se habilita a estudiantes ACTIVOS: el control de ingreso rechazaría a los demás.
        $separados = Habilitacion::separarActivos($ids);
        $resultado = Habilitacion::habilitar($examen, $separados['activos'], $respetar, $durante);
        $noActivos = count($separados['no_activos']);

        if ($noActivos > 0 && count($resultado['habilitados']) === 0 && count($resultado['respetados']) === 0 && ! $resultado['ignorados']) {
            return back()->withErrors(['estudiante_ids' => $noActivos.' estudiante(s) no están activos y no se pueden habilitar. Actívalos primero en el módulo de estudiantes.']);
        }

        $n = count($resultado['habilitados']);
        $mensaje = "{$n} estudiante(s) habilitado(s) para el examen.";
        if ($noActivos > 0) {
            $mensaje .= " {$noActivos} no estaban activos y no se habilitaron.";
        }
        if ($resultado['respetados']) {
            $mensaje .= ' Se respetaron '.count($resultado['respetados']).' inhabilitado(s); para habilitarlos usa el botón "Habilitar" de cada uno.';
        }
        if ($resultado['ignorados']) {
            $mensaje .= ' '.count($resultado['ignorados']).' no estaban asignados a la materia y se ignoraron.';
        }

        return back()->with('status', $mensaje);
    }

    /** Registra el motivo y deja a un estudiante inhabilitado para este examen puntual. */
    public function inhabilitar(Request $request, Examen $examen, Estudiante $estudiante)
    {
        $this->autorizarExamen($request, $examen);

        $data = $request->validate([
            'motivo_inhabilitacion_id' => ['required', Rule::exists('motivo_inhabilitacion', 'id')],
            'observacion' => ['nullable', 'string', 'max:500'],
        ], [
            'motivo_inhabilitacion_id.required' => 'Selecciona la causa de inhabilitación.',
        ]);

        if ($examen->cerrado) {
            throw ValidationException::withMessages([
                'motivo_inhabilitacion_id' => 'No se puede cambiar la habilitación: el examen está finalizado, cancelado o ya terminó.',
            ]);
        }

        // Quien ya registró su ingreso no se puede inhabilitar: el registro de ingreso es inmutable.
        if (Ingreso::where('examen_id', $examen->id)->where('estudiante_id', $estudiante->getKey())->exists()) {
            throw ValidationException::withMessages([
                'motivo_inhabilitacion_id' => 'No se puede inhabilitar a un estudiante que ya registró su ingreso a este examen.',
            ]);
        }

        if (! Habilitacion::idsAsignados($examen, [$estudiante->getKey()])) {
            throw ValidationException::withMessages([
                'motivo_inhabilitacion_id' => 'Ese estudiante no está asignado a la materia de este examen.',
            ]);
        }

        $motivo = MotivoInhabilitacion::find($data['motivo_inhabilitacion_id']);
        if ($motivo->descripcion === 'Otro' && blank($data['observacion'] ?? null)) {
            throw ValidationException::withMessages([
                'observacion' => 'Cuando la causa es "Otro" debes explicar el motivo en la observación.',
            ]);
        }

        Habilitacion::updateOrCreate(
            ['estudiante_id' => $estudiante->getKey(), 'examen_id' => $examen->id],
            [
                'estado' => 'inhabilitado',
                'motivo_inhabilitacion_id' => $data['motivo_inhabilitacion_id'],
                'observacion' => $data['observacion'] ?? null,
            ]
        );

        return back()->with('status', "{$estudiante->nombre_completo} quedó inhabilitado para este examen.");
    }

    /** Vuelve a dejar al estudiante "sin evaluar" para este examen (borra la decisión). */
    public function quitar(Request $request, Examen $examen, Estudiante $estudiante)
    {
        $this->autorizarExamen($request, $examen);

        if ($examen->cerrado) {
            return back()->withErrors(['quitar' => 'No se puede cambiar la habilitación: el examen está finalizado, cancelado o ya terminó.']);
        }
        if (Ingreso::where('examen_id', $examen->id)->where('estudiante_id', $estudiante->getKey())->exists()) {
            return back()->withErrors(['quitar' => 'No se puede quitar la habilitación de un estudiante que ya registró su ingreso.']);
        }

        Habilitacion::where('estudiante_id', $estudiante->getKey())
            ->where('examen_id', $examen->id)
            ->delete();

        return back()->with('status', 'Se quitó la decisión anterior; el estudiante vuelve a estar sin evaluar.');
    }

    /** El docente solo puede trabajar con los exámenes de sus propias materias. */
    private function autorizarExamen(Request $request, Examen $examen): void
    {
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');
    }
}
