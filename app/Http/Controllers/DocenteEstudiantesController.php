<?php

namespace App\Http\Controllers;

use App\Models\Docente;
use App\Models\Examen;
use App\Models\Grupo;
use App\Models\Materia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * «Mis estudiantes» del docente: la lista de los estudiantes de sus grupos, con buscador (nombre, apellido, código o CI),
 * filtro por materia, grupo y letra del apellido, y orden por apellido. Aquí también aparece, al momento, la lista
 * de los estudiantes que el docente acaba de importar.
 */
class DocenteEstudiantesController extends Controller
{
    public function index(Request $request)
    {
        $docente = Docente::paraUsuario($request->user());
        $grupos = $docente ? Grupo::with('materia')->where('docente_id', $docente->id)->orderBy('nombre')->get() : collect();

        $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'materia_id' => ['nullable', 'integer'],
            'grupo_id' => ['nullable', 'integer'],
            'letra' => ['nullable', 'string', 'size:1'],
            'orden' => ['nullable', 'in:asc,desc'],
        ]);

        $orden = $request->input('orden', 'asc');
        $materias = $grupos->pluck('materia')->filter()->unique('id')->sortBy('nombre')->values();

        $consulta = DB::table('asignaciones as a')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'a.estudiante_id')
            ->join('materias as m', 'm.id', '=', 'a.materia_id')
            ->leftJoin('grupos as g', 'g.id', '=', 'a.grupo_id')
            ->where(function ($w) use ($grupos, $docente) {
                $w->whereIn('a.grupo_id', $grupos->pluck('id')->all() ?: [0]);
                if ($docente) {
                    $w->orWhere('a.docente_id', $docente->id);
                }
            })
            ->when($request->filled('materia_id'), fn ($q) => $q->where('a.materia_id', (int) $request->materia_id))
            ->when($request->filled('grupo_id'), fn ($q) => $q->where('a.grupo_id', (int) $request->grupo_id))
            ->when($request->filled('buscar'), function ($q) use ($request) {
                $t = trim((string) $request->input('buscar'));
                $q->where(function ($w) use ($t) {
                    $w->where('e.codigo_universitario', 'like', "%{$t}%")
                        ->orWhere('e.documento_identidad', 'like', "%{$t}%")
                        ->orWhere('e.nombres', 'like', "%{$t}%")
                        ->orWhere('e.apellidos', 'like', "%{$t}%")
                        ->orWhereRaw("CONCAT(e.apellidos, ' ', e.nombres) like ?", ["%{$t}%"])
                        ->orWhereRaw("CONCAT(e.nombres, ' ', e.apellidos) like ?", ["%{$t}%"]);
                });
            });

        // Letras del apellido que hay en la lista (antes de filtrar por letra, para poder cambiar de letra).
        $letras = (clone $consulta)->selectRaw('UPPER(SUBSTRING(e.apellidos, 1, 1)) as letra')->distinct()->orderBy('letra')->pluck('letra')->filter()->values();

        $consulta->when($request->filled('letra'), fn ($q) => $q->whereRaw('UPPER(SUBSTRING(e.apellidos, 1, 1)) = ?', [mb_strtoupper((string) $request->letra)]));

        $filas = $consulta
            ->orderBy('e.apellidos', $orden)->orderBy('e.nombres', $orden)
            ->paginate(20, [
                'e.id_estudiante', 'e.codigo_universitario', 'e.documento_identidad', 'e.ci_complemento', 'e.nombres', 'e.apellidos',
                'e.carrera', 'e.estado', 'e.foto_estado', 'e.foto_path',
                'm.id as materia_id', 'm.nombre as materia', 'm.sigla', 'g.nombre as grupo',
            ])
            ->withQueryString();

        $importados = collect(session('importados', []));
        $examenesDeLaMateria = collect();
        if ($importados->isNotEmpty() && $request->filled('materia_id')) {
            $sigla = Materia::whereKey((int) $request->materia_id)->value('sigla');
            $examenesDeLaMateria = Examen::with(['asignatura', 'materia'])->deDocente($request->user())
                ->where('estado', '<>', 'finalizado')
                ->where(fn ($q) => $q->where('materia_id', (int) $request->materia_id)
                    ->orWhereHas('asignatura', fn ($a) => $a->where('codigo', $sigla)))
                ->orderBy('fecha')->limit(6)->get();
        }

        return view('docente.mis-estudiantes', [
            'docente' => $docente,
            'filas' => $filas,
            'grupos' => $grupos,
            'materias' => $materias,
            'letras' => $letras,
            'orden' => $orden,
            'importados' => $importados,
            'examenesDeLaMateria' => $examenesDeLaMateria,
        ]);
    }
}
