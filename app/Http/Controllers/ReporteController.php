<?php

namespace App\Http\Controllers;

use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\MotivoInhabilitacion;
use App\Models\TransparenciaIngreso;
use App\Support\ExportadorTabla;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reportes para el docente y el administrador: quiénes entraron, quiénes no, inhabilitados y por qué, incidencias. */
class ReporteController extends Controller
{
    /**
     * Reportes GENERALES (todos los exámenes). TIS 23/11: es lo único que ve el administrador;
     * los reportes detallados de cada examen (asistencia, ausentes, horarios, intentos) son del docente.
     */
    public function index(Request $request)
    {
        $examenes = Examen::with(['asignatura', 'materia'])
            ->deDocente($request->user())
            ->orderByDesc('fecha')->orderByDesc('hora_inicio')
            ->paginate(10);

        $filas = $this->filasDe($examenes->getCollection());

        return view('reportes.index', ['examenes' => $examenes, 'filas' => $filas]);
    }

    /**
     * RQ18 · Cantidades por examen (habilitados, ingresaron, ausentes y cuántos ingresaron por QR y cuántos por sistema),
     * filtrables por rango de fechas y descargables en PDF o Excel.
     */
    public function cantidades(Request $request)
    {
        $request->validate([
            'desde' => ['nullable', 'date', 'before_or_equal:today'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde', 'before_or_equal:today'],
            'formato' => ['nullable', 'in:pdf,xlsx'],
        ], [
            'desde.before_or_equal' => 'La fecha inicial no puede ser una fecha futura.',
            'hasta.before_or_equal' => 'La fecha final no puede ser una fecha futura.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ]);

        $examenes = Examen::with(['asignatura', 'materia'])
            ->deDocente($request->user())
            ->when($request->filled('desde'), fn ($q) => $q->whereDate('fecha', '>=', $request->input('desde')))
            ->when($request->filled('hasta'), fn ($q) => $q->whereDate('fecha', '<=', $request->input('hasta')))
            ->orderByDesc('fecha')->orderByDesc('hora_inicio')
            ->limit(500)->get();

        $filas = $this->filasDe($examenes);
        $total = [
            'habilitados' => $filas->sum('habilitados'),
            'ingresaron' => $filas->sum('ingresaron'),
            'no_ingresaron' => $filas->sum('no_ingresaron'),
            'qr' => $filas->sum('qr'),
            'sistema' => $filas->sum('sistema'),
        ];

        if ($formato = $request->query('formato')) {
            return ExportadorTabla::descargar($formato, ExportadorTabla::nombreArchivo('reporte', 'cantidades', now()->format('Y-m-d')), [
                'titulo' => 'Cantidades de estudiantes por examen',
                'meta' => [
                    'Desde' => $request->filled('desde') ? $request->input('desde') : '—',
                    'Hasta' => $request->filled('hasta') ? $request->input('hasta') : '—',
                ],
                'resumen' => [
                    'Exámenes' => $filas->count(), 'Habilitados' => $total['habilitados'], 'Ingresaron' => $total['ingresaron'],
                    'No ingresaron' => $total['no_ingresaron'], 'Por QR' => $total['qr'], 'Por sistema (código o cédula)' => $total['sistema'],
                ],
                'secciones' => [[
                    'titulo' => 'Exámenes ('.$filas->count().')',
                    'columnas' => ['Examen', 'Carrera', 'Fecha y hora', 'Aula', 'Habilitados', 'Ingresaron', 'No ingresaron', 'Por QR', 'Por sistema'],
                    'filas' => $filas->map(fn ($f) => [
                        $f['examen']->nombre, (string) $f['examen']->carrera,
                        $f['examen']->fecha->format('d/m/Y').' '.$f['examen']->hora, (string) $f['examen']->ambiente,
                        $f['habilitados'], $f['ingresaron'], $f['no_ingresaron'], $f['qr'], $f['sistema'],
                    ])->all(),
                    'alinear' => ['left', 'left', 'left', 'left', 'right', 'right', 'right', 'right', 'right'],
                    'vacio' => 'No hay exámenes en ese rango de fechas.',
                ]],
            ]);
        }

        return view('reportes.cantidades', ['filas' => $filas, 'total' => $total]);
    }

    /**
     * Números de cada examen: habilitados, ingresaron, no ingresaron, inhabilitados, incidencias abiertas
     * y cuántos ingresaron por QR y cuántos por el sistema (código universitario o cédula).
     */
    private function filasDe(\Illuminate\Support\Collection $examenes): \Illuminate\Support\Collection
    {
        $ids = $examenes->pluck('id');

        $porEstado = Habilitacion::selectRaw('examen_id, estado, COUNT(*) as total')
            ->whereIn('examen_id', $ids)->groupBy('examen_id', 'estado')->get()->groupBy('examen_id');

        $ingresaron = TransparenciaIngreso::selectRaw('examen_id, COUNT(DISTINCT estudiante_id) as total')
            ->whereIn('examen_id', $ids)->groupBy('examen_id')->pluck('total', 'examen_id');

        $porMetodo = TransparenciaIngreso::selectRaw('examen_id, metodo_verificacion, COUNT(DISTINCT estudiante_id) as total')
            ->whereIn('examen_id', $ids)->groupBy('examen_id', 'metodo_verificacion')->get()->groupBy('examen_id');

        $noIngresaron = Habilitacion::selectRaw('examen_id, COUNT(*) as total')
            ->where('estado', 'habilitado')->whereIn('examen_id', $ids)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('transparencia_ingreso as t')
                    ->whereColumn('t.estudiante_id', 'habilitacion.estudiante_id')
                    ->whereColumn('t.examen_id', 'habilitacion.examen_id');
            })
            ->groupBy('examen_id')->pluck('total', 'examen_id');

        $incidencias = Incidencia::selectRaw('examen_id, COUNT(*) as total')
            ->where('estado', 'ABIERTA')->whereIn('examen_id', $ids)->groupBy('examen_id')->pluck('total', 'examen_id');

        return $examenes->map(function ($x) use ($porEstado, $ingresaron, $noIngresaron, $incidencias, $porMetodo) {
            $est = ($porEstado->get($x->id) ?? collect())->pluck('total', 'estado');
            $metodos = ($porMetodo->get($x->id) ?? collect())->pluck('total', 'metodo_verificacion');
            $qr = (int) $metodos->get('QR', 0);

            return [
                'examen' => $x,
                'habilitados' => (int) $est->get('habilitado', 0),
                'inhabilitados' => (int) $est->get('inhabilitado', 0),
                'ingresaron' => (int) $ingresaron->get($x->id, 0),
                'no_ingresaron' => (int) $noIngresaron->get($x->id, 0),
                'incidencias' => (int) $incidencias->get($x->id, 0),
                'qr' => $qr,
                'sistema' => (int) $metodos->sum() - $qr,
            ];
        })->values();
    }

    public function show(Request $request, Examen $examen)
    {
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');

        $examen->loadMissing(['asignatura', 'materia']);

        $ingresos = TransparenciaIngreso::where('examen_id', $examen->id)
            ->orderBy('fecha_hora_ingreso')->get();
        $idsIngresaron = $ingresos->pluck('estudiante_id')->unique();

        $habilitaciones = Habilitacion::with(['estudiante', 'motivo'])
            ->where('examen_id', $examen->id)->get();

        $habilitados = $habilitaciones->where('estado', 'habilitado');
        $noIngresaron = $habilitados->reject(fn ($h) => $idsIngresaron->contains($h->estudiante_id))->values();
        $inhabilitados = $habilitaciones->where('estado', 'inhabilitado')->values();

        $porMotivo = $inhabilitados
            ->groupBy(fn ($h) => $h->motivo->descripcion ?? 'Sin motivo registrado')
            ->map->count()->sortDesc();

        $incidencias = Incidencia::with(['estudiante', 'controlador'])
            ->where('examen_id', $examen->id)
            ->orderByDesc('fecha_hora')->get();

        $candidatos = Habilitacion::candidatosIds($examen);
        $fotos = Estudiante::whereIn('id_estudiante', $candidatos)
            ->selectRaw('foto_estado, COUNT(*) as total')->groupBy('foto_estado')->pluck('total', 'foto_estado');

        $estudiantesExamen = Estudiante::whereIn('id_estudiante', $candidatos)
            ->orderBy('apellidos')->orderBy('nombres')
            ->get(['id_estudiante', 'codigo_universitario', 'nombres', 'apellidos']);

        return view('reportes.show', [
            'examen' => $examen,
            'estudiantesExamen' => $estudiantesExamen,
            'totalCandidatos' => count($candidatos),
            'ingresos' => $ingresos,
            'habilitados' => $habilitados->count(),
            'noIngresaron' => $noIngresaron,
            'inhabilitados' => $inhabilitados,
            'porMotivo' => $porMotivo,
            'incidencias' => $incidencias,
            'fotos' => $fotos,
            'motivoTrampaId' => MotivoInhabilitacion::firstOrCreate(['descripcion' => 'Trampa o suplantación detectada'])->id,
        ]);
    }
}
