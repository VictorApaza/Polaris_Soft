<?php

namespace App\Http\Controllers;

use App\Models\Ambiente;
use App\Models\Docente;
use App\Models\Examen;
use App\Models\Expulsion;
use App\Models\Grupo;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\Ingreso;
use App\Models\IntentoIngreso;
use App\Models\Materia;
use App\Models\Verificacion;
use App\Services\CambioAmbienteService;
use App\Services\ConflictoHorarioService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de exámenes: es del DOCENTE y solo para las materias que dicta (grupos a su cargo). El administrador ya no
 * programa exámenes; sigue viendo reportes, respaldos, usuarios, materias y ambientes.
 */
class ExamenController extends Controller
{
    /** Letras, espacios, acentos y ñ (sin números ni símbolos). */
    private const REGEX_ALFABETICO = '/^[\pL\s]+$/u';

    public function __construct(private readonly CambioAmbienteService $cambios)
    {
    }

    public function index(Request $request)
    {
        // Los exámenes cuya hora de fin ya pasó se marcan como finalizados (el estado no cambiaba solo).
        Examen::actualizarVencidos();

        $examenes = Examen::with(['materia' => fn ($q) => $q->withCount('asignaciones')])
            ->deDocente($request->user())
            ->buscar($request->string('buscar')->toString())
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->estado))
            ->when($request->filled('ambiente'), fn ($q) => $q->where('ambiente', $request->ambiente))
            ->orderBy('fecha')->orderBy('hora_inicio')
            ->paginate(5)
            ->withQueryString();

        $stats = [
            'programados' => Examen::deDocente($request->user())->where('estado', '<>', 'finalizado')->count(),
            'ambientes' => Examen::deDocente($request->user())->where('estado', '<>', 'finalizado')->distinct('ambiente')->count('ambiente'),
        ];

        $asignaturas = $this->asignaturasDisponibles($request);
        $carreras = $asignaturas->pluck('carrera')->unique()->sort()->values();
        $ambientes = Ambiente::orderBy('nombre')->get();

        // TIS 23/11: cuántos estudiantes de cada examen tienen otro examen a la misma hora (aviso al docente).
        $conflictos = app(ConflictoHorarioService::class)->cantidadesPorExamen($examenes->getCollection());

        return view('examenes.index', compact('examenes', 'stats', 'asignaturas', 'carreras', 'ambientes', 'conflictos'));
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);

        try {
            $examen = Examen::create($data);
        } catch (QueryException $e) {
            return $this->errorDuplicado();
        }

        return $this->conAvisoDeHorario(
            redirect()->route('examenes.index')->with('status', 'Examen registrado correctamente.'),
            $examen
        );
    }

    public function update(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);
        $data = $this->validar($request, $examen);
        $ambienteAnterior = (string) $examen->ambiente;

        try {
            $examen->update($data);
        } catch (QueryException $e) {
            return $this->errorDuplicado();
        }

        $redireccion = redirect()->route('examenes.index')->with('status', 'Examen actualizado correctamente.');

        // Si al editar cambió el aula, queda en el historial y se avisa a los estudiantes (por correo y en su portal).
        if ($ambienteAnterior !== '' && $ambienteAnterior !== (string) $examen->ambiente && ! $examen->fresh()->cerrado) {
            try {
                $this->cambios->registrarCambioAplicado($examen->fresh(), $ambienteAnterior, null, $request->user());
                $redireccion->with('status', 'Examen actualizado correctamente. Se avisó a los estudiantes del cambio de aula.');
            } catch (\Throwable $e) {
                report($e);   // el aviso nunca debe impedir que el examen se guarde
            }
        }

        return $this->conAvisoDeHorario($redireccion, $examen->fresh());
    }

    /**
     * Cambia el aula del examen (también cuando ya empezó) y avisa a los estudiantes por correo y en su portal.
     * Es una acción aparte de «Editar» para poder hacerlo rápido, con su motivo, sin tocar fecha ni hora.
     */
    public function cambiarAmbiente(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        $data = $request->validate([
            'ambiente' => ['required', 'string', Rule::exists('ambientes', 'nombre')],
            'motivo' => ['nullable', 'string', 'max:500'],
        ], [
            'ambiente.required' => 'Elige la nueva aula.',
            'ambiente.exists' => 'Selecciona un ambiente registrado.',
        ]);

        $nuevo = Ambiente::where('nombre', $data['ambiente'])->firstOrFail();
        $r = $this->cambios->cambiar($examen, $nuevo, $data['motivo'] ?? null, $request->user());

        $mensaje = "El examen pasó al aula {$nuevo->nombre}. Se avisó por correo a {$r['avisados']} estudiante(s) y el cambio ya aparece en su portal.";
        if ($r['fallidos'] > 0) {
            $mensaje .= " No se pudo enviar el correo a {$r['fallidos']} (igual lo ven en su portal).";
        }

        return redirect()->route('examenes.index')->with('status', $mensaje);
    }

    public function destroy(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        // Un examen con estudiantes habilitados o con registros de control ya no se puede borrar (se perdería la
        // trazabilidad de ingresos). Si no se va a tomar, se cambia su estado a "Cancelado".
        if ($this->tieneRegistros($examen)) {
            return redirect()->route('examenes.index')->with('error',
                'No se puede eliminar este examen porque ya tiene estudiantes habilitados o registros de control '
                .'(ingresos, verificaciones, expulsiones o incidencias). Si no se va a tomar, cámbialo al estado Cancelado.');
        }

        try {
            $examen->delete();
        } catch (QueryException $e) {
            report($e);

            return redirect()->route('examenes.index')->with('error',
                'No se pudo eliminar el examen porque tiene registros asociados. Cámbialo al estado Cancelado.');
        }

        return redirect()->route('examenes.index')->with('status', 'Examen eliminado.');
    }

    /** ¿Tiene habilitados o cualquier registro de control que no debe perderse? */
    private function tieneRegistros(Examen $examen): bool
    {
        return Habilitacion::where('examen_id', $examen->id)->where('estado', 'habilitado')->exists()
            || Ingreso::where('examen_id', $examen->id)->exists()
            || Expulsion::where('examen_id', $examen->id)->exists()
            || Verificacion::where('examen_id', $examen->id)->exists()
            || IntentoIngreso::where('examen_id', $examen->id)->exists()
            || Incidencia::where('examen_id', $examen->id)->exists();
    }

    private function validar(Request $request, ?Examen $actual = null): array
    {
        $data = $request->validate([
            'asignatura_id' => [
                'required',
                'exists:asignatura,id_asignatura',
                Rule::unique('examenes', 'asignatura_id')
                    ->where('carrera', $request->input('carrera'))
                    ->where('fecha', $request->input('fecha'))
                    ->where('hora_inicio', $request->input('hora_inicio'))
                    ->ignore($actual?->id),
            ],
            'carrera' => ['required', 'string', 'max:150', Rule::in($this->asignaturasDisponibles($request)->pluck('carrera')->unique()->all())],
            'fecha' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addDays((int) config('sciem.examen_max_dias', 365))->toDateString()],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'duracion_min' => ['required', 'integer', 'min:15', 'max:480'],
            'ambiente' => ['required', 'string', Rule::exists('ambientes', 'nombre')],
            'estado' => ['required', Rule::in(array_keys(Examen::ESTADOS))],
            'normas_admision' => ['nullable', 'string', 'max:1000'],
            'normas_salida' => ['nullable', 'string', 'max:1000'],
        ], [
            'asignatura_id.required' => 'Selecciona una asignatura.',
            'asignatura_id.exists' => 'La asignatura seleccionada no existe.',
            'asignatura_id.unique' => 'Ya existe un examen para esta asignatura, carrera, fecha y hora de inicio.',
            'carrera.required' => 'Selecciona una carrera.',
            'carrera.in' => 'Selecciona una carrera registrada.',
            'ambiente.exists' => 'Selecciona un ambiente registrado.',
            'fecha.after_or_equal' => 'La fecha del examen debe ser igual o posterior a hoy.',
            'fecha.before_or_equal' => 'La fecha del examen no puede ser más de '.(int) config('sciem.examen_max_dias', 365).' días después de hoy.',
            'hora_inicio.date_format' => 'La hora debe tener el formato HH:MM.',
        ]);

        // El docente solo programa exámenes de las asignaturas (materias) que dicta.
        if (! $this->asignaturasDisponibles($request)->contains('id', (int) $data['asignatura_id'])) {
            throw ValidationException::withMessages([
                'asignatura_id' => 'Solo puedes programar exámenes de las materias que dictas.',
            ]);
        }

        $asignaturaPertenece = DB::table('estudiante_asignatura as ea')
            ->join('asignatura as a', 'a.id_asignatura', '=', 'ea.id_asignatura')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'ea.id_estudiante')
            ->where('a.id_asignatura', $data['asignatura_id'])
            ->where('e.carrera', $data['carrera'])
            ->exists();

        if (! $asignaturaPertenece) {
            throw ValidationException::withMessages([
                'asignatura_id' => 'La asignatura seleccionada no está asignada a estudiantes de la carrera indicada.',
            ]);
        }

        // Bug 1-1 (Sprint 5): no se puede programar un examen en una hora que ya pasó.
        // Al EDITAR solo se exige si cambian la fecha o la hora (un examen de hoy que ya empezó puede seguir editándose).
        $cambiaHorario = ! $actual
            || $actual->fecha->format('Y-m-d') !== $data['fecha']
            || $actual->hora !== substr((string) $data['hora_inicio'], 0, 5);
        $inicioReal = Carbon::createFromFormat('Y-m-d H:i', $data['fecha'].' '.$data['hora_inicio'], config('sciem.zona_horaria'));
        if ($cambiaHorario && $inicioReal->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'hora_inicio' => 'No es posible programar un examen en una hora que ya ha transcurrido.',
            ]);
        }

        // Un ambiente no puede tener dos exámenes que se crucen en el mismo día y horario.
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $data['fecha'].' '.$data['hora_inicio']);
        $fin = $inicio->copy()->addMinutes((int) $data['duracion_min']);

        $choque = Examen::with(['asignatura', 'materia'])
            ->where('ambiente', $data['ambiente'])
            ->whereDate('fecha', $data['fecha'])
            ->when($actual, fn ($q) => $q->where('id', '<>', $actual->id))
            ->get()
            ->first(function (Examen $otro) use ($inicio, $fin) {
                $ini = Carbon::parse($otro->fecha->format('Y-m-d').' '.$otro->hora);

                return $ini < $fin && $ini->copy()->addMinutes((int) $otro->duracion_min) > $inicio;
            });

        if ($choque) {
            $nombre = $choque->asignatura->nombre ?? $choque->materia->nombre ?? 'otra asignatura';
            throw ValidationException::withMessages([
                'ambiente' => "Ya existe un examen de {$nombre} programado en este ambiente en ese horario ({$choque->hora}).",
            ]);
        }

        $ambiente = Ambiente::where('nombre', $data['ambiente'])->firstOrFail();
        $data['capacidad'] = $ambiente->capacidad;

        return $data;
    }

    /**
     * TIS 23/11: si algún estudiante de este examen tiene otro examen a la misma hora, se le avisa al docente
     * (mensaje al guardar) y a los estudiantes (correo; en su portal el aviso aparece siempre).
     */
    private function conAvisoDeHorario($redireccion, Examen $examen)
    {
        $servicio = app(ConflictoHorarioService::class);

        try {
            // Aviso fuerte: hay estudiantes que tienen este examen y otro a la vez (se les avisa por correo).
            $avisoEstudiantes = $servicio->avisoParaDocente($examen);
            // Aviso suave: otro examen de la misma carrera cae en el mismo horario (aunque aún no compartan estudiantes).
            $avisoMismoHorario = $servicio->avisoMismoHorario($examen);

            if ($avisoEstudiantes) {
                $servicio->avisarEstudiantes($examen);
            }
            if ($avisoEstudiantes || $avisoMismoHorario) {
                $servicio->avisarDocentes($examen);   // correo a los docentes de los exámenes que se cruzan
                $redireccion->with('warning', trim($avisoEstudiantes.' '.$avisoMismoHorario));
            }
        } catch (\Throwable $e) {
            report($e);   // el aviso nunca debe impedir que el examen se guarde
        }

        return $redireccion;
    }

    private function autorizar(Request $request, Examen $examen): void
    {
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');
    }

    /** Asignaturas con estudiantes inscritos que el docente puede examinar (código de asignatura = sigla de su materia). */
    private function asignaturasDisponibles(Request $request)
    {
        $docente = Docente::paraUsuario($request->user());
        $siglas = $docente
            ? Materia::whereIn('id', Grupo::where('docente_id', $docente->id)->pluck('materia_id')->unique())->pluck('sigla')->filter()->all()
            : [];

        return DB::table('estudiante_asignatura as ea')
            ->join('asignatura as a', 'a.id_asignatura', '=', 'ea.id_asignatura')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'ea.id_estudiante')
            ->whereNotNull('e.carrera')
            ->where('e.carrera', '<>', '')
            ->whereIn('a.codigo', $siglas)
            ->select('a.id_asignatura as id', 'a.codigo', 'a.nombre', 'e.carrera')
            ->distinct()
            ->orderBy('e.carrera')
            ->orderBy('a.nombre')
            ->get();
    }

    /** Respaldo por si dos envíos llegan a la vez (doble clic): la restricción única de la BD lo rechaza. */
    private function errorDuplicado()
    {
        return back()->withInput()->withErrors([
            'asignatura_id' => 'Ya existe un examen para esta asignatura, carrera, fecha y hora de inicio.',
        ]);
    }
}
